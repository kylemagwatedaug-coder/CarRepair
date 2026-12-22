<?php

namespace App\Http\Controllers\Api;

use App\Http\Requests\Api\SaveUserRequest;
use App\Models\Employee;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Hash;

class UserController extends ApiController
{
    public function index(Request $request): JsonResponse
    {
        Gate::authorize('viewAny', User::class);

        return $this->list(User::with('employee'), $request);
    }

    public function store(SaveUserRequest $request): JsonResponse
    {
        Gate::authorize('create', User::class);

        $data = $request->validated();

        $user = DB::transaction(function () use ($data) {
            $user = User::create([
                'name' => $data['name'],
                'email' => $data['email'],
                'password' => Hash::make($data['password']),
                'role' => $data['role'],
                'is_active' => $data['is_active'] ?? true,
                'registration_status' => 'approved',
            ]);

            if (! empty($data['employee_id'])) {
                Employee::whereKey($data['employee_id'])->update(['user_id' => $user->id]);
            }

            return $user->load('employee');
        });

        return $this->created($user);
    }

    public function show(User $user): JsonResponse
    {
        Gate::authorize('view', $user);

        return response()->json($user->load('employee'));
    }

    public function update(SaveUserRequest $request, User $user): JsonResponse
    {
        Gate::authorize('update', $user);

        $data = $request->validated();

        DB::transaction(function () use ($user, $data) {
            $updates = collect($data)->only(['name', 'email', 'role', 'is_active'])->all();

            if (! empty($data['password'])) {
                $updates['password'] = Hash::make($data['password']);
            }

            $user->update($updates);

            if (array_key_exists('employee_id', $data)) {
                Employee::where('user_id', $user->id)->update(['user_id' => null]);
                if (! empty($data['employee_id'])) {
                    Employee::whereKey($data['employee_id'])->update(['user_id' => $user->id]);
                }
            }
        });

        return $this->updated($user->fresh('employee'));
    }

    public function destroy(User $user): JsonResponse
    {
        Gate::authorize('delete', $user);

        $user->tokens()->delete();
        $user->delete();

        return response()->json(['message' => 'User account deleted']);
    }

    public function approveRegistration(Request $request, User $user): JsonResponse
    {
        Gate::authorize('reviewRegistration', $user);
        abort_unless($user->registration_status === 'pending', 409, 'This account request has already been reviewed.');

        $user->update([
            'registration_status' => 'approved',
            'registration_reviewed_at' => now(),
            'registration_reviewed_by' => $request->user()->id,
            'is_active' => true,
        ]);

        return $this->updated($user->fresh('employee'));
    }

    public function rejectRegistration(Request $request, User $user): JsonResponse
    {
        Gate::authorize('reviewRegistration', $user);
        abort_unless($user->registration_status === 'pending', 409, 'This account request has already been reviewed.');

        $user->update([
            'registration_status' => 'rejected',
            'registration_reviewed_at' => now(),
            'registration_reviewed_by' => $request->user()->id,
            'is_active' => false,
        ]);

        return $this->updated($user->fresh('employee'));
    }
}
