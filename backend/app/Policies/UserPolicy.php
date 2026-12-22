<?php

namespace App\Policies;

use App\Models\User;

class UserPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasPermission('can_manage_users');
    }

    public function view(User $user, User $target): bool
    {
        return $user->hasPermission('can_manage_users') || $user->id === $target->id;
    }

    public function create(User $user): bool
    {
        return $user->hasPermission('can_manage_users');
    }

    public function update(User $user, User $target): bool
    {
        return $user->hasPermission('can_manage_users');
    }

    public function delete(User $user, User $target): bool
    {
        return $user->hasPermission('can_manage_users') && $user->id !== $target->id;
    }

    public function reviewRegistration(User $user, User $target): bool
    {
        return $user->is_active && $user->hasRole('admin') && $target->id !== $user->id;
    }
}
