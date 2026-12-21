<?php

namespace App\Policies;

use App\Models\Invoice;
use App\Models\User;
use App\Models\WorkshopSetting;

class InvoicePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->is_active && $this->canProcessPayments($user);
    }

    public function view(User $user, Invoice $invoice): bool
    {
        return $user->is_active && $this->canProcessPayments($user);
    }

    public function create(User $user): bool
    {
        return $this->canProcessPayments($user);
    }

    public function update(User $user, Invoice $invoice): bool
    {
        return $this->canProcessPayments($user);
    }

    public function delete(User $user, Invoice $invoice): bool
    {
        return $user->hasRole('admin', 'manager');
    }

    private function canProcessPayments(User $user): bool
    {
        if ($user->hasRole('admin', 'manager', 'cashier')) {
            return true;
        }

        if ($user->hasRole('staff', 'service_advisor')) {
            return WorkshopSetting::getBool('allow_staff_payments', true);
        }

        return false;
    }
}
