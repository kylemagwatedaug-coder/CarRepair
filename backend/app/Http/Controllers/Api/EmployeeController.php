<?php

namespace App\Http\Controllers\Api;

use App\Http\Requests\Api\SaveEmployeeRequest;
use App\Models\Employee;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class EmployeeController extends ApiController
{
    public function index(Request $request): JsonResponse
    {
        Gate::authorize('viewAny', Employee::class);

        $query = Employee::with('user')
            ->where('position', '!=', 'Administrator')
            ->where(function ($q) {
                $q->whereNull('user_id')
                    ->orWhereHas('user', fn ($u) => $u->where('role', '!=', 'admin'));
            });

        return $this->list($query, $request);
    }

    public function mechanics(Request $request): JsonResponse
    {
        Gate::authorize('viewAny', Employee::class);

        $date = is_string($request->query('date')) ? $request->query('date') : null;
        $timeSlot = is_string($request->query('time_slot')) ? $request->query('time_slot') : null;

        return response()->json([
            'data' => Employee::availabilityList($date, $timeSlot),
        ]);
    }

    public function store(SaveEmployeeRequest $request): JsonResponse
    {
        Gate::authorize('create', Employee::class);

        return $this->created(Employee::create($request->validated()));
    }

    public function show(Employee $employee): JsonResponse
    {
        Gate::authorize('view', $employee);

        return response()->json($employee->load('user'));
    }

    public function update(SaveEmployeeRequest $request, Employee $employee): JsonResponse
    {
        Gate::authorize('update', $employee);

        $employee->update($request->validated());

        return $this->updated($employee);
    }

    public function destroy(Employee $employee): JsonResponse
    {
        Gate::authorize('delete', $employee);

        $employee->delete();

        return response()->json(['message' => 'Employee deleted']);
    }
}
