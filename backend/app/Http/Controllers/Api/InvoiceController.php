<?php

namespace App\Http\Controllers\Api;

use App\Http\Requests\Api\SaveInvoiceRequest;
use App\Models\Invoice;
use App\Models\RepairOrder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class InvoiceController extends ApiController
{
    public function index(Request $request): JsonResponse
    {
        Gate::authorize('viewAny', Invoice::class);

        return $this->list(
            Invoice::with(['repairOrder.customer', 'repairOrder.vehicle', 'repairOrder.services', 'repairOrder.parts', 'payments.reversal']),
            $request
        );
    }

    public function store(SaveInvoiceRequest $request): JsonResponse
    {
        Gate::authorize('create', Invoice::class);

        $data = $request->validated();
        if (! isset($data['subtotal'])) {
            $order = RepairOrder::findOrFail($data['repair_order_id']);
            $data['subtotal'] = (float) $order->labor_total + (float) $order->parts_total;
        }

        $data['total'] = round((float) $data['subtotal'] + (float) $data['tax'], 2);

        return $this->created(
            Invoice::create($data)->load(['repairOrder.customer', 'repairOrder.vehicle', 'repairOrder.services', 'repairOrder.parts', 'payments.reversal'])
        );
    }

    public function show(Invoice $invoice): JsonResponse
    {
        Gate::authorize('view', $invoice);

        return response()->json(
            $invoice->load(['repairOrder.customer', 'repairOrder.vehicle', 'repairOrder.services', 'repairOrder.parts', 'payments.reversal'])
        );
    }

    public function update(SaveInvoiceRequest $request, Invoice $invoice): JsonResponse
    {
        Gate::authorize('update', $invoice);

        $data = $request->validated();
        if (($data['status'] ?? null) === 'Void' && $invoice->payments()->exists()) {
            return response()->json([
                'message' => 'Invoice with recorded payments cannot be voided directly. Use an audited reversal workflow.',
            ], 409);
        }

        $invoice->update($data);

        return $this->updated($invoice->load(['repairOrder.customer', 'repairOrder.vehicle', 'payments.reversal']));
    }

    public function destroy(Invoice $invoice): JsonResponse
    {
        Gate::authorize('delete', $invoice);

        if ($invoice->payments()->exists()) {
            return response()->json([
                'message' => 'Invoice with payments cannot be deleted.',
            ], 409);
        }

        $invoice->delete();

        return response()->json(['message' => 'Invoice deleted']);
    }
}
