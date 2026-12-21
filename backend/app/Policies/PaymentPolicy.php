<?php

namespace App\Policies;

use App\Models\Payment;
use App\Models\User;
use App\Models\WorkshopSetting;

class PaymentPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->is_active && $this->canProcessPayments($user);
    }

    public function view(User $user, Payment $payment): bool
    {
        return $user->is_active && $this->canProcessPayments($user);
    }

    public function create(User $user): bool
    {
        return $this->canProcessPayments($user);
    }

    public function reverse(User $user, Payment $payment): bool
    {
        return $user->hasRole('admin', 'manager', 'cashier');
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
