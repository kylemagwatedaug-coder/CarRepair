<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Invoice extends Model
{
    public const STATUSES = ['Unpaid', 'Partially Paid', 'Paid', 'Void'];

    protected $fillable = ['repair_order_id', 'issued_at', 'subtotal', 'tax', 'total', 'status'];

    protected $casts = [
        'issued_at' => 'date',
        'subtotal' => 'decimal:2',
        'tax' => 'decimal:2',
        'total' => 'decimal:2',
    ];

    public function repairOrder()
    {
        return $this->belongsTo(RepairOrder::class);
    }

    public function payments()
    {
        return $this->hasMany(Payment::class);
    }

    public function netPaidAmount(): float
    {
        $paid = (float) $this->payments()->sum('amount');
        $reversed = (float) PaymentReversal::whereIn(
            'payment_id',
            $this->payments()->select('id')
        )->sum('amount');

        return round(max(0, $paid - $reversed), 2);
    }
}
