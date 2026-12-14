<?php

namespace App\Policies;

use App\Models\User;

abstract class StaffRecordPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->is_active;
    }

    public function view(User $user, mixed $model): bool
    {
        return $user->is_active;
    }

    public function create(User $user): bool
    {
        return $user->hasRole('admin', 'manager', 'service_advisor', 'staff');
    }

    public function update(User $user, mixed $model): bool
    {
        return $user->hasRole('admin', 'manager', 'service_advisor', 'staff');
    }

    public function delete(User $user, mixed $model): bool
    {
        return $user->hasRole('admin', 'manager');
    }
}
