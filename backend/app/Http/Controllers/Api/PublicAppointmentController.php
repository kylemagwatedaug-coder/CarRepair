<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\BookAppointmentRequest;
use App\Mail\AppointmentBookedMail;
use App\Models\Customer;
use App\Models\Employee;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\RepairOrder;
use App\Models\Service;
use App\Models\Vehicle;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Throwable;

class PublicAppointmentController extends Controller
{
    private const SLOT_LABELS = [
        '08:00' => '08:00 AM',
        '09:30' => '09:30 AM',
        '11:00' => '11:00 AM',
        '13:30' => '01:30 PM',
        '15:00' => '03:00 PM',
        '16:30' => '04:30 PM',
    ];

    private const SLOT_CAPACITY = 2;

    public function services(): JsonResponse
    {
        $services = Service::where('is_active', true)
            ->orderBy('id')
            ->get(['id', 'name', 'labor_hours', 'base_price', 'description']);

        return response()->json(['data' => $services]);
    }

    public function mechanics(Request $request): JsonResponse
    {
        $date = is_string($request->query('date')) ? $request->query('date') : null;
        $timeSlot = is_string($request->query('time_slot')) ? $request->query('time_slot') : null;

        $slotBookedIds = $this->bookedMechanicIdsForSlot($date, $timeSlot);
        $inProgressIds = $this->inProgressMechanicIdsForDate($date);

        $mechanics = Employee::query()
            ->where(function ($query) {
                $query->where('position', 'like', '%Mechanic%')
                    ->orWhere('position', 'like', '%Technician%')
                    ->orWhere('position', 'like', '%Specialist%')
                    ->orWhere('position', 'like', '%Services%')
                    ->orWhereHas('user', fn ($u) => $u->where('role', 'mechanic'));
            })
            ->orderBy('id')
            ->get(['id', 'full_name', 'position', 'status'])
            ->map(function (Employee $emp) use ($slotBookedIds, $inProgressIds) {
                $reason = $this->mechanicUnavailableReason($emp, $slotBookedIds, $inProgressIds);
                $available = $reason === null;

                return [
                    'id' => $emp->id,
                    'full_name' => $emp->full_name,
                    'position' => $emp->position,
                    'status' => $emp->status,
                    'available' => $available,
                    'availability_label' => $available ? 'Available' : $reason,
                ];
            })
            ->values();

        return response()->json(['data' => $mechanics]);
    }

    public function slots(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'date' => ['required', 'date', 'after_or_equal:today'],
        ]);

        $date = Carbon::parse($validated['date'])->toDateString();

        $counts = RepairOrder::query()
            ->whereDate('appointment_at', $date)
            ->whereNotIn('status', ['Cancelled'])
            ->get(['appointment_at'])
            ->groupBy(fn (RepairOrder $order) => $order->appointment_at?->format('H:i'))
            ->map->count();

        $slots = collect(BookAppointmentRequest::TIME_SLOTS)->map(function (string $slot) use ($counts) {
            $booked = (int) ($counts[$slot] ?? 0);

            return [
                'value' => $slot,
                'label' => self::SLOT_LABELS[$slot] ?? $slot,
                'booked' => $booked,
                'capacity' => self::SLOT_CAPACITY,
                'available' => $booked < self::SLOT_CAPACITY,
            ];
        })->values();

        return response()->json([
            'date' => $date,
            'data' => $slots,
        ]);
    }

    public function store(BookAppointmentRequest $request): JsonResponse
    {
        $data = $request->validated();
        $serviceIds = collect($data['service_ids'] ?? [])
            ->when(empty($data['service_ids']) && ! empty($data['service_id']), fn ($c) => $c->push($data['service_id']))
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->values();

        $services = Service::where('is_active', true)->whereIn('id', $serviceIds)->get();
        if ($services->count() !== $serviceIds->count()) {
            throw ValidationException::withMessages([
                'service_ids' => ['One or more selected services are unavailable.'],
            ]);
        }

        $appointmentAt = Carbon::parse("{$data['preferred_date']} {$data['time_slot']}:00");
        $mechanicId = null;
        if (! empty($data['mechanic_id'])) {
            $mechanic = Employee::where('id', (int) $data['mechanic_id'])->first();
            $slotBookedIds = $this->bookedMechanicIdsForSlot($data['preferred_date'], $data['time_slot']);
            $inProgressIds = $this->inProgressMechanicIdsForDate($data['preferred_date']);

            if (! $mechanic || $this->mechanicUnavailableReason($mechanic, $slotBookedIds, $inProgressIds) !== null) {
                throw ValidationException::withMessages([
                    'mechanic_id' => ['Selected mechanic is not available for the chosen schedule.'],
                ]);
            }

            $mechanicId = $mechanic->id;
        }
        $normalizedPlate = strtoupper(trim($data['plate_no']));
        $normalizedEmail = strtolower(trim($data['email']));
        $normalizedPhone = isset($data['phone']) && trim((string) $data['phone']) !== ''
            ? trim((string) $data['phone'])
            : null;
        $estimatedLaborTotal = round((float) $services->sum('base_price'), 2);
        $paymentMeta = $this->resolveBookingPaymentPayload($data, $estimatedLaborTotal);

        $order = DB::transaction(function () use ($data, $services, $mechanicId, $appointmentAt, $normalizedPlate, $normalizedEmail, $normalizedPhone, $estimatedLaborTotal, $paymentMeta) {
            $slotCount = RepairOrder::where('appointment_at', $appointmentAt)
                ->whereNotIn('status', ['Cancelled'])
                ->lockForUpdate()
                ->count();

            if ($slotCount >= self::SLOT_CAPACITY) {
                throw ValidationException::withMessages([
                    'time_slot' => ['Selected time slot is fully booked. Please choose another time.'],
                ]);
            }

            $existingVehicle = Vehicle::with('customer')->where('plate_no', $normalizedPlate)->first();

            if ($existingVehicle) {
                $customer = $existingVehicle->customer;
                $emailMatches = $customer->email && strcasecmp((string) $customer->email, $normalizedEmail) === 0;
                $phoneMatches = $normalizedPhone !== null && trim((string) $customer->phone) === $normalizedPhone;

                if (! $emailMatches && ! $phoneMatches) {
                    throw ValidationException::withMessages([
                        'plate_no' => ['This plate number is registered to another customer contact.'],
                    ]);
                }

                $customer->update([
                    'full_name' => $data['full_name'],
                    'phone' => $normalizedPhone ?? $customer->phone,
                    'email' => $normalizedEmail,
                ]);

                $existingVehicle->update([
                    'make' => $data['vehicle_make'],
                    'model' => $data['vehicle_model'],
                ]);
                $vehicle = $existingVehicle;
            } else {
                $customer = Customer::where('email', $normalizedEmail)
                    ->when($normalizedPhone, fn ($q) => $q->orWhere('phone', $normalizedPhone))
                    ->first();

                if ($customer) {
                    $customer->update([
                        'full_name' => $data['full_name'],
                        'phone' => $normalizedPhone ?? $customer->phone,
                        'email' => $normalizedEmail,
                    ]);
                } else {
                    $customer = Customer::create([
                        'full_name' => $data['full_name'],
                        'phone' => $normalizedPhone,
                        'email' => $normalizedEmail,
                    ]);
                }

                $vehicle = Vehicle::create([
                    'customer_id' => $customer->id,
                    'plate_no' => $normalizedPlate,
                    'make' => $data['vehicle_make'],
                    'model' => $data['vehicle_model'],
                ]);
            }

            $order = RepairOrder::create([
                'customer_id' => $customer->id,
                'vehicle_id' => $vehicle->id,
                'mechanic_id' => $mechanicId,
                'appointment_at' => $appointmentAt,
                'status' => 'Pending',
                'notes' => $data['notes'] ?? null,
                'labor_total' => $estimatedLaborTotal,
                'parts_total' => 0,
            ]);

            $syncData = $services->mapWithKeys(fn (Service $svc) => [
                $svc->id => [
                    'hours_billed' => $svc->labor_hours,
                    'price' => $svc->base_price,
                ],
            ])->all();

            $order->services()->attach($syncData);

            $invoice = Invoice::create([
                'repair_order_id' => $order->id,
                'issued_at' => now()->toDateString(),
                'subtotal' => $estimatedLaborTotal,
                'tax' => 0,
                'total' => $estimatedLaborTotal,
                'status' => 'Unpaid',
            ]);

            Payment::create([
                'invoice_id' => $invoice->id,
                'paid_at' => now()->toDateString(),
                'amount' => $paymentMeta['amount'],
                'method' => $paymentMeta['method'],
                'reference_no' => $paymentMeta['reference_no'],
            ]);

            $invoice->syncPaymentStatus($paymentMeta['amount']);

            return $order->load(['customer', 'vehicle', 'mechanic', 'services', 'invoice.payments.reversal']);
        });

        $emailResult = $this->sendBookingReceivedEmail($order);
        $serviceNames = $order->services->pluck('name')->values();
        $invoice = $order->invoice;

        return response()->json([
            'message' => 'Appointment booked and online payment recorded successfully.',
            'data' => [
                'id' => $order->id,
                'reference' => 'RO-'.str_pad((string) $order->id, 4, '0', STR_PAD_LEFT),
                'status' => $order->status,
                'appointment_at' => $order->appointment_at?->toIso8601String(),
                'service' => $serviceNames->implode(', '),
                'services' => $serviceNames,
                'labor_total' => $order->labor_total,
                'mechanic' => $order->mechanic?->full_name,
                'vehicle' => [
                    'plate_no' => $order->vehicle->plate_no,
                    'make' => $order->vehicle->make,
                    'model' => $order->vehicle->model,
                ],
                'payment' => [
                    'option' => $paymentMeta['option'],
                    'channel' => $paymentMeta['channel'],
                    'channel_label' => $paymentMeta['channel_label'],
                    'method' => $paymentMeta['method'],
                    'reference_no' => $paymentMeta['reference_no'],
                    'amount_paid' => $invoice ? $invoice->net_paid : $paymentMeta['amount'],
                    'total_estimate' => $invoice ? (float) $invoice->total : (float) $order->labor_total,
                    'balance_due' => $invoice ? $invoice->balance_due : 0.0,
                    'invoice_reference' => $invoice ? 'INV-'.str_pad((string) $invoice->id, 4, '0', STR_PAD_LEFT) : null,
                    'invoice_status' => $invoice?->status ?? 'Unpaid',
                ],
            ],
            'email' => $emailResult,
        ], 201);
    }

    public function cancel(Request $request, RepairOrder $repairOrder): JsonResponse
    {
        $data = $request->validate([
            'plate_no' => ['required', 'string', 'max:30'],
            'email' => ['required_without:phone', 'nullable', 'email', 'max:150'],
            'phone' => ['required_without:email', 'nullable', 'string', 'max:30'],
            'reason' => ['nullable', 'string', 'max:255'],
        ]);

        $this->ensurePublicOwnership($repairOrder, $data);

        if ($repairOrder->status !== 'Pending') {
            return response()->json([
                'message' => 'Only pending appointments can be cancelled online. Please contact the workshop.',
            ], 409);
        }

        $notes = $repairOrder->notes;
        if (! empty($data['reason'])) {
            $cancelNote = 'Cancelled by customer: '.trim($data['reason']);
            $notes = $notes ? "{$notes}\n{$cancelNote}" : $cancelNote;
        }

        $repairOrder->update([
            'status' => 'Cancelled',
            'notes' => $notes,
        ]);

        return response()->json([
            'message' => 'Appointment cancelled successfully.',
            'data' => $this->formatLookupOrder($repairOrder->fresh(['vehicle', 'mechanic', 'services', 'invoice.payments.reversal'])),
        ]);
    }

    public function reschedule(Request $request, RepairOrder $repairOrder): JsonResponse
    {
        $data = $request->validate([
            'plate_no' => ['required', 'string', 'max:30'],
            'email' => ['required_without:phone', 'nullable', 'email', 'max:150'],
            'phone' => ['required_without:email', 'nullable', 'string', 'max:30'],
            'preferred_date' => ['required', 'date', 'after_or_equal:today'],
            'time_slot' => ['required', Rule::in(BookAppointmentRequest::TIME_SLOTS)],
        ]);

        $this->ensurePublicOwnership($repairOrder, $data);

        if ($repairOrder->status !== 'Pending') {
            return response()->json([
                'message' => 'Only pending appointments can be rescheduled online. Please contact the workshop.',
            ], 409);
        }

        $appointmentAt = Carbon::parse("{$data['preferred_date']} {$data['time_slot']}:00");

        DB::transaction(function () use ($repairOrder, $appointmentAt) {
            $slotCount = RepairOrder::where('appointment_at', $appointmentAt)
                ->where('id', '!=', $repairOrder->id)
                ->whereNotIn('status', ['Cancelled'])
                ->lockForUpdate()
                ->count();

            if ($slotCount >= self::SLOT_CAPACITY) {
                throw ValidationException::withMessages([
                    'time_slot' => ['Selected time slot is fully booked. Please choose another time.'],
                ]);
            }

            if ($repairOrder->mechanic_id) {
                $mechanicBusy = RepairOrder::where('appointment_at', $appointmentAt)
                    ->where('id', '!=', $repairOrder->id)
                    ->where('mechanic_id', $repairOrder->mechanic_id)
                    ->whereNotIn('status', ['Cancelled', 'Completed'])
                    ->lockForUpdate()
                    ->exists();

                if ($mechanicBusy) {
                    throw ValidationException::withMessages([
                        'time_slot' => ['Your assigned mechanic is already booked for that schedule. Please choose another slot.'],
                    ]);
                }
            }

            $repairOrder->update(['appointment_at' => $appointmentAt]);
        });

        return response()->json([
            'message' => 'Appointment rescheduled successfully.',
            'data' => $this->formatLookupOrder($repairOrder->fresh(['vehicle', 'mechanic', 'services', 'invoice.payments.reversal'])),
        ]);
    }

    public function lookup(Request $request): JsonResponse
    {
        $data = $request->validate([
            'plate_no' => ['required', 'string', 'max:30'],
            'email' => ['required_without:phone', 'nullable', 'email', 'max:150'],
            'phone' => ['required_without:email', 'nullable', 'string', 'max:30'],
        ]);

        $plate = strtoupper(trim($data['plate_no']));
        $email = isset($data['email']) && trim((string) $data['email']) !== ''
            ? strtolower(trim((string) $data['email']))
            : null;
        $phone = isset($data['phone']) && trim((string) $data['phone']) !== ''
            ? trim((string) $data['phone'])
            : null;

        $orders = RepairOrder::with(['vehicle', 'mechanic', 'services', 'invoice.payments.reversal', 'photos'])
            ->whereHas('vehicle', fn ($q) => $q->where('plate_no', $plate))
            ->whereHas('customer', function ($q) use ($email, $phone) {
                if ($email !== null) {
                    $q->where('email', $email);
                } else {
                    $q->where('phone', $phone);
                }
            })
            ->orderByRaw('COALESCE(appointment_at, arrived_at, created_at) DESC')
            ->limit(10)
            ->get()
            ->map(fn (RepairOrder $order) => $this->formatLookupOrder($order));

        return response()->json(['data' => $orders]);
    }

    private function formatLookupOrder(RepairOrder $order): array
    {
        $invoice = $order->invoice;
        $latestPayment = $invoice?->payments?->first(fn (Payment $p) => $p->reversal === null);
        $totalEstimate = $invoice ? (float) $invoice->total : round((float) $order->labor_total + (float) $order->parts_total, 2);

        return [
            'id' => $order->id,
            'reference' => 'RO-'.str_pad((string) $order->id, 4, '0', STR_PAD_LEFT),
            'source' => $order->source ?: 'Booking',
            'status' => $order->status,
            'appointment_at' => $order->appointment_at?->toIso8601String(),
            'arrived_at' => $order->arrived_at?->toIso8601String(),
            'service' => $order->services->pluck('name')->implode(', ') ?: 'General Service',
            'mechanic' => $order->mechanic?->full_name,
            'vehicle' => $order->vehicle ? "{$order->vehicle->make} {$order->vehicle->model} ({$order->vehicle->plate_no})" : '—',
            'notes' => $order->notes,
            'total_estimate' => $totalEstimate,
            'amount_paid' => $invoice ? $invoice->net_paid : 0.0,
            'balance_due' => $invoice ? $invoice->balance_due : $totalEstimate,
            'invoice_status' => $invoice?->status ?? 'Unpaid',
            'payment_method' => $latestPayment?->method,
            'payment_reference' => $latestPayment?->reference_no,
            'photos' => $order->photos->map(fn ($photo) => [
                'id' => $photo->id,
                'caption' => $photo->caption,
                'created_at' => $photo->created_at,
                'url' => URL::temporarySignedRoute('public.repair-photos.show', now()->addMinutes(30), ['repairPhoto' => $photo->id]),
            ])->values(),
        ];
    }

    private function resolveBookingPaymentPayload(array $data, float $laborTotal): array
    {
        if ($laborTotal <= 0) {
            throw ValidationException::withMessages([
                'service_ids' => ['Selected service must have a valid payable amount.'],
            ]);
        }

        $option = ($data['payment_option'] ?? 'downpayment') === 'full' ? 'full' : 'downpayment';
        $amount = $option === 'full'
            ? round($laborTotal, 2)
            : round($laborTotal * 0.5, 2);

        $channel = ($data['payment_channel'] ?? 'card') === 'qr' ? 'qr' : 'card';

        if ($channel === 'card') {
            $digits = preg_replace('/\D+/', '', (string) ($data['card_number'] ?? '')) ?? '';
            $last4 = substr($digits, -4);
            $brand = str_starts_with($digits, '4')
                ? 'VISA'
                : (preg_match('/^(5[1-5]|2[2-7])/', $digits) ? 'MC' : (str_starts_with($digits, '3') ? 'AMEX' : 'CARD'));
            $authCode = strtoupper(Str::random(6));

            return [
                'option' => $option,
                'channel' => 'card',
                'amount' => $amount,
                'method' => 'Card',
                'reference_no' => "DEMO-{$brand}-{$last4}-{$authCode}",
                'channel_label' => "{$brand} •••• {$last4}",
            ];
        }

        $wallet = $data['qr_wallet'] ?? 'GCash';
        $method = $wallet === 'Bank Transfer' ? 'Bank Transfer' : 'GCash';
        $rawRef = strtoupper(trim((string) ($data['qr_reference_no'] ?? '')));
        $prefix = $wallet === 'Maya' ? 'QR-MAYA-' : ($wallet === 'Bank Transfer' ? 'QR-BANK-' : 'QR-GCASH-');
        $referenceNo = str_starts_with($rawRef, 'QR-') ? $rawRef : "{$prefix}{$rawRef}";

        return [
            'option' => $option,
            'channel' => 'qr',
            'amount' => $amount,
            'method' => $method,
            'reference_no' => $referenceNo,
            'channel_label' => "{$wallet} QR ({$rawRef})",
        ];
    }

    private function bookedMechanicIdsForSlot(?string $date, ?string $timeSlot): array
    {
        if (! $date || ! $timeSlot || ! in_array($timeSlot, BookAppointmentRequest::TIME_SLOTS, true)) {
            return [];
        }

        try {
            $slotAt = Carbon::parse("{$date} {$timeSlot}:00");
        } catch (Throwable) {
            return [];
        }

        return RepairOrder::query()
            ->where('appointment_at', $slotAt)
            ->whereNotNull('mechanic_id')
            ->whereNotIn('status', ['Cancelled', 'Completed'])
            ->pluck('mechanic_id')
            ->map(fn ($id) => (int) $id)
            ->all();
    }

    private function inProgressMechanicIdsForDate(?string $date): array
    {
        $targetDate = $date ?: now()->toDateString();
        if ($targetDate !== now()->toDateString()) {
            return [];
        }

        return RepairOrder::query()
            ->whereNotNull('mechanic_id')
            ->whereIn('status', ['Diagnosing', 'Waiting Approval', 'In Progress', 'Quality Check'])
            ->pluck('mechanic_id')
            ->map(fn ($id) => (int) $id)
            ->all();
    }

    private function mechanicUnavailableReason(Employee $emp, array $slotBookedIds, array $inProgressIds): ?string
    {
        if ($emp->status !== 'Active') {
            return 'Not Available (Inactive)';
        }
        if (in_array((int) $emp->id, $slotBookedIds, true)) {
            return 'Not Available (Booked)';
        }
        if (in_array((int) $emp->id, $inProgressIds, true)) {
            return 'Not Available (In Progress)';
        }

        return null;
    }

    private function ensurePublicOwnership(RepairOrder $order, array $data): void
    {
        $order->loadMissing(['vehicle', 'customer']);
        $plate = strtoupper(trim($data['plate_no']));
        $email = isset($data['email']) && trim((string) $data['email']) !== ''
            ? strtolower(trim((string) $data['email']))
            : null;
        $phone = isset($data['phone']) && trim((string) $data['phone']) !== ''
            ? trim((string) $data['phone'])
            : null;

        $plateMatches = $order->vehicle && strcasecmp($order->vehicle->plate_no, $plate) === 0;
        $emailMatches = $email !== null && $order->customer?->email && strcasecmp((string) $order->customer->email, $email) === 0;
        $phoneMatches = $phone !== null && trim((string) $order->customer?->phone) === $phone;

        if (! $order->appointment_at || ! $plateMatches || (! $emailMatches && ! $phoneMatches)) {
            abort(404, 'Matching appointment not found.');
        }
    }

    private function sendBookingReceivedEmail(RepairOrder $order): array
    {
        $email = trim((string) ($order->customer?->email ?? ''));
        $mailer = (string) config('mail.default', 'log');
        $result = [
            'status' => 'failed',
            'driver' => $mailer,
            'recipient' => $email,
        ];

        if ($email === '') {
            $result['error'] = 'Customer has no email address on file.';
            $order->update(['email_status' => 'failed']);

            return $result;
        }

        try {
            Mail::to($email)->send(new AppointmentBookedMail($order));
            $isQueued = config('queue.default', 'sync') !== 'sync';
            $status = $mailer === 'log' ? 'logged' : ($isQueued ? 'queued' : 'sent');
            $result['status'] = $status;
            $order->update([
                'email_status' => $status,
                'email_sent_at' => now(),
            ]);
        } catch (Throwable $e) {
            $result['error'] = $e->getMessage();
            $order->update(['email_status' => 'failed']);
        }

        return $result;
    }
}
