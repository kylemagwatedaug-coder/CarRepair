<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Customer;
use App\Models\Invoice;
use App\Models\Part;
use App\Models\Payment;
use App\Models\PaymentReversal;
use App\Models\RepairOrder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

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
}
