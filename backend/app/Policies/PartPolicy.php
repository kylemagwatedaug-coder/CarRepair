<?php

namespace App\Policies;

use App\Models\Part;
use App\Models\User;
use App\Models\WorkshopSetting;

class PartPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasPermission('can_view_inventory');
    }

    public function view(User $user, Part $part): bool
    {
        return $user->hasPermission('can_view_inventory');
    }

    public function create(User $user): bool
    {
        return $this->canManageInventory($user);
    }

    public function update(User $user, Part $part): bool
    {
        return $this->canManageInventory($user);
    }

    public function adjustStock(User $user, Part $part): bool
    {
        return $this->canManageInventory($user);
    }

    public function delete(User $user, Part $part): bool
    {
        return $user->hasRole('admin', 'manager') && $user->hasPermission('can_manage_inventory');
    }

    private function canManageInventory(User $user): bool
    {
        return $user->hasPermission('can_manage_inventory');
    }
}
