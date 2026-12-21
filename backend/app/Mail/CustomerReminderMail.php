<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Queue\SerializesModels;

class CustomerReminderMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(public string $messageText) {}

    public function build(): static
    {
        return $this->subject('Pitstop Auto Hub Reminder')
            ->html('<p>'.e($this->messageText).'</p>');
    }
}
