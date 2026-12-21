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
        return $user->hasPermission('can_process_payments');
    }

    private function canProcessPayments(User $user): bool
    {
        return $user->hasPermission('can_process_payments');
    }
}
