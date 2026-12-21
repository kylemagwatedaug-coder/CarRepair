<?php

namespace App\Http\Controllers\Api;

use App\Http\Requests\Api\SaveCustomerRequest;
use App\Models\Customer;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class CustomerController extends ApiController
{
    public function index(Request $request): JsonResponse
    {
        Gate::authorize('viewAny', Customer::class);

        return $this->list(Customer::withCount(['vehicles', 'repairOrders']), $request);
    }

    public function store(SaveCustomerRequest $request): JsonResponse
    {
        Gate::authorize('create', Customer::class);

        return $this->created(Customer::create($request->validated()));
    }

    public function show(Customer $customer): JsonResponse
    {
        Gate::authorize('view', $customer);

        return response()->json(
            $customer->load([
                'vehicles',
                'repairOrders' => fn ($q) => $q->with(['vehicle', 'mechanic:id,full_name,position', 'services:id,name', 'invoice.payments.reversal'])->latest('id'),
            ])
        );
    }

    public function update(SaveCustomerRequest $request, Customer $customer): JsonResponse
    {
        Gate::authorize('update', $customer);

        $customer->update($request->validated());

        return $this->updated($customer);
    }

    public function destroy(Customer $customer): JsonResponse
    {
        Gate::authorize('delete', $customer);

        if ($customer->repairOrders()->exists()) {
            return response()->json([
                'message' => 'Customer has repair history and cannot be deleted.',
            ], 409);
        }

        $customer->delete();

        return response()->json(['message' => 'Customer deleted']);
    }
}
