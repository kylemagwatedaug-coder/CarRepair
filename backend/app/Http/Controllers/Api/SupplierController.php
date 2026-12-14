<?php

namespace App\Http\Controllers\Api;

use App\Http\Requests\Api\SaveSupplierRequest;
use App\Models\Supplier;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class SupplierController extends ApiController
{
    public function index(Request $request): JsonResponse
    {
        Gate::authorize('viewAny', Supplier::class);

        return $this->list(Supplier::withCount('parts'), $request);
    }

    public function store(SaveSupplierRequest $request): JsonResponse
    {
        Gate::authorize('create', Supplier::class);

        return $this->created(Supplier::create($request->validated()));
    }

    public function show(Supplier $supplier): JsonResponse
    {
        Gate::authorize('view', $supplier);

        return response()->json($supplier->load('parts'));
    }

    public function update(SaveSupplierRequest $request, Supplier $supplier): JsonResponse
    {
        Gate::authorize('update', $supplier);

        $supplier->update($request->validated());

        return $this->updated($supplier);
    }

    public function destroy(Supplier $supplier): JsonResponse
    {
        Gate::authorize('delete', $supplier);

        if ($supplier->parts()->exists()) {
            return response()->json([
                'message' => 'Supplier has linked parts and cannot be deleted.',
            ], 409);
        }

        $supplier->delete();

        return response()->json(['message' => 'Supplier deleted']);
    }
}
