<?php

namespace App\Mail;

use App\Models\Invoice;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class InvoiceReceiptMail extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    public string $invoiceCode;

    public string $orderCode;

    public function __construct(
        public Invoice $invoice,
    ) {
        $this->invoiceCode = 'INV-'.str_pad((string) $invoice->id, 4, '0', STR_PAD_LEFT);
        $this->orderCode = 'RO-'.str_pad((string) $invoice->repair_order_id, 4, '0', STR_PAD_LEFT);
    }

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: "Pitstop Auto Hub Official Receipt ({$this->invoiceCode})",
        );
    }

    public function content(): Content
    {
        return new Content(
            view: 'emails.invoice-receipt',
        );
    }
}
