<?php

namespace App\Http\Controllers\Api;

use App\Http\Requests\Api\StoreWalkInRequest;
use App\Models\Customer;
use App\Models\RepairOrder;
use App\Models\Service;
use App\Models\Vehicle;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class WalkInController extends ApiController
{
    public function store(StoreWalkInRequest $request): JsonResponse
    {
        Gate::authorize('create', RepairOrder::class);
        $data = $request->validated();

        if ($existing = RepairOrder::where('walk_in_request_key', $data['request_key'])->first()) {
            return response()->json(['data' => $existing->load(['customer', 'vehicle', 'mechanic', 'services', 'parts']), 'duplicate' => true]);
        }

        $order = DB::transaction(function () use ($data) {
            $customer = isset($data['customer_id'])
                ? Customer::lockForUpdate()->findOrFail($data['customer_id'])
                : $this->findOrCreateCustomer($data['customer']);

            if (isset($data['vehicle_id'])) {
                $vehicle = Vehicle::lockForUpdate()->findOrFail($data['vehicle_id']);
                if ((int) $vehicle->customer_id !== (int) $customer->id) {
                    throw ValidationException::withMessages(['vehicle_id' => ['Selected vehicle does not belong to this customer.']]);
                }
            } else {
                $vehicleData = $data['vehicle'];
                $plate = strtoupper(trim($vehicleData['plate_no']));
                $vehicle = Vehicle::where('plate_no', $plate)->lockForUpdate()->first();
                if ($vehicle && (int) $vehicle->customer_id !== (int) $customer->id) {
                    throw ValidationException::withMessages(['vehicle.plate_no' => ['This plate number is already registered to another customer.']]);
                }
                $vehicle ??= Vehicle::create([
                    'customer_id' => $customer->id, 'plate_no' => $plate,
                    'make' => $vehicleData['make'], 'model' => $vehicleData['model'],
                    'vehicle_type' => $vehicleData['vehicle_type'] ?? null,
                    'mileage' => $vehicleData['mileage'] ?? 0,
                ]);
            }

            $services = Service::whereIn('id', $data['service_ids'])->where('is_active', true)->get();
            if ($services->count() !== count($data['service_ids'])) {
                throw ValidationException::withMessages(['service_ids' => ['One or more selected services are inactive.']]);
            }

            $laborTotal = round((float) $services->sum('base_price'), 2);
            $order = RepairOrder::create([
                'customer_id' => $customer->id,
                'vehicle_id' => $vehicle->id,
                'mechanic_id' => $data['mechanic_id'] ?? null,
                'source' => 'Walk-in',
                'appointment_at' => null,
                'arrived_at' => now(),
                'checked_in_at' => now(),
                'opened_at' => now(),
                'estimated_completion_at' => $data['estimated_completion_at'] ?? null,
                'status' => 'Diagnosing',
                'diagnosis' => $data['reported_problem'],
                'vehicle_condition' => $data['inspection'] ?? null,
                'notes' => 'Walk-in customer. Reported problem: '.$data['reported_problem'],
                'labor_total' => $laborTotal,
                'parts_total' => 0,
                'walk_in_request_key' => $data['request_key'],
            ]);
            foreach ($services as $service) {
                $order->services()->attach($service->id, ['hours_billed' => $service->labor_hours, 'price' => $service->base_price]);
            }
            return $order->load(['customer', 'vehicle', 'mechanic', 'services', 'parts']);
        });

        return response()->json(['message' => 'Walk-in customer and repair order registered.', 'data' => $order], 201);
    }

    private function findOrCreateCustomer(array $data): Customer
    {
        $phone = trim((string) ($data['phone'] ?? ''));
        $email = strtolower(trim((string) ($data['email'] ?? '')));
        $customer = null;
        if ($phone !== '') $customer = Customer::where('phone', $phone)->lockForUpdate()->first();
        if (! $customer && $email !== '') $customer = Customer::whereRaw('lower(email) = ?', [$email])->lockForUpdate()->first();
        if ($customer) return $customer;
        return Customer::create(['full_name' => $data['full_name'], 'phone' => $phone ?: null, 'email' => $email ?: null]);
    }
}
