<?php

namespace App\Http\Controllers\Api;

use App\Models\AuditLog;
use App\Models\AppointmentWaitlist;
use App\Models\Invoice;
use App\Models\PartsRequest;
use App\Models\RepairOrder;
use App\Models\RepairPhoto;
use App\Models\RepairWorkSession;
use App\Models\StockAdjustment;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class WorkflowSupportController extends ApiController
{
    public function auditLogs(Request $request): JsonResponse
    {
        abort_unless($request->user()->hasRole('admin', 'manager'), 403);
        return response()->json(AuditLog::with('user:id,name,email')->orderByDesc('id')->paginate($this->perPage($request)));
    }

    public function waitlist(Request $request): JsonResponse
    {
        abort_unless($request->user()->hasPermission('can_manage_repairs'), 403);
        return response()->json(AppointmentWaitlist::with(['customer:id,full_name,email,phone', 'vehicle:id,plate_no,make,model', 'service:id,name'])->latest()->paginate($this->perPage($request)));
    }

    public function createWaitlistEntry(Request $request): JsonResponse
    {
        abort_unless($request->user()->hasPermission('can_manage_repairs'), 403);
        $data = $request->validate([
            'customer_id' => ['required', 'exists:customers,id'],
            'vehicle_id' => ['required', 'exists:vehicles,id'],
            'service_id' => ['nullable', 'exists:services,id'],
            'preferred_date' => ['required', 'date', 'after_or_equal:today'],
            'time_slot' => ['nullable', 'date_format:H:i'],
            'note' => ['nullable', 'string', 'max:1000'],
        ]);
        if ((int) \App\Models\Vehicle::whereKey($data['vehicle_id'])->value('customer_id') !== (int) $data['customer_id']) {
            throw ValidationException::withMessages(['vehicle_id' => ['Selected vehicle does not belong to this customer.']]);
        }
        $entry = AppointmentWaitlist::create($data + ['status' => 'Waiting']);
        return response()->json(['message' => 'Customer added to the appointment waitlist.', 'data' => $entry->load(['customer', 'vehicle', 'service'])], 201);
    }

    public function updateWaitlistEntry(Request $request, AppointmentWaitlist $appointmentWaitlist): JsonResponse
    {
        abort_unless($request->user()->hasPermission('can_manage_repairs'), 403);
        $data = $request->validate(['status' => ['required', Rule::in(['Waiting', 'Contacted', 'Booked', 'Removed'])], 'note' => ['nullable', 'string', 'max:1000']]);
        $appointmentWaitlist->update($data);
        return response()->json(['message' => 'Waitlist entry updated.', 'data' => $appointmentWaitlist->fresh(['customer', 'vehicle', 'service'])]);
    }

    public function saveWaitlistEntry(Request $request, AppointmentWaitlist $appointmentWaitlist): JsonResponse
    {
        abort_unless($request->user()->hasPermission('can_manage_repairs'), 403);
        $data = $request->validate([
            'customer_id' => ['sometimes', 'exists:customers,id'],
            'vehicle_id' => ['sometimes', 'exists:vehicles,id'],
            'service_id' => ['nullable', 'exists:services,id'],
            'preferred_date' => ['sometimes', 'date', 'after_or_equal:today'],
            'time_slot' => ['nullable', 'date_format:H:i'],
            'status' => ['sometimes', Rule::in(['Waiting', 'Contacted', 'Booked', 'Removed'])],
            'note' => ['nullable', 'string', 'max:1000'],
        ]);
        $customerId = (int) ($data['customer_id'] ?? $appointmentWaitlist->customer_id);
        $vehicleId = (int) ($data['vehicle_id'] ?? $appointmentWaitlist->vehicle_id);
        if ((int) \App\Models\Vehicle::whereKey($vehicleId)->value('customer_id') !== $customerId) {
            throw ValidationException::withMessages(['vehicle_id' => ['Selected vehicle does not belong to this customer.']]);
        }
        $appointmentWaitlist->update($data);
        return response()->json(['message' => 'Waitlist entry updated.', 'data' => $appointmentWaitlist->fresh(['customer', 'vehicle', 'service'])]);
    }

    public function partsRequests(Request $request): JsonResponse
    {
        $query = PartsRequest::with(['repairOrder:id,customer_id,vehicle_id,status', 'part:id,name,sku,stock_qty', 'requester:id,name', 'reviewer:id,name']);
        if ($request->user()->hasRole('mechanic')) $query->where('requested_by', $request->user()->id);
        return response()->json($query->latest()->paginate($this->perPage($request)));
    }

    public function createPartsRequest(Request $request): JsonResponse
    {
        $data = $request->validate([
            'repair_order_id' => ['required', 'exists:repair_orders,id'],
            'part_id' => ['required', 'exists:parts,id'],
            'quantity' => ['required', 'integer', 'min:1', 'max:1000'],
            'note' => ['nullable', 'string', 'max:1000'],
        ]);
        $order = RepairOrder::findOrFail($data['repair_order_id']);
        Gate::authorize('view', $order);
        $item = PartsRequest::create($data + ['requested_by' => $request->user()->id, 'status' => 'Pending']);
        return response()->json(['message' => 'Parts request submitted.', 'data' => $item->load(['part', 'repairOrder'])], 201);
    }

    public function reviewPartsRequest(Request $request, PartsRequest $partsRequest): JsonResponse
    {
        abort_unless($request->user()->hasPermission('can_approve_parts_requests'), 403);
        $data = $request->validate(['status' => ['required', Rule::in(['Approved', 'Rejected'])], 'note' => ['nullable', 'string', 'max:1000']]);
        DB::transaction(function () use ($partsRequest, $data, $request) {
            $lockedRequest = PartsRequest::whereKey($partsRequest->id)->lockForUpdate()->firstOrFail();
            if ($lockedRequest->status !== 'Pending') {
                throw ValidationException::withMessages(['status' => ['This request has already been reviewed.']]);
            }

            if ($data['status'] === 'Approved') {
                $part = \App\Models\Part::whereKey($lockedRequest->part_id)->lockForUpdate()->firstOrFail();
                if ($part->stock_qty < $lockedRequest->quantity) {
                    throw ValidationException::withMessages(['quantity' => ["Insufficient stock for {$part->name}."]]);
                }

                $order = RepairOrder::whereKey($lockedRequest->repair_order_id)->lockForUpdate()->firstOrFail();
                $existing = $order->parts()->where('parts.id', $part->id)->first();
                $quantity = (int) ($existing?->pivot->quantity ?? 0) + (int) $lockedRequest->quantity;
                $unitPrice = (float) ($existing?->pivot->unit_price ?? $part->unit_price);
                $previousQty = (int) $part->stock_qty;
                $nextQty = $previousQty - (int) $lockedRequest->quantity;
                $part->update(['stock_qty' => $nextQty]);
                StockAdjustment::create([
                    'part_id' => $part->id,
                    'adjusted_by' => $request->user()->id,
                    'change' => -(int) $lockedRequest->quantity,
                    'previous_qty' => $previousQty,
                    'new_qty' => $nextQty,
                    'reason' => 'Issued for RO-'.str_pad((string) $order->id, 4, '0', STR_PAD_LEFT).' via approved parts request #'.$lockedRequest->id,
                    'adjusted_at' => now(),
                ]);
                $order->parts()->syncWithoutDetaching([$part->id => ['quantity' => $quantity, 'unit_price' => $unitPrice]]);
                $partsTotal = (float) $order->parts()->get()->sum(fn ($item) => (int) $item->pivot->quantity * (float) $item->pivot->unit_price);
                $order->update(['parts_total' => round($partsTotal, 2)]);

                $invoice = Invoice::where('repair_order_id', $order->id)->lockForUpdate()->first();
                if ($invoice && $invoice->status !== 'Void') {
                    $subtotal = round((float) $order->labor_total + $partsTotal, 2);
                    $invoice->update(['subtotal' => $subtotal, 'total' => round($subtotal + (float) $invoice->tax, 2)]);
                    $invoice->syncPaymentStatus();
                }
            }

            $lockedRequest->update(['status' => $data['status'], 'reviewed_by' => $request->user()->id, 'note' => $data['note'] ?? $lockedRequest->note]);
        });
        return response()->json(['message' => 'Parts request reviewed.', 'data' => $partsRequest->fresh(['part', 'requester', 'reviewer'])]);
    }

    public function startWork(Request $request, RepairOrder $repairOrder): JsonResponse
    {
        Gate::authorize('update', $repairOrder);
        $active = RepairWorkSession::where('repair_order_id', $repairOrder->id)->whereNull('ended_at')->first();
        if ($active) return response()->json(['message' => 'A work timer is already running.', 'data' => $active], 409);
        $session = RepairWorkSession::create(['repair_order_id' => $repairOrder->id, 'user_id' => $request->user()->id, 'started_at' => now()]);
        return response()->json(['message' => 'Work timer started.', 'data' => $session], 201);
    }

    public function stopWork(Request $request, RepairOrder $repairOrder): JsonResponse
    {
        Gate::authorize('update', $repairOrder);
        $session = RepairWorkSession::where('repair_order_id', $repairOrder->id)->where('user_id', $request->user()->id)->whereNull('ended_at')->first();
        if (! $session) return response()->json(['message' => 'No active work timer was found.'], 404);
        $session->update(['ended_at' => now(), 'note' => $request->validate(['note' => ['nullable', 'string', 'max:1000']])['note'] ?? null]);
        return response()->json(['message' => 'Work timer stopped.', 'data' => $session]);
    }

    public function workSessions(Request $request, RepairOrder $repairOrder): JsonResponse
    {
        Gate::authorize('view', $repairOrder);
        return response()->json(['data' => $repairOrder->id ? RepairWorkSession::with('user:id,name')->where('repair_order_id', $repairOrder->id)->latest()->get() : []]);
    }

    public function photos(Request $request, RepairOrder $repairOrder): JsonResponse
    {
        Gate::authorize('view', $repairOrder);
        $photos = RepairPhoto::with('user:id,name')->where('repair_order_id', $repairOrder->id)->latest()->get()
            ->map(fn (RepairPhoto $photo) => [
                'id' => $photo->id,
                'caption' => $photo->caption,
                'created_at' => $photo->created_at,
                'user' => $photo->user,
                'url' => url("/api/repair-photos/{$photo->id}"),
            ]);
        return response()->json(['data' => $photos]);
    }

    public function uploadPhoto(Request $request, RepairOrder $repairOrder): JsonResponse
    {
        Gate::authorize('update', $repairOrder);
        $data = $request->validate(['photo' => ['required', 'image', 'max:10240'], 'caption' => ['nullable', 'string', 'max:255']]);
        $path = $data['photo']->store("repair-photos/{$repairOrder->id}");
        $photo = RepairPhoto::create(['repair_order_id' => $repairOrder->id, 'user_id' => $request->user()->id, 'path' => $path, 'caption' => $data['caption'] ?? null]);
        return response()->json(['message' => 'Repair photo uploaded.', 'data' => ['id' => $photo->id, 'caption' => $photo->caption]], 201);
    }

    public function showPhoto(Request $request, RepairPhoto $repairPhoto)
    {
        Gate::authorize('view', $repairPhoto->repairOrder);
        abort_unless(Storage::disk()->exists($repairPhoto->path), 404);
        return Storage::disk()->response($repairPhoto->path);
    }

    public function showPublicPhoto(RepairPhoto $repairPhoto)
    {
        abort_unless(Storage::disk()->exists($repairPhoto->path), 404);
        return Storage::disk()->response($repairPhoto->path);
    }
}
