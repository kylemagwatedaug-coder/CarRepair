<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\BookAppointmentRequest;
use App\Models\Customer;
use App\Models\RepairOrder;
use App\Models\Service;
use App\Models\Vehicle;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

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
        $normalizedPlate = strtoupper(trim($data['plate_no']));
        $normalizedEmail = strtolower(trim($data['email']));
        $normalizedPhone = isset($data['phone']) && trim((string) $data['phone']) !== ''
            ? trim((string) $data['phone'])
            : null;

        $order = DB::transaction(function () use ($data, $services, $appointmentAt, $normalizedPlate, $normalizedEmail, $normalizedPhone) {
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

            $laborTotal = round((float) $services->sum('base_price'), 2);

            $order = RepairOrder::create([
                'customer_id' => $customer->id,
                'vehicle_id' => $vehicle->id,
                'appointment_at' => $appointmentAt,
                'status' => 'Pending',
                'notes' => $data['notes'] ?? null,
                'labor_total' => $laborTotal,
                'parts_total' => 0,
            ]);

            $syncData = $services->mapWithKeys(fn (Service $svc) => [
                $svc->id => [
                    'hours_billed' => $svc->labor_hours,
                    'price' => $svc->base_price,
                ],
            ])->all();

            $order->services()->attach($syncData);

            return $order->load(['vehicle', 'services']);
        });

        $serviceNames = $order->services->pluck('name')->values();

        return response()->json([
            'message' => 'Appointment confirmed successfully.',
            'data' => [
                'id' => $order->id,
                'reference' => 'RO-'.str_pad((string) $order->id, 4, '0', STR_PAD_LEFT),
                'status' => $order->status,
                'appointment_at' => $order->appointment_at?->toIso8601String(),
                'service' => $serviceNames->implode(', '),
                'services' => $serviceNames,
                'labor_total' => $order->labor_total,
                'vehicle' => [
                    'plate_no' => $order->vehicle->plate_no,
                    'make' => $order->vehicle->make,
                    'model' => $order->vehicle->model,
                ],
            ],
        ], 201);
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

        $orders = RepairOrder::with(['vehicle', 'services'])
            ->whereHas('vehicle', fn ($q) => $q->where('plate_no', $plate))
            ->whereHas('customer', function ($q) use ($email, $phone) {
                if ($email !== null) {
                    $q->where('email', $email);
                } else {
                    $q->where('phone', $phone);
                }
            })
            ->whereNotNull('appointment_at')
            ->latest('appointment_at')
            ->limit(10)
            ->get()
            ->map(fn (RepairOrder $order) => [
                'id' => $order->id,
                'reference' => 'RO-'.str_pad((string) $order->id, 4, '0', STR_PAD_LEFT),
                'status' => $order->status,
                'appointment_at' => $order->appointment_at?->toIso8601String(),
                'service' => $order->services->pluck('name')->implode(', ') ?: 'General Service',
                'vehicle' => $order->vehicle ? "{$order->vehicle->make} {$order->vehicle->model} ({$order->vehicle->plate_no})" : '—',
                'notes' => $order->notes,
            ]);

        return response()->json(['data' => $orders]);
    }
}
