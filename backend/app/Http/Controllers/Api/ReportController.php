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
use App\Models\Vehicle;
use App\Models\WorkshopSetting;
use Carbon\Carbon;
use Carbon\CarbonPeriod;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ReportController extends Controller
{
    public function dashboard(Request $request): JsonResponse
    {
        $user = $request->user();
        $role = $user?->role ?? 'staff';

        if ($role === 'mechanic') {
            return $this->mechanicDashboard($user->id);
        }

        if (in_array($role, ['admin', 'manager'], true) && $user->hasPermission('can_view_financial_reports')) {
            return $this->adminDashboard();
        }

        return $this->staffDashboard($role);
    }

    private function adminDashboard(): JsonResponse
    {
        $grossSales = (float) Payment::sum('amount');
        $reversedSales = (float) PaymentReversal::sum('amount');
        $netRevenue = round(max(0, $grossSales - $reversedSales), 2);

        $totalCustomers = Customer::count();
        $totalVehicles = Vehicle::count();
        $today = now()->toDateString();
        $totalAppointments = RepairOrder::where('source', 'Booking')
            ->where('status', '!=', 'Cancelled')
            ->count();
        $totalWalkIns = RepairOrder::where('source', 'Walk-in')
            ->where('status', '!=', 'Cancelled')
            ->count();
        $todayAppointments = RepairOrder::where('source', 'Booking')->whereDate('appointment_at', $today)->where('status', '!=', 'Cancelled')->count();
        $todayWalkIns = RepairOrder::where('source', 'Walk-in')->whereDate('arrived_at', $today)->where('status', '!=', 'Cancelled')->count();
        $pendingRepairs = RepairOrder::whereIn('status', ['Pending', 'Confirmed'])->count();
        $ongoingRepairs = RepairOrder::whereIn('status', [
            'Diagnosing',
            'Waiting Approval',
            'In Progress',
            'Quality Check',
        ])->count();
        $readyForPickup = RepairOrder::where('status', 'Ready for Pickup')->count();
        $completedRepairs = RepairOrder::where('status', 'Completed')->count();
        $openRepairs = RepairOrder::whereNotIn('status', ['Completed', 'Cancelled'])->count();

        // Monthly revenue analytics (last 6 months, net of reversals)
        $startMonth = now()->startOfMonth()->subMonths(5);
        $monthlyPayments = Payment::with('reversal')
            ->where('paid_at', '>=', $startMonth->toDateString())
            ->get(['id', 'paid_at', 'amount'])
            ->groupBy(fn (Payment $p) => $p->paid_at->format('Y-m'));

        $monthlyRevenue = [];
        for ($i = 0; $i < 6; $i++) {
            $cursor = $startMonth->copy()->addMonths($i);
            $key = $cursor->format('Y-m');
            $bucket = $monthlyPayments->get($key, collect());
            $gross = (float) $bucket->sum('amount');
            $rev = (float) $bucket->sum(fn (Payment $p) => (float) ($p->reversal?->amount ?? 0));
            $monthlyRevenue[] = [
                'key' => $key,
                'month' => $cursor->format('M Y'),
                'short' => $cursor->format('M'),
                'revenue' => round(max(0, $gross - $rev), 2),
                'payments_count' => $bucket->filter(fn (Payment $p) => $p->reversal === null)->count(),
            ];
        }

        // Inventory alerts
        $inventoryAlerts = Part::with('supplier:id,name')
            ->whereColumn('stock_qty', '<=', 'reorder_level')
            ->orderBy('stock_qty')
            ->get();

        // Staff and mechanic live availability
        $activeOrdersByMechanic = RepairOrder::query()
            ->whereNotNull('mechanic_id')
            ->whereIn('status', ['Confirmed', 'Diagnosing', 'Waiting Approval', 'In Progress', 'Quality Check'])
            ->get(['id', 'mechanic_id', 'status'])
            ->groupBy('mechanic_id');

        $staffAvailability = Employee::with('user:id,name,email,role,is_active')
            ->orderBy('status')
            ->orderBy('full_name')
            ->get()
            ->map(function (Employee $emp) use ($activeOrdersByMechanic) {
                $activeJobs = $activeOrdersByMechanic->get($emp->id, collect());
                $inProgressCount = $activeJobs->whereIn('status', ['Diagnosing', 'Waiting Approval', 'In Progress', 'Quality Check'])->count();
                $isActive = $emp->status === 'Active' && ($emp->user === null || $emp->user->is_active);

                $availability = ! $isActive
                    ? 'Inactive'
                    : ($inProgressCount > 0 ? 'Busy' : 'Available');

                return [
                    'id' => $emp->id,
                    'full_name' => $emp->full_name,
                    'position' => $emp->position,
                    'role' => $emp->user?->role ?? (stripos($emp->position, 'mechanic') !== false ? 'mechanic' : 'staff'),
                    'status' => $emp->status,
                    'active_jobs' => $activeJobs->count(),
                    'availability' => $availability,
                ];
            })
            ->values();
        $availableMechanics = $staffAvailability->filter(fn ($employee) => stripos($employee['position'], 'mechanic') !== false && $employee['availability'] === 'Available')->count();

        $recentOrders = RepairOrder::with(['customer:id,full_name,phone,email', 'vehicle:id,plate_no,make,model', 'mechanic:id,full_name,position', 'services:id,name'])
            ->latest('id')
            ->limit(6)
            ->get();

        return response()->json([
            'role_scope' => 'admin',
            // Backwards-compatible summary keys
            'customers' => $totalCustomers,
            'open_repairs' => $openRepairs,
            'completed_repairs' => $completedRepairs,
            'sales_total' => $netRevenue,
            'low_stock' => $inventoryAlerts->count(),

            // Expanded Admin overview metrics
            'total_customers' => $totalCustomers,
            'total_vehicles' => $totalVehicles,
            'total_appointments' => $totalAppointments,
            'total_walk_ins' => $totalWalkIns,
            'today_appointments' => $todayAppointments,
            'today_walk_ins' => $todayWalkIns,
            'available_mechanics' => $availableMechanics,
            'pending_repairs' => $pendingRepairs,
            'ongoing_repairs' => $ongoingRepairs,
            'ready_for_pickup' => $readyForPickup,
            'total_revenue' => $netRevenue,
            'monthly_revenue' => $monthlyRevenue,
            'inventory_alerts' => $inventoryAlerts,
            'staff_availability' => $staffAvailability,
            'recent_orders' => $recentOrders,
        ]);
    }

    private function staffDashboard(string $role): JsonResponse
    {
        $today = now()->toDateString();
        $canViewSales = WorkshopSetting::permissionsForRole($role)['can_view_financial_reports'] ?? false;

        $salesTotal = null;
        if ($canViewSales) {
            $gross = (float) Payment::sum('amount');
            $rev = (float) PaymentReversal::sum('amount');
            $salesTotal = round(max(0, $gross - $rev), 2);
        }

        $todaysAppointments = RepairOrder::with(['customer:id,full_name,phone,email', 'vehicle:id,plate_no,make,model', 'mechanic:id,full_name,position', 'services:id,name', 'invoice'])
            ->where('source', 'Booking')
            ->whereDate('appointment_at', $today)
            ->where('status', '!=', 'Cancelled')
            ->orderBy('appointment_at')
            ->get();

        $todaysWalkInsCount = RepairOrder::where('source', 'Walk-in')
            ->whereDate('arrived_at', $today)
            ->where('status', '!=', 'Cancelled')
            ->count();

        $pendingRequests = RepairOrder::with(['customer:id,full_name,phone,email', 'vehicle:id,plate_no,make,model', 'mechanic:id,full_name,position', 'services:id,name', 'invoice'])
            ->whereIn('status', ['Pending', 'Waiting Approval'])
            ->latest('id')
            ->limit(8)
            ->get();

        $pendingRequestsCount = RepairOrder::whereIn('status', ['Pending', 'Waiting Approval'])->count();

        $activeRepairsCount = RepairOrder::whereNotIn('status', ['Completed', 'Cancelled'])->count();

        $vehiclesInShop = RepairOrder::with(['customer:id,full_name,phone', 'vehicle:id,plate_no,make,model', 'mechanic:id,full_name,position', 'services:id,name'])
            ->whereIn('status', ['Diagnosing', 'Waiting Approval', 'In Progress', 'Quality Check'])
            ->whereNull('checked_out_at')
            ->latest('updated_at')
            ->limit(8)
            ->get();

        $vehiclesInShopCount = RepairOrder::whereIn('status', ['Diagnosing', 'Waiting Approval', 'In Progress', 'Quality Check'])
            ->whereNull('checked_out_at')
            ->count();

        $awaitingPickup = RepairOrder::with(['customer:id,full_name,phone,email', 'vehicle:id,plate_no,make,model', 'mechanic:id,full_name', 'invoice'])
            ->where('status', 'Ready for Pickup')
            ->latest('updated_at')
            ->limit(8)
            ->get();

        $awaitingPickupCount = RepairOrder::where('status', 'Ready for Pickup')->count();

        return response()->json([
            'role_scope' => 'staff',
            'customers' => Customer::count(),
            'total_customers' => Customer::count(),
            'total_vehicles' => Vehicle::count(),
            'open_repairs' => $activeRepairsCount,
            'completed_repairs' => RepairOrder::where('status', 'Completed')->count(),
            'sales_total' => $salesTotal,
            'low_stock' => Part::whereColumn('stock_qty', '<=', 'reorder_level')->count(),

            // Staff / Receptionist focused metrics
            'todays_appointments_count' => $todaysAppointments->count(),
            'todays_walk_ins_count' => $todaysWalkInsCount,
            'available_mechanics' => Employee::where('status', 'Active')->whereRaw('lower(position) like ?', ['%mechanic%'])->whereDoesntHave('repairOrders', fn ($q) => $q->whereIn('status', ['Diagnosing', 'Waiting Approval', 'In Progress', 'Quality Check']))->count(),
            'pending_requests_count' => $pendingRequestsCount,
            'active_repairs_count' => $activeRepairsCount,
            'vehicles_in_shop_count' => $vehiclesInShopCount,
            'awaiting_pickup_count' => $awaitingPickupCount,
            'todays_appointments' => $todaysAppointments,
            'pending_requests' => $pendingRequests,
            'vehicles_in_shop' => $vehiclesInShop,
            'awaiting_pickup' => $awaitingPickup,
            'permissions' => WorkshopSetting::permissionsForRole($role),
        ]);
    }

    private function mechanicDashboard(int $userId): JsonResponse
    {
        $today = now()->toDateString();

        $assignedRelation = ['customer:id,full_name', 'vehicle:id,plate_no,vin,make,model,year,mileage', 'mechanic:id,full_name,position', 'services:id,name,labor_hours', 'parts:id,sku,name,stock_qty'];

        $baseQuery = RepairOrder::whereHas('mechanic', fn ($q) => $q->where('user_id', $userId));

        $pendingCount = (clone $baseQuery)->whereIn('status', ['Pending', 'Confirmed'])->count();
        $ongoingCount = (clone $baseQuery)->whereIn('status', ['Diagnosing', 'Waiting Approval', 'In Progress', 'Quality Check'])->count();
        $completedCount = (clone $baseQuery)->whereIn('status', ['Ready for Pickup', 'Completed'])->count();
        $activeCount = (clone $baseQuery)->whereNotIn('status', ['Completed', 'Cancelled'])->count();

        $todaysSchedule = RepairOrder::with($assignedRelation)
            ->whereHas('mechanic', fn ($q) => $q->where('user_id', $userId))
            ->whereNotIn('status', ['Completed', 'Cancelled'])
            ->where(function ($q) use ($today) {
                $q->whereDate('appointment_at', $today)
                    ->orWhereDate('opened_at', $today)
                    ->orWhereIn('status', ['In Progress', 'Diagnosing']);
            })
            ->orderByRaw('CASE WHEN appointment_at IS NULL THEN 1 ELSE 0 END')
            ->orderBy('appointment_at')
            ->limit(8)
            ->get();

        $priorityTasks = RepairOrder::with($assignedRelation)
            ->whereHas('mechanic', fn ($q) => $q->where('user_id', $userId))
            ->whereNotIn('status', ['Completed', 'Cancelled'])
            ->whereIn('priority', ['Urgent', 'High'])
            ->latest('updated_at')
            ->limit(6)
            ->get();

        $activeQueue = RepairOrder::with($assignedRelation)
            ->whereHas('mechanic', fn ($q) => $q->where('user_id', $userId))
            ->whereNotIn('status', ['Completed', 'Cancelled'])
            ->orderByRaw("CASE priority WHEN 'Urgent' THEN 0 WHEN 'High' THEN 1 WHEN 'Normal' THEN 2 ELSE 3 END")
            ->latest('id')
            ->limit(10)
            ->get();

        return response()->json([
            'role_scope' => 'mechanic',
            'customers' => (clone $baseQuery)->distinct('customer_id')->count('customer_id'),
            'open_repairs' => $activeCount,
            'completed_repairs' => (clone $baseQuery)->where('status', 'Completed')->count(),
            'sales_total' => null,
            'low_stock' => Part::whereColumn('stock_qty', '<=', 'reorder_level')->count(),

            // Mechanic focused metrics (no invoice or financial information)
            'assigned_total' => $activeCount,
            'pending_repairs' => $pendingCount,
            'ongoing_repairs' => $ongoingCount,
            'completed_tasks' => $completedCount,
            'todays_schedule_count' => $todaysSchedule->count(),
            'priority_tasks_count' => $priorityTasks->count(),
            'todays_schedule' => $todaysSchedule,
            'priority_tasks' => $priorityTasks,
            'active_queue' => $activeQueue,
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
        $user = $request->user();

        return response()->json(
            RepairOrder::with(['customer', 'vehicle', 'mechanic'])
                ->when($user?->hasRole('mechanic'), fn ($q) => $q->whereHas('mechanic', fn ($mq) => $mq->where('user_id', $user->id)))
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
