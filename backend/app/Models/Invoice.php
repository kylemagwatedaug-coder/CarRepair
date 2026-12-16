<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Invoice extends Model
{
    public const STATUSES = ['Unpaid', 'Partially Paid', 'Paid', 'Void'];

    protected $fillable = ['repair_order_id', 'issued_at', 'subtotal', 'tax', 'total', 'status'];

    protected $appends = ['net_paid', 'balance_due'];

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

    public function getNetPaidAttribute(): float
    {
        if ($this->relationLoaded('payments')) {
            $paid = 0.0;
            $reversed = 0.0;
            foreach ($this->payments as $payment) {
                $paid += (float) $payment->amount;
                if ($payment->relationLoaded('reversal')) {
                    if ($payment->reversal) {
                        $reversed += (float) $payment->reversal->amount;
                    }
                } else {
                    $reversed += (float) ($payment->reversal()->value('amount') ?? 0);
                }
            }

            return round(max(0, $paid - $reversed), 2);
        }

        return $this->netPaidAmount();
    }

    public function getBalanceDueAttribute(): float
    {
        if ($this->status === 'Void') {
            return 0.0;
        }

        return round(max(0, (float) $this->total - $this->net_paid), 2);
    }

    public static function billingSummary(): array
    {
        $invoices = self::with('payments.reversal')
            ->where('status', '!=', 'Void')
            ->get();

        $totalBilled = round((float) $invoices->sum('total'), 2);
        $netCollected = round((float) $invoices->sum(fn (self $inv) => $inv->net_paid), 2);
        $unpaidPartial = $invoices->whereIn('status', ['Unpaid', 'Partially Paid']);
        $outstandingBalance = round((float) $unpaidPartial->sum(fn (self $inv) => $inv->balance_due), 2);

        return [
            'total_billed' => $totalBilled,
            'net_collected' => $netCollected,
            'outstanding_balance' => $outstandingBalance,
            'unpaid_partial_count' => $unpaidPartial->count(),
        ];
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

    public function syncPaymentStatus(?float $netPaid = null): void
    {
        if ($this->status === 'Void') {
            return;
        }

        $paid = $netPaid ?? $this->netPaidAmount();
        $status = 'Unpaid';
        if ($paid >= (float) $this->total - 0.0001) {
            $status = 'Paid';
        } elseif ($paid > 0) {
            $status = 'Partially Paid';
        }

        $this->update(['status' => $status]);
    }
}
