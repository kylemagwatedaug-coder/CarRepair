<?php

namespace App\Http\Controllers\Api;

use App\Http\Requests\Api\SaveRepairOrderRequest;
use App\Http\Requests\Api\UpdateRepairOrderStatusRequest;
use App\Models\Part;
use App\Models\RepairOrder;
use App\Models\Service;
use App\Models\Vehicle;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class RepairOrderController extends ApiController
{
    public function index(Request $request): JsonResponse
    {
        Gate::authorize('viewAny', RepairOrder::class);

        return $this->list(
            RepairOrder::with(['customer', 'vehicle', 'mechanic', 'services', 'parts', 'invoice']),
            $request
        );
    }

    public function store(SaveRepairOrderRequest $request): JsonResponse
    {
        Gate::authorize('create', RepairOrder::class);

        $data = $request->validated();
        $this->ensureVehicleBelongsToCustomer($data['vehicle_id'], $data['customer_id']);

        $order = DB::transaction(function () use ($data) {
            $fields = Arr::except($data, ['services', 'parts']);
            $fields['opened_at'] = now();
            if (($fields['status'] ?? null) === 'Completed') {
                $fields['closed_at'] = now();
            }

            $order = RepairOrder::create($fields);
            $this->syncLineItems($order, $data);

            return $order->fresh(['customer', 'vehicle', 'mechanic', 'services', 'parts', 'invoice']);
        });

        return $this->created($order);
    }

    public function show(RepairOrder $repairOrder): JsonResponse
    {
        Gate::authorize('view', $repairOrder);

        return response()->json(
            $repairOrder->load(['customer', 'vehicle', 'mechanic', 'services', 'parts', 'invoice.payments.reversal'])
        );
    }

    public function update(SaveRepairOrderRequest $request, RepairOrder $repairOrder): JsonResponse
    {
        Gate::authorize('update', $repairOrder);

        $data = $request->validated();
        $customerId = (int) ($data['customer_id'] ?? $repairOrder->customer_id);
        $vehicleId = (int) ($data['vehicle_id'] ?? $repairOrder->vehicle_id);
        $this->ensureVehicleBelongsToCustomer($vehicleId, $customerId);

        $updated = DB::transaction(function () use ($repairOrder, $data) {
            $fields = Arr::except($data, ['services', 'parts']);
            if (($fields['status'] ?? null) === 'Completed' && ! $repairOrder->closed_at) {
                $fields['closed_at'] = now();
            }

            $repairOrder->update($fields);
            $this->syncLineItems($repairOrder, $data);

            return $repairOrder->fresh(['customer', 'vehicle', 'mechanic', 'services', 'parts', 'invoice']);
        });

        return $this->updated($updated);
    }

    public function updateStatus(UpdateRepairOrderStatusRequest $request, RepairOrder $repairOrder): JsonResponse
    {
        Gate::authorize('updateStatus', $repairOrder);

        $status = $request->validated('status');

        $repairOrder->update([
            'status' => $status,
            'closed_at' => $status === 'Completed' ? ($repairOrder->closed_at ?? now()) : $repairOrder->closed_at,
        ]);

        return $this->updated($repairOrder->load(['customer', 'vehicle', 'mechanic', 'services', 'parts', 'invoice']));
    }

    public function destroy(RepairOrder $repairOrder): JsonResponse
    {
        Gate::authorize('delete', $repairOrder);

        if ($repairOrder->invoice()->exists()) {
            return response()->json([
                'message' => 'Repair order with invoice cannot be deleted.',
            ], 409);
        }

        DB::transaction(function () use ($repairOrder) {
            $attachedParts = $repairOrder->parts()->get();
            foreach ($attachedParts as $attached) {
                $locked = Part::whereKey($attached->id)->lockForUpdate()->first();
                if ($locked) {
                    $locked->increment('stock_qty', (int) $attached->pivot->quantity);
                }
            }

            $repairOrder->delete();
        });

        return response()->json(['message' => 'Repair order deleted']);
    }

    private function ensureVehicleBelongsToCustomer(int|string $vehicleId, int|string $customerId): void
    {
        $vehicle = Vehicle::findOrFail($vehicleId);
        if ((int) $vehicle->customer_id !== (int) $customerId) {
            throw ValidationException::withMessages([
                'vehicle_id' => ['Selected vehicle does not belong to this customer.'],
            ]);
        }
    }

    private function syncLineItems(RepairOrder $order, array $data): void
    {
        $totals = [];

        if (array_key_exists('services', $data)) {
            $serviceSync = [];
            $laborTotal = 0.0;
            $catalog = Service::whereIn('id', collect($data['services'])->pluck('service_id'))->get()->keyBy('id');

            foreach ($data['services'] as $line) {
                $service = $catalog->get($line['service_id']);
                $hours = isset($line['hours_billed']) ? (float) $line['hours_billed'] : (float) $service->labor_hours;
                $price = isset($line['price']) ? (float) $line['price'] : (float) $service->base_price;
                $serviceSync[$service->id] = [
                    'hours_billed' => $hours,
                    'price' => $price,
                ];
                $laborTotal += $price;
            }

            $order->services()->sync($serviceSync);
            $totals['labor_total'] = round($laborTotal, 2);
        }

        if (array_key_exists('parts', $data)) {
            $existingQty = $order->parts()->get()->mapWithKeys(fn (Part $p) => [$p->id => (int) $p->pivot->quantity]);
            $requested = collect($data['parts'])->keyBy('part_id');
            $allPartIds = $existingQty->keys()->merge($requested->keys())->unique()->values();
            $lockedParts = Part::whereIn('id', $allPartIds)->lockForUpdate()->get()->keyBy('id');

            $partSync = [];
            $partsTotal = 0.0;

            foreach ($allPartIds as $partId) {
                $part = $lockedParts->get($partId);
                if (! $part) {
                    continue;
                }

                $oldQty = $existingQty->get($partId, 0);
                $line = $requested->get($partId);
                $newQty = $line ? (int) $line['quantity'] : 0;
                $delta = $newQty - $oldQty;

                if ($delta > 0 && $part->stock_qty < $delta) {
                    throw ValidationException::withMessages([
                        'parts' => ["Insufficient stock for {$part->name}."],
                    ]);
                }

                if ($delta !== 0) {
                    $part->update(['stock_qty' => $part->stock_qty - $delta]);
                }

                if ($newQty > 0) {
                    $unitPrice = isset($line['unit_price']) ? (float) $line['unit_price'] : (float) $part->unit_price;
                    $partSync[$partId] = [
                        'quantity' => $newQty,
                        'unit_price' => $unitPrice,
                    ];
                    $partsTotal += $newQty * $unitPrice;
                }
            }

            $order->parts()->sync($partSync);
            $totals['parts_total'] = round($partsTotal, 2);
        }

        if ($totals !== []) {
            $order->update($totals);
        }
    }
}
