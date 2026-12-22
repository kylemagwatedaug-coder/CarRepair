<?php

namespace App\Mail;

use App\Models\Payment;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class PaymentReceiptMail extends Mailable
{
    use Queueable, SerializesModels;

    public string $invoiceCode;

    public string $orderCode;

    public string $paymentCode;

    public function __construct(public Payment $payment)
    {
        $this->invoiceCode = 'INV-'.str_pad((string) $payment->invoice_id, 4, '0', STR_PAD_LEFT);
        $this->orderCode = 'RO-'.str_pad((string) $payment->invoice?->repair_order_id, 4, '0', STR_PAD_LEFT);
        $this->paymentCode = 'PAY-'.str_pad((string) $payment->id, 4, '0', STR_PAD_LEFT);
    }

    public function envelope(): Envelope
    {
        return new Envelope(subject: "Pitstop Auto Hub Payment Receipt ({$this->paymentCode})");
    }

    public function content(): Content
    {
        return new Content(view: 'emails.payment-receipt');
    }
}
