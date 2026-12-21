<?php

namespace App\Policies;

use App\Models\Service;
use App\Models\User;

class ServicePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->is_active;
    }

    public function view(User $user, Service $service): bool
    {
        return $user->is_active;
    }

    public function create(User $user): bool
    {
        return $user->hasRole('admin', 'manager');
    }

    public function update(User $user, Service $service): bool
    {
        return $user->hasRole('admin', 'manager');
    }

    public function delete(User $user, Service $service): bool
    {
        return $user->hasRole('admin', 'manager');
    }
}
