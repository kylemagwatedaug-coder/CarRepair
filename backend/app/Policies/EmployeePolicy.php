<?php

namespace App\Policies;

use App\Models\Employee;
use App\Models\User;

class EmployeePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->is_active && $user->hasRole('admin', 'manager', 'service_advisor', 'staff');
    }

    public function view(User $user, Employee $employee): bool
    {
        return $user->is_active && (
            $user->hasRole('admin', 'manager', 'service_advisor', 'staff')
            || (int) $employee->user_id === (int) $user->id
        );
    }

    public function create(User $user): bool
    {
        return $user->hasRole('admin', 'manager');
    }

    public function update(User $user, Employee $employee): bool
    {
        return $user->hasRole('admin', 'manager');
    }

    public function delete(User $user, Employee $employee): bool
    {
        return $user->hasRole('admin', 'manager');
    }
}
