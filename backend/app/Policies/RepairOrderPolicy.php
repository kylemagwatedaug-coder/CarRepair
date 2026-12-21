<?php

namespace App\Policies;

use App\Models\RepairOrder;
use App\Models\User;

class RepairOrderPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->is_active && ($user->hasRole('mechanic') || $user->hasPermission('can_manage_repairs'));
    }

    public function view(User $user, RepairOrder $repairOrder): bool
    {
        if (! $user->is_active) {
            return false;
        }

        if ($user->hasRole('mechanic')) {
            return $this->isAssignedToMechanic($user, $repairOrder);
        }

        return $user->hasPermission('can_manage_repairs');
    }

    public function create(User $user): bool
    {
        return $user->hasPermission('can_manage_repairs');
    }

    public function update(User $user, RepairOrder $repairOrder): bool
    {
        if ($user->hasRole('mechanic')) {
            return $this->isAssignedToMechanic($user, $repairOrder);
        }

        return $user->hasPermission('can_manage_repairs');
    }

    public function updateStatus(User $user, RepairOrder $repairOrder): bool
    {
        if ($user->hasRole('mechanic')) {
            return $this->isAssignedToMechanic($user, $repairOrder);
        }

        return $user->hasPermission('can_manage_repairs');
    }

    public function confirm(User $user, RepairOrder $repairOrder): bool
    {
        return $user->hasRole('admin', 'manager', 'service_advisor', 'staff');
    }

    public function delete(User $user, RepairOrder $repairOrder): bool
    {
        return $user->hasPermission('can_manage_repairs') && $user->hasRole('admin', 'manager');
    }

    private function isAssignedToMechanic(User $user, RepairOrder $repairOrder): bool
    {
        $repairOrder->loadMissing('mechanic');

        return $repairOrder->mechanic !== null
            && (int) $repairOrder->mechanic->user_id === (int) $user->id;
    }
}
