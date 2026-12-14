<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PaymentReversal extends Model
{
    protected $fillable = ['payment_id', 'reversed_by', 'reversed_at', 'amount', 'reason'];

    protected $casts = [
        'reversed_at' => 'datetime',
        'amount' => 'decimal:2',
    ];

    public function payment()
    {
        return $this->belongsTo(Payment::class);
    }

    public function reversedByUser()
    {
        return $this->belongsTo(User::class, 'reversed_by');
    }
}
