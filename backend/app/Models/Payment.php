<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Payment extends Model
{
    public const METHODS = ['Cash', 'GCash', 'Card', 'Bank Transfer'];

    protected $fillable = ['invoice_id', 'paid_at', 'amount', 'method', 'reference_no'];

    protected $casts = [
        'paid_at' => 'date',
        'amount' => 'decimal:2',
    ];

    public function invoice()
    {
        return $this->belongsTo(Invoice::class);
    }

    public function reversal()
    {
        return $this->hasOne(PaymentReversal::class);
    }
}
