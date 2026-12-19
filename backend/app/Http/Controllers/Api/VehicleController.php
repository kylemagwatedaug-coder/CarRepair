<?php

namespace App\Http\Controllers\Api;

use App\Http\Requests\Api\SaveVehicleRequest;
use App\Models\Vehicle;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class VehicleController extends ApiController
{
    public function index(Request $request): JsonResponse
    {
        Gate::authorize('viewAny', Vehicle::class);

        return $this->list(Vehicle::with('customer'), $request);
    }

    public function store(SaveVehicleRequest $request): JsonResponse
    {
        Gate::authorize('create', Vehicle::class);

        return $this->created(Vehicle::create($request->validated())->load('customer'));
    }

    public function show(Vehicle $vehicle): JsonResponse
    {
        Gate::authorize('view', $vehicle);

        return response()->json(
            $vehicle->load([
                'customer',
                'repairOrders' => fn ($q) => $q
                    ->with(['mechanic', 'services', 'parts', 'invoice'])
                    ->orderByDesc('id'),
            ])
        );
    }

    public function update(SaveVehicleRequest $request, Vehicle $vehicle): JsonResponse
    {
        Gate::authorize('update', $vehicle);

        $vehicle->update($request->validated());

        return $this->updated($vehicle->load('customer'));
    }

    public function destroy(Vehicle $vehicle): JsonResponse
    {
        Gate::authorize('delete', $vehicle);

        if ($vehicle->repairOrders()->exists()) {
            return response()->json([
                'message' => 'Vehicle has repair history and cannot be deleted.',
            ], 409);
        }

        $vehicle->delete();

        return response()->json(['message' => 'Vehicle deleted']);
    }
}
