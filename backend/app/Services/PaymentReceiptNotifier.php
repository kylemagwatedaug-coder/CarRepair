<?php

namespace App\Services;

use App\Mail\PaymentReceiptMail;
use App\Models\Payment;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Throwable;

class PaymentReceiptNotifier
{
    public function send(Payment $payment): array
    {
        $payment->loadMissing([
            'invoice.repairOrder.customer',
            'invoice.repairOrder.vehicle',
            'invoice.repairOrder.services',
            'invoice.repairOrder.parts',
            'invoice.payments.reversal',
            'reversal',
        ]);

        $claimed = Payment::query()
            ->whereKey($payment->id)
            ->whereIn('receipt_email_status', ['not_sent', 'failed', 'no_email'])
            ->update(['receipt_email_status' => 'sending', 'receipt_email_error' => null]);

        if (! $claimed) {
            $payment->refresh();
            return [
                'status' => $payment->receipt_email_status,
                'recipient' => $payment->invoice?->repairOrder?->customer?->email,
                'duplicate_prevented' => true,
            ];
        }

        $email = trim((string) ($payment->invoice?->repairOrder?->customer?->email ?? ''));
        if (! filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $payment->forceFill([
                'receipt_email_status' => 'no_email',
                'receipt_email_error' => 'Customer email address is missing or invalid.',
            ])->save();

            return ['status' => 'no_email', 'recipient' => null];
        }

        $mailer = (string) config('mail.default', 'log');
        try {
            Mail::to($email)->send(new PaymentReceiptMail($payment));
            $status = $mailer === 'log' ? 'logged' : 'sent';
            $payment->forceFill([
                'receipt_email_status' => $status,
                'receipt_email_sent_at' => $status === 'sent' ? now() : null,
                'receipt_email_error' => null,
            ])->save();

            return ['status' => $status, 'driver' => $mailer, 'recipient' => $email];
        } catch (Throwable $exception) {
            Log::warning('Payment receipt email failed.', [
                'payment_id' => $payment->id,
                'exception' => $exception::class,
                'message' => $exception->getMessage(),
            ]);
            $payment->forceFill([
                'receipt_email_status' => 'failed',
                'receipt_email_error' => mb_substr($exception->getMessage(), 0, 2000),
            ])->save();

            return ['status' => 'failed', 'driver' => $mailer, 'recipient' => $email];
        }
    }
}
