<?php

namespace App\Policies;

use App\Models\Payment;
use App\Models\User;

class PaymentPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->is_active;
    }

    public function view(User $user, Payment $payment): bool
    {
        return $user->is_active;
    }

    public function create(User $user): bool
    {
        return $user->hasRole('admin', 'manager', 'cashier', 'service_advisor');
    }

    public function reverse(User $user, Payment $payment): bool
    {
        return $user->hasRole('admin', 'manager', 'cashier');
    }
}
