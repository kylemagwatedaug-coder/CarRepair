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

        if ($driver === 'textbee') {
            $apiKey = config('services.textbee.api_key');
            if (empty($apiKey)) {
                throw new RuntimeException('TEXTBEE_API_KEY is not configured.');
            }

            $e164Recipient = str_starts_with($recipient, '+') ? $recipient : '+'.$recipient;
            $payload = [
                'recipients' => [$e164Recipient],
                'message' => $message,
            ];

            $deviceId = config('services.textbee.device_id');
            if (! empty($deviceId)) {
                $payload['deviceId'] = $deviceId;
            }

            $response = Http::withHeaders([
                'x-api-key' => $apiKey,
                'accept' => 'application/json',
            ])->timeout(15)->post('https://api.textbee.dev/api/v1/gateway/send-sms', $payload);

            if (! $response->successful()) {
                $detail = $response->json('message') ?? $response->body();
                throw new RuntimeException("TextBee SMS failed ({$response->status()}): {$detail}");
            }

            return [
                'status' => 'sent',
                'driver' => 'textbee',
                'recipient' => $e164Recipient,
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
