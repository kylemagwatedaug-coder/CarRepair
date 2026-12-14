<?php

namespace App\Policies;

use App\Models\User;

class UserPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasRole('admin', 'manager');
    }

    public function view(User $user, User $target): bool
    {
        return $user->hasRole('admin', 'manager') || $user->id === $target->id;
    }

    public function create(User $user): bool
    {
        return $user->hasRole('admin', 'manager');
    }

    public function update(User $user, User $target): bool
    {
        return $user->hasRole('admin', 'manager');
    }

    public function delete(User $user, User $target): bool
    {
        return $user->hasRole('admin', 'manager') && $user->id !== $target->id;
    }
}
