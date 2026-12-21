<?php

namespace App\Policies;

use App\Models\Supplier;
use App\Models\User;
use App\Models\WorkshopSetting;

class SupplierPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->is_active && $this->canAccessSuppliers($user);
    }

    public function view(User $user, Supplier $supplier): bool
    {
        return $user->is_active && $this->canAccessSuppliers($user);
    }

    public function create(User $user): bool
    {
        return $this->canAccessSuppliers($user);
    }

    public function update(User $user, Supplier $supplier): bool
    {
        return $this->canAccessSuppliers($user);
    }

    public function delete(User $user, Supplier $supplier): bool
    {
        return $user->hasRole('admin', 'manager') && $user->hasPermission('can_manage_inventory');
    }

    private function canAccessSuppliers(User $user): bool
    {
        return $user->hasPermission('can_manage_inventory');
    }
}
