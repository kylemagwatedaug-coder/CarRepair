<?php

namespace App\Policies;

use App\Models\Part;
use App\Models\User;

class PartPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->is_active;
    }

    public function view(User $user, Part $part): bool
    {
        return $user->is_active;
    }

    public function create(User $user): bool
    {
        return $user->hasRole('admin', 'manager', 'service_advisor', 'inventory');
    }

    public function update(User $user, Part $part): bool
    {
        return $user->hasRole('admin', 'manager', 'service_advisor', 'inventory');
    }

    public function adjustStock(User $user, Part $part): bool
    {
        return $user->hasRole('admin', 'manager', 'inventory', 'service_advisor');
    }

    public function delete(User $user, Part $part): bool
    {
        return $user->hasRole('admin', 'manager');
    }
}
