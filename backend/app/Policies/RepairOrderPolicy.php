<?php

namespace App\Policies;

use App\Models\RepairOrder;
use App\Models\User;

class RepairOrderPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->is_active;
    }

    public function view(User $user, RepairOrder $repairOrder): bool
    {
        return $user->is_active;
    }

    public function create(User $user): bool
    {
        return $user->hasRole('admin', 'manager', 'service_advisor', 'staff');
    }

    public function update(User $user, RepairOrder $repairOrder): bool
    {
        return $user->hasRole('admin', 'manager', 'service_advisor', 'mechanic', 'staff');
    }

    public function updateStatus(User $user, RepairOrder $repairOrder): bool
    {
        return $user->hasRole('admin', 'manager', 'service_advisor', 'mechanic', 'staff');
    }

    public function confirm(User $user, RepairOrder $repairOrder): bool
    {
        return $user->hasRole('admin', 'manager', 'service_advisor', 'staff');
    }

    public function delete(User $user, RepairOrder $repairOrder): bool
    {
        return $user->hasRole('admin', 'manager');
    }
}
