<?php

namespace App\Policies;

use App\Models\Invoice;
use App\Models\User;

class InvoicePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->is_active;
    }

    public function view(User $user, Invoice $invoice): bool
    {
        return $user->is_active;
    }

    public function create(User $user): bool
    {
        return $user->hasRole('admin', 'manager', 'cashier', 'service_advisor');
    }

    public function update(User $user, Invoice $invoice): bool
    {
        return $user->hasRole('admin', 'manager', 'cashier', 'service_advisor');
    }

    public function delete(User $user, Invoice $invoice): bool
    {
        return $user->hasRole('admin', 'manager');
    }
}
