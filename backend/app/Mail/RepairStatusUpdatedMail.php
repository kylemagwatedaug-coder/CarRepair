<?php

namespace App\Mail;

use App\Models\RepairOrder;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class RepairStatusUpdatedMail extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    public string $reference;

    public function __construct(
        public RepairOrder $repairOrder,
    ) {
        $this->reference = 'RO-'.str_pad((string) $repairOrder->id, 4, '0', STR_PAD_LEFT);
    }

    public function envelope(): Envelope
    {
        $statusLabel = $this->repairOrder->status === 'Ready for Pickup'
            ? 'Vehicle Ready for Pickup'
            : 'Service Completed';

        return new Envelope(
            subject: "Pitstop Auto Hub Update: {$statusLabel} ({$this->reference})",
        );
    }

    public function content(): Content
    {
        return new Content(
            view: 'emails.repair-status-updated',
        );
    }
}
