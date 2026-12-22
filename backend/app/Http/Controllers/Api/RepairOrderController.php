<?php

namespace App\Http\Controllers\Api;

use App\Http\Requests\Api\SaveRepairOrderRequest;
use App\Http\Requests\Api\UpdateRepairOrderStatusRequest;
use App\Mail\AppointmentConfirmedMail;
use App\Mail\RepairStatusUpdatedMail;
use App\Models\Invoice;
use App\Models\Part;
use App\Models\Payment;
use App\Models\RepairOrder;
use App\Models\Service;
use App\Models\StockAdjustment;
use App\Models\Vehicle;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Mail\Mailable;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Throwable;

class RepairOrderController extends ApiController
{
    private function relationsForUser(Request $request): array
    {
        if ($request->user()?->hasRole('mechanic')) {
            return ['customer:id,full_name', 'vehicle', 'mechanic', 'services', 'parts'];
        }

        return ['customer', 'vehicle', 'mechanic', 'services', 'parts', 'invoice.payments.reversal'];
    }

    public function index(Request $request): JsonResponse
    {
        Gate::authorize('viewAny', RepairOrder::class);

        $query = RepairOrder::with($this->relationsForUser($request));
        $user = $request->user();

        if ($request->boolean('appointments_only')) {
            $query->whereNotNull('appointment_at');
        }

        if ($request->filled('status') && in_array($request->string('status')->toString(), RepairOrder::STATUSES, true)) {
            $query->where('status', $request->string('status')->toString());
        }

        // Mechanics strictly view only their own assigned repair orders
        if ($user && ($user->hasRole('mechanic') || $request->boolean('mine'))) {
            $userId = $user->id;
            $query->whereHas('mechanic', fn ($q) => $q->where('user_id', $userId));
        }

        if ($request->filled('search')) {
            $term = trim($request->string('search')->toString());
            $roId = preg_match('/^ro-?0*(\d+)$/i', $term, $m) ? (int) $m[1] : (ctype_digit($term) ? (int) $term : null);

            $query->where(function (Builder $q) use ($term, $roId) {
                if ($roId !== null) {
                    $q->orWhere('id', $roId);
                }

                $q->orWhere('status', 'like', "%{$term}%")
                    ->orWhere('diagnosis', 'like', "%{$term}%")
                    ->orWhere('notes', 'like', "%{$term}%")
                    ->orWhereHas('customer', function (Builder $cq) use ($term) {
                        $cq->where('full_name', 'like', "%{$term}%")
                            ->orWhere('email', 'like', "%{$term}%")
                            ->orWhere('phone', 'like', "%{$term}%");
                    })
                    ->orWhereHas('vehicle', function (Builder $vq) use ($term) {
                        $vq->where('plate_no', 'like', "%{$term}%")
                            ->orWhere('make', 'like', "%{$term}%")
                            ->orWhere('model', 'like', "%{$term}%");
                    })
                    ->orWhereHas('mechanic', function (Builder $mq) use ($term) {
                        $mq->where('full_name', 'like', "%{$term}%");
                    });
            });
        }

        return response()->json($query->latest('id')->paginate($this->perPage($request)));
    }

    public function store(SaveRepairOrderRequest $request): JsonResponse
    {
        Gate::authorize('create', RepairOrder::class);

        $data = $request->validated();
        $this->ensureVehicleBelongsToCustomer($data['vehicle_id'], $data['customer_id']);

        $userId = $request->user()?->id;
        $order = DB::transaction(function () use ($data, $userId) {
            $fields = Arr::except($data, ['services', 'parts', 'labor_total', 'parts_total']);
            $fields['source'] = $fields['appointment_at'] ?? null ? 'Booking' : 'Walk-in';
            $fields['opened_at'] = now();
            if (($fields['status'] ?? null) === 'Completed') {
                $fields['closed_at'] = now();
            }

            $order = RepairOrder::create($fields);
            $this->syncLineItems($order, $data, $userId);

            return $order->fresh(['customer', 'vehicle', 'mechanic', 'services', 'parts', 'invoice']);
        });

        return $this->created($order);
    }

    public function show(Request $request, RepairOrder $repairOrder): JsonResponse
    {
        Gate::authorize('view', $repairOrder);

        return response()->json(
            $repairOrder->load($this->relationsForUser($request))
        );
    }

    public function update(SaveRepairOrderRequest $request, RepairOrder $repairOrder): JsonResponse
    {
        Gate::authorize('update', $repairOrder);

        $relations = $this->relationsForUser($request);
        $data = $request->validated();
        if ($request->user()?->hasRole('mechanic')) {
            $data = Arr::only($data, [
                'status',
                'diagnosis',
                'vehicle_condition',
                'recommended_services',
                'inspection_checklist',
                'notes',
                'services',
                'parts',
            ]);
        }

        $customerId = (int) ($data['customer_id'] ?? $repairOrder->customer_id);
        $vehicleId = (int) ($data['vehicle_id'] ?? $repairOrder->vehicle_id);
        $this->ensureVehicleBelongsToCustomer($vehicleId, $customerId);

        $previousStatus = $repairOrder->status;
        $userId = $request->user()?->id;
        $updated = DB::transaction(function () use ($repairOrder, $data, $previousStatus, $relations, $userId) {
            $fields = Arr::except($data, ['services', 'parts', 'labor_total', 'parts_total']);
            $nextStatus = $fields['status'] ?? $previousStatus;

            if ($nextStatus === 'Confirmed' && ! $repairOrder->confirmed_at) {
                $fields['confirmed_at'] = now();
            }
            if ($nextStatus === 'Completed' && ! $repairOrder->closed_at) {
                $fields['closed_at'] = now();
            }

            $repairOrder->update($fields);

            if ($nextStatus === 'Cancelled' && $previousStatus !== 'Cancelled') {
                $this->restoreAttachedParts($repairOrder, true, $userId);
            } else {
                $this->syncLineItems($repairOrder, $data, $userId);
            }

            return $repairOrder->fresh($relations);
        });

        if ($this->notifyStatusTransition($updated, $previousStatus)) {
            $updated->refresh()->load($relations);
        }

        return $this->updated($updated);
    }

    public function updateStatus(UpdateRepairOrderStatusRequest $request, RepairOrder $repairOrder): JsonResponse
    {
        Gate::authorize('updateStatus', $repairOrder);

        $relations = $this->relationsForUser($request);
        $previousStatus = $repairOrder->status;
        $status = $request->validated('status');

        $userId = $request->user()?->id;
        DB::transaction(function () use ($repairOrder, $status, $previousStatus, $userId) {
            $repairOrder->update([
                'status' => $status,
                'confirmed_at' => $status === 'Confirmed' ? ($repairOrder->confirmed_at ?? now()) : $repairOrder->confirmed_at,
                'closed_at' => $status === 'Completed' ? ($repairOrder->closed_at ?? now()) : $repairOrder->closed_at,
            ]);

            if ($status === 'Cancelled' && $previousStatus !== 'Cancelled') {
                $this->restoreAttachedParts($repairOrder, true, $userId);
            }
        });

        $repairOrder->load($relations);

        $emailResult = $this->notifyStatusTransition($repairOrder, $previousStatus);
        if ($emailResult !== null) {
            $repairOrder->refresh()->load($relations);
        }

        return response()->json([
            'message' => 'Updated successfully',
            'data' => $repairOrder,
            'email' => $emailResult,
        ]);
    }

    public function checkIn(RepairOrder $repairOrder): JsonResponse
    {
        Gate::authorize('confirm', $repairOrder);

        if ($repairOrder->status === 'Cancelled') {
            throw ValidationException::withMessages([
                'status' => ['Cannot check in a cancelled repair order.'],
            ]);
        }

        $nextStatus = in_array($repairOrder->status, ['Pending', 'Confirmed'], true)
            ? 'Diagnosing'
            : $repairOrder->status;

        $repairOrder->update([
            'checked_in_at' => $repairOrder->checked_in_at ?? now(),
            'opened_at' => $repairOrder->opened_at ?? now(),
            'confirmed_at' => $repairOrder->confirmed_at ?? now(),
            'status' => $nextStatus,
        ]);

        return response()->json([
            'message' => 'Customer vehicle checked in to workshop.',
            'data' => $repairOrder->fresh(['customer', 'vehicle', 'mechanic', 'services', 'parts', 'invoice.payments.reversal']),
        ]);
    }

    public function checkOut(RepairOrder $repairOrder): JsonResponse
    {
        Gate::authorize('confirm', $repairOrder);

        if ($repairOrder->status === 'Cancelled') {
            throw ValidationException::withMessages([
                'status' => ['Cannot check out a cancelled repair order.'],
            ]);
        }

        $previousStatus = $repairOrder->status;
        $repairOrder->update([
            'checked_out_at' => now(),
            'closed_at' => $repairOrder->closed_at ?? now(),
            'status' => 'Completed',
        ]);

        $repairOrder->load(['customer', 'vehicle', 'mechanic', 'services', 'parts', 'invoice.payments.reversal']);
        $emailResult = $this->notifyStatusTransition($repairOrder, $previousStatus);

        return response()->json([
            'message' => 'Vehicle checked out and repair order completed.',
            'data' => $repairOrder->fresh(['customer', 'vehicle', 'mechanic', 'services', 'parts', 'invoice.payments.reversal']),
            'email' => $emailResult,
        ]);
    }

    public function confirm(Request $request, RepairOrder $repairOrder): JsonResponse
    {
        Gate::authorize('confirm', $repairOrder);

        if ($repairOrder->status === 'Cancelled') {
            throw ValidationException::withMessages([
                'status' => ['Cancelled appointments cannot be confirmed.'],
            ]);
        }

        $validated = $request->validate([
            'mechanic_id' => ['nullable', 'integer', 'exists:employees,id'],
            'email_message' => ['nullable', 'string', 'max:1000'],
            'payment_amount' => ['nullable', 'numeric', 'min:0'],
            'payment_method' => ['nullable', 'required_with:payment_amount', Rule::in(Payment::METHODS)],
            'payment_reference_no' => ['nullable', 'string', 'max:100'],
        ]);

        $paymentAmount = isset($validated['payment_amount']) ? round((float) $validated['payment_amount'], 2) : 0.0;
        if ($paymentAmount > 0) {
            Gate::authorize('create', Payment::class);
            if (! $repairOrder->invoice()->exists()) {
                Gate::authorize('create', Invoice::class);
            }
        }

        DB::transaction(function () use ($repairOrder, $validated, $paymentAmount) {
            $lockedOrder = RepairOrder::whereKey($repairOrder->id)->lockForUpdate()->firstOrFail();

            $updates = [
                'status' => 'Confirmed',
                'confirmed_at' => $lockedOrder->confirmed_at ?? now(),
            ];

            if (! empty($validated['mechanic_id'])) {
                $updates['mechanic_id'] = (int) $validated['mechanic_id'];
            }

            $lockedOrder->update($updates);

            if ($paymentAmount > 0) {
                $invoice = $lockedOrder->invoice()->lockForUpdate()->first();
                if (! $invoice) {
                    $subtotal = round((float) $lockedOrder->labor_total + (float) $lockedOrder->parts_total, 2);
                    if ($subtotal <= 0) {
                        throw ValidationException::withMessages([
                            'payment_amount' => ['Cannot record payment because this repair order currently has a zero subtotal.'],
                        ]);
                    }
                    $invoice = Invoice::create([
                        'repair_order_id' => $lockedOrder->id,
                        'issued_at' => now()->toDateString(),
                        'subtotal' => $subtotal,
                        'tax' => 0,
                        'total' => $subtotal,
                        'status' => 'Unpaid',
                    ]);
                }

                if ($invoice->status === 'Void') {
                    throw ValidationException::withMessages([
                        'payment_amount' => ['Cannot record a payment against a void invoice.'],
                    ]);
                }

                $nextPaid = $invoice->netPaidAmount() + $paymentAmount;
                if ($nextPaid > (float) $invoice->total + 0.0001) {
                    throw ValidationException::withMessages([
                        'payment_amount' => ['Payment exceeds the remaining invoice balance.'],
                    ]);
                }

                Payment::create([
                    'invoice_id' => $invoice->id,
                    'paid_at' => now()->toDateString(),
                    'amount' => $paymentAmount,
                    'method' => $validated['payment_method'] ?? 'Cash',
                    'reference_no' => $validated['payment_reference_no'] ?? null,
                ]);

                $invoice->syncPaymentStatus($nextPaid);
            }
        });

        $repairOrder->refresh()->load(['customer', 'vehicle', 'mechanic', 'services', 'parts', 'invoice.payments.reversal']);

        $emailResult = $this->sendOrderEmail(
            $repairOrder,
            new AppointmentConfirmedMail($repairOrder, $validated['email_message'] ?? null)
        );

        return response()->json([
            'message' => 'Repair order confirmed.',
            'data' => $repairOrder->fresh(['customer', 'vehicle', 'mechanic', 'services', 'parts', 'invoice.payments.reversal']),
            'email' => $emailResult,
        ]);
    }

    private function sendOrderEmail(RepairOrder $repairOrder, Mailable $mailable): array
    {
        $email = trim((string) ($repairOrder->customer?->email ?? ''));
        $mailer = (string) config('mail.default', 'log');
        $emailResult = [
            'status' => 'failed',
            'driver' => $mailer,
            'recipient' => $email,
        ];

        if ($email === '') {
            $emailResult['error'] = 'Customer has no email address on file.';
            $repairOrder->update(['email_status' => 'failed']);

            return $emailResult;
        }

        try {
            Mail::to($email)->send($mailable);
            $isQueued = config('queue.default', 'sync') !== 'sync';
            $emailStatus = $mailer === 'log' ? 'logged' : ($isQueued ? 'queued' : 'sent');
            $emailResult['status'] = $emailStatus;
            $repairOrder->update([
                'email_status' => $emailStatus,
                'email_sent_at' => now(),
            ]);
        } catch (Throwable $e) {
            $emailResult['error'] = $e->getMessage();
            $repairOrder->update(['email_status' => 'failed']);
        }

        return $emailResult;
    }

    public function destroy(Request $request, RepairOrder $repairOrder): JsonResponse
    {
        Gate::authorize('delete', $repairOrder);

        if ($repairOrder->invoice()->exists()) {
            return response()->json([
                'message' => 'Repair order with invoice cannot be deleted.',
            ], 409);
        }

        $userId = $request->user()?->id;
        DB::transaction(function () use ($repairOrder, $userId) {
            $this->restoreAttachedParts($repairOrder, false, $userId);
            $repairOrder->delete();
        });

        return response()->json(['message' => 'Repair order deleted']);
    }

    private function notifyStatusTransition(RepairOrder $order, string $previousStatus): ?array
    {
        if ($order->status === $previousStatus) {
            return null;
        }

        if ($order->status === 'Confirmed') {
            return $this->sendOrderEmail($order, new AppointmentConfirmedMail($order));
        }

        if (in_array($order->status, ['Ready for Pickup', 'Completed'], true)) {
            return $this->sendOrderEmail($order, new RepairStatusUpdatedMail($order));
        }

        return null;
    }

    private function restoreAttachedParts(RepairOrder $repairOrder, bool $detach = false, ?int $userId = null): void
    {
        $attachedParts = $repairOrder->parts()->get();
        if ($attachedParts->isEmpty()) {
            return;
        }

        foreach ($attachedParts as $attached) {
            $locked = Part::whereKey($attached->id)->lockForUpdate()->first();
            if ($locked) {
                $previousQty = (int) $locked->stock_qty;
                $returnedQty = (int) $attached->pivot->quantity;
                $nextQty = $previousQty + $returnedQty;
                $locked->update(['stock_qty' => $nextQty]);
                StockAdjustment::create([
                    'part_id' => $locked->id,
                    'adjusted_by' => $userId,
                    'change' => $returnedQty,
                    'previous_qty' => $previousQty,
                    'new_qty' => $nextQty,
                    'reason' => 'Returned from '.($detach ? 'cancelled ' : 'deleted ').'RO-'.str_pad((string) $repairOrder->id, 4, '0', STR_PAD_LEFT),
                    'adjusted_at' => now(),
                ]);
            }
        }

        if ($detach) {
            $repairOrder->parts()->detach();
            $repairOrder->update(['parts_total' => 0]);
        }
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

    private function syncLineItems(RepairOrder $order, array $data, ?int $userId = null): void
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
                    $previousQty = (int) $part->stock_qty;
                    $stockChange = -$delta;
                    $nextQty = $previousQty + $stockChange;
                    $part->update(['stock_qty' => $nextQty]);
                    StockAdjustment::create([
                        'part_id' => $part->id,
                        'adjusted_by' => $userId,
                        'change' => $stockChange,
                        'previous_qty' => $previousQty,
                        'new_qty' => $nextQty,
                        'reason' => $delta > 0
                            ? 'Used on RO-'.str_pad((string) $order->id, 4, '0', STR_PAD_LEFT).' ('.$delta.' added)'
                            : 'Returned from RO-'.str_pad((string) $order->id, 4, '0', STR_PAD_LEFT).' ('.abs($delta).' removed)',
                        'adjusted_at' => now(),
                    ]);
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

            $invoice = $order->invoice()->lockForUpdate()->first();
            if ($invoice && $invoice->status !== 'Void') {
                $nextSubtotal = round((float) $order->labor_total + (float) $order->parts_total, 2);
                $invoice->update([
                    'subtotal' => $nextSubtotal,
                    'total' => round($nextSubtotal + (float) $invoice->tax, 2),
                ]);
                $invoice->syncPaymentStatus();
            }
        }
    }
}
