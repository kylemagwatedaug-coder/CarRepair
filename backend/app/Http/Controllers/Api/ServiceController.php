<?php

namespace App\Http\Controllers\Api;

use App\Http\Requests\Api\SaveServiceRequest;
use App\Models\Service;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class ServiceController extends ApiController
{
    public function index(Request $request): JsonResponse
    {
        Gate::authorize('viewAny', Service::class);

        return $this->list(Service::query(), $request);
    }

    public function store(SaveServiceRequest $request): JsonResponse
    {
        Gate::authorize('create', Service::class);

        return $this->created(Service::create($request->validated()));
    }

    public function show(Service $service): JsonResponse
    {
        Gate::authorize('view', $service);

        return response()->json($service);
    }

    public function update(SaveServiceRequest $request, Service $service): JsonResponse
    {
        Gate::authorize('update', $service);

        $service->update($request->validated());

        return $this->updated($service);
    }

    public function destroy(Service $service): JsonResponse
    {
        Gate::authorize('delete', $service);

        if ($service->repairOrders()->exists()) {
            return response()->json([
                'message' => 'Service is referenced by repair orders and cannot be deleted.',
            ], 409);
        }

        $service->delete();

        return response()->json(['message' => 'Service deleted']);
    }
}
