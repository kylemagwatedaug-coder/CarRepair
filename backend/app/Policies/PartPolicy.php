<?php

namespace App\Policies;

use App\Models\Part;
use App\Models\User;
use App\Models\WorkshopSetting;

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
        return $user->hasRole('admin', 'manager');
    }

    private function canManageInventory(User $user): bool
    {
        if ($user->hasRole('admin', 'manager')) {
            return true;
        }

        if ($user->hasRole('staff', 'service_advisor')) {
            return WorkshopSetting::getBool('allow_staff_inventory', false);
        }

        return false;
    }
}
