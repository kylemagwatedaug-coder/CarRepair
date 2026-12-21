<?php

namespace App\Policies;

use App\Models\Employee;
use App\Models\User;

class EmployeePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->is_active && ($user->hasPermission('can_manage_users') || $user->hasRole('service_advisor', 'staff'));
    }

    public function view(User $user, Employee $employee): bool
    {
        return $user->is_active && (
            $user->hasPermission('can_manage_users') || $user->hasRole('service_advisor', 'staff')
            || (int) $employee->user_id === (int) $user->id
        );
    }

    public function create(User $user): bool
    {
        return $user->hasPermission('can_manage_users');
    }

    public function update(User $user, Employee $employee): bool
    {
        return $user->hasPermission('can_manage_users');
    }

    public function delete(User $user, Employee $employee): bool
    {
        return $user->hasPermission('can_manage_users');
    }
}
