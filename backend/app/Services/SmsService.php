<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use RuntimeException;

class SmsService
{
    public function send(string $phone, string $message): array
    {
        $recipient = $this->normalizePhNumber($phone);
        $driver = config('services.sms.driver', 'log');

        if ($driver === 'brevo') {
            $apiKey = config('services.brevo.api_key');
            if (empty($apiKey)) {
                throw new RuntimeException('BREVO_API_KEY is not configured.');
            }

            $response = Http::withHeaders([
                'api-key' => $apiKey,
                'accept' => 'application/json',
            ])->timeout(15)->post('https://api.brevo.com/v3/transactionalSMS/send', [
                'sender' => config('services.brevo.sms_sender', 'CarRepair'),
                'recipient' => $recipient,
                'content' => $message,
                'type' => 'transactional',
            ]);

            if (! $response->successful()) {
                $detail = $response->json('message') ?? $response->body();
                throw new RuntimeException("Brevo SMS failed ({$response->status()}): {$detail}");
            }

            return [
                'status' => 'sent',
                'driver' => 'brevo',
                'recipient' => $recipient,
                'response' => $response->json(),
            ];
        }

        Log::info('CarRepair SMS (log driver)', [
            'recipient' => $recipient,
            'message' => $message,
        ]);

        return [
            'status' => 'logged',
            'driver' => 'log',
            'recipient' => $recipient,
        ];
    }

    public function normalizePhNumber(string $phone): string
    {
        $digits = preg_replace('/\D+/', '', $phone) ?? '';

        if (str_starts_with($digits, '09') && strlen($digits) === 11) {
            return '63'.substr($digits, 1);
        }

        if (str_starts_with($digits, '9') && strlen($digits) === 10) {
            return '63'.$digits;
        }

        if (str_starts_with($digits, '63')) {
            return $digits;
        }

        return $digits !== '' ? $digits : trim($phone);
    }
}
