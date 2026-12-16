<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Customer;
use App\Models\Employee;
use App\Models\Invoice;
use App\Models\Part;
use App\Models\Payment;
use App\Models\PaymentReversal;
use App\Models\RepairOrder;
use Carbon\Carbon;
use Carbon\CarbonPeriod;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ReportController extends Controller
{
    public function dashboard(): JsonResponse
    {
        $grossSales = (float) Payment::sum('amount');
        $reversedSales = (float) PaymentReversal::sum('amount');

        return response()->json([
            'customers' => Customer::count(),
            'open_repairs' => RepairOrder::whereNotIn('status', ['Completed', 'Cancelled'])->count(),
            'completed_repairs' => RepairOrder::where('status', 'Completed')->count(),
            'sales_total' => round(max(0, $grossSales - $reversedSales), 2),
            'low_stock' => Part::whereColumn('stock_qty', '<=', 'reorder_level')->count(),
        ]);
    }

    public function sales(Request $request): JsonResponse
    {
        abort_unless(
            $request->user()?->hasRole('admin', 'manager', 'cashier'),
            403,
            'Only admins, managers, and cashiers can view sales reports.'
        );

        $from = ($request->date('from') ?? now()->startOfMonth())->toDateString();
        $to = ($request->date('to') ?? now())->toDateString();

        $paymentIds = Payment::whereBetween('paid_at', [$from, $to])->select('id');
        $gross = (float) Payment::whereBetween('paid_at', [$from, $to])->sum('amount');
        $reversed = (float) PaymentReversal::whereIn('payment_id', $paymentIds)->sum('amount');

        return response()->json([
            'from' => $from,
            'to' => $to,
            'payments' => round(max(0, $gross - $reversed), 2),
            'invoices' => Invoice::whereBetween('issued_at', [$from, $to])->count(),
            'records' => Payment::with(['invoice.repairOrder.customer', 'reversal'])
                ->whereBetween('paid_at', [$from, $to])
                ->orderByDesc('paid_at')
                ->paginate(20),
        ]);
    }

    public function repairs(Request $request): JsonResponse
    {
        return response()->json(
            RepairOrder::with(['customer', 'vehicle', 'mechanic'])
                ->when($request->filled('status'), fn ($q) => $q->where('status', $request->string('status')->toString()))
                ->latest('id')
                ->paginate(20)
        );
    }

    public function inventory(): JsonResponse
    {
        return response()->json([
            'low_stock' => Part::with('supplier')->whereColumn('stock_qty', '<=', 'reorder_level')->orderBy('stock_qty')->get(),
            'total_parts' => Part::count(),
        ]);
    }

    public function analytics(Request $request): JsonResponse
    {
        abort_unless(
            $request->user()?->hasRole('admin', 'manager', 'cashier'),
            403,
            'Only admins, managers, and cashiers can view revenue analytics.'
        );

        $fromDate = Carbon::parse($request->date('from') ?? now()->startOfMonth())->startOfDay();
        $toDate = Carbon::parse($request->date('to') ?? now())->startOfDay();

        if ($fromDate->gt($toDate)) {
            [$fromDate, $toDate] = [$toDate, $fromDate];
        }

        if ($fromDate->diffInDays($toDate) > 90) {
            $fromDate = $toDate->copy()->subDays(90);
        }

        $from = $fromDate->toDateString();
        $to = $toDate->toDateString();

        // 1. Daily Revenue Trend (net of reversals)
        $paymentsByDate = Payment::with('reversal')
            ->whereBetween('paid_at', [$from, $to])
            ->get(['id', 'paid_at', 'amount'])
            ->groupBy(fn (Payment $payment) => $payment->paid_at->toDateString());

        $revenueTrend = [];
        $totalRangeRevenue = 0.0;

        foreach (CarbonPeriod::create($fromDate, $toDate) as $day) {
            $key = $day->toDateString();
            $dayPayments = $paymentsByDate->get($key, collect());
            $gross = (float) $dayPayments->sum('amount');
            $reversed = (float) $dayPayments->sum(fn (Payment $p) => (float) ($p->reversal?->amount ?? 0));
            $net = round(max(0, $gross - $reversed), 2);
            $totalRangeRevenue += $net;

            $revenueTrend[] = [
                'date' => $key,
                'label' => $day->format('M d'),
                'revenue' => $net,
                'payments_count' => $dayPayments->count(),
            ];
        }

        // 2. Most Availed Services (across non-cancelled repair orders)
        $serviceRows = DB::table('repair_order_services')
            ->join('services', 'services.id', '=', 'repair_order_services.service_id')
            ->join('repair_orders', 'repair_orders.id', '=', 'repair_order_services.repair_order_id')
            ->where('repair_orders.status', '!=', 'Cancelled')
            ->select(
                'services.id',
                'services.name',
                'repair_order_services.price',
                'repair_order_services.hours_billed'
            )
            ->get();

        $topServices = $serviceRows
            ->groupBy('id')
            ->map(function ($rows) {
                $first = $rows->first();

                return [
                    'id' => (int) $first->id,
                    'name' => $first->name,
                    'count' => $rows->count(),
                    'revenue' => round((float) $rows->sum('price'), 2),
                    'hours' => round((float) $rows->sum('hours_billed'), 2),
                ];
            })
            ->sort(function (array $a, array $b) {
                return ($b['count'] <=> $a['count']) ?: ($b['revenue'] <=> $a['revenue']);
            })
            ->values()
            ->take(8);

        // 3. Mechanic Productivity (completed vs active jobs + billed revenue)
        $orders = RepairOrder::query()
            ->whereNotNull('mechanic_id')
            ->where('status', '!=', 'Cancelled')
            ->get(['id', 'mechanic_id', 'status', 'labor_total', 'parts_total'])
            ->groupBy('mechanic_id');

        $employees = Employee::query()
            ->where('status', 'Active')
            ->orWhereIn('id', $orders->keys())
            ->get(['id', 'full_name', 'position']);

        $mechanicProductivity = $employees
            ->filter(function (Employee $emp) use ($orders) {
                return $orders->has($emp->id) || stripos($emp->position, 'mechanic') !== false;
            })
            ->map(function (Employee $emp) use ($orders) {
                $empOrders = $orders->get($emp->id, collect());
                $completed = $empOrders->where('status', 'Completed');
                $active = $empOrders->where('status', '!=', 'Completed');

                return [
                    'id' => $emp->id,
                    'name' => $emp->full_name,
                    'position' => $emp->position,
                    'completed_jobs' => $completed->count(),
                    'active_jobs' => $active->count(),
                    'total_jobs' => $empOrders->count(),
                    'completed_revenue' => round((float) $completed->sum(fn (RepairOrder $o) => (float) $o->labor_total + (float) $o->parts_total), 2),
                ];
            })
            ->sort(function (array $a, array $b) {
                return ($b['completed_jobs'] <=> $a['completed_jobs'])
                    ?: ($b['active_jobs'] <=> $a['active_jobs'])
                    ?: strcmp($a['name'], $b['name']);
            })
            ->values();

        return response()->json([
            'from' => $from,
            'to' => $to,
            'total_revenue' => round($totalRangeRevenue, 2),
            'revenue_trend' => $revenueTrend,
            'top_services' => $topServices,
            'mechanic_productivity' => $mechanicProductivity,
        ]);
    }
}
