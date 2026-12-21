<?php

namespace App\Policies;

use App\Models\User;

abstract class StaffRecordPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->is_active && $user->hasPermission('can_view_customers');
    }

    public function view(User $user, mixed $model): bool
    {
        return $user->is_active && $user->hasPermission('can_view_customers');
    }

    public function create(User $user): bool
    {
        return $user->hasPermission('can_manage_customers');
    }

    public function update(User $user, mixed $model): bool
    {
        return $user->hasPermission('can_manage_customers');
    }

    public function delete(User $user, mixed $model): bool
    {
        return $user->hasRole('admin', 'manager') && $user->hasPermission('can_manage_customers');
    }
}
