<?php

namespace App\Http\Requests\Api;

use Carbon\Carbon;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class BookAppointmentRequest extends FormRequest
{
    public const TIME_SLOTS = ['08:00', '09:30', '11:00', '13:30', '15:00', '16:30'];

    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'service_id' => ['required_without:service_ids', 'nullable', 'exists:services,id'],
            'service_ids' => ['required_without:service_id', 'array', 'min:1'],
            'service_ids.*' => ['required', 'exists:services,id'],
            'full_name' => ['required', 'string', 'max:150'],
            'phone' => ['nullable', 'string', 'max:30'],
            'email' => ['required', 'email', 'max:150'],
            'vehicle_make' => ['required', 'string', 'max:80'],
            'vehicle_model' => ['required', 'string', 'max:80'],
            'plate_no' => ['required', 'string', 'max:30'],
            'preferred_date' => ['required', 'date', 'after_or_equal:today'],
            'time_slot' => ['required', Rule::in(self::TIME_SLOTS)],
            'mechanic_id' => ['nullable', 'integer', 'exists:employees,id'],
            'notes' => ['nullable', 'string', 'max:1000'],

            // Online downpayment / full payment fields (card info is validated only and never stored raw)
            'payment_option' => ['required', Rule::in(['downpayment', 'full'])],
            'payment_channel' => ['required', Rule::in(['card', 'qr'])],
            'cardholder_name' => ['required_if:payment_channel,card', 'nullable', 'string', 'min:2', 'max:120'],
            'card_number' => ['required_if:payment_channel,card', 'nullable', 'string', 'max:30'],
            'card_expiry' => ['required_if:payment_channel,card', 'nullable', 'string', 'regex:/^(0[1-9]|1[0-2])\/\d{2}$/'],
            'card_cvv' => ['required_if:payment_channel,card', 'nullable', 'string', 'regex:/^\d{3,4}$/'],
            'qr_wallet' => ['nullable', Rule::in(['GCash', 'Maya', 'Bank Transfer'])],
            'qr_reference_no' => ['required_if:payment_channel,qr', 'nullable', 'string', 'min:6', 'max:60', 'regex:/^[A-Za-z0-9\-_]+$/'],
        ];
    }

    public function messages(): array
    {
        return [
            'card_expiry.regex' => 'Expiry date must use MM/YY format.',
            'card_cvv.regex' => 'CVV must be 3 or 4 digits.',
            'qr_reference_no.required_if' => 'Please enter the QR payment reference number.',
            'qr_reference_no.regex' => 'Reference number may only contain letters, numbers, dashes, and underscores.',
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator) {
            if ($this->input('payment_channel') !== 'card') {
                return;
            }

            $digits = preg_replace('/\D+/', '', (string) $this->input('card_number', '')) ?? '';
            if (! preg_match('/^\d{13,19}$/', $digits)) {
                $validator->errors()->add('card_number', 'Card number must contain 13 to 19 digits.');
            }

            $expiry = (string) $this->input('card_expiry', '');
            if (preg_match('/^(0[1-9]|1[0-2])\/(\d{2})$/', $expiry, $matches)) {
                $month = (int) $matches[1];
                $year = 2000 + (int) $matches[2];
                $expiresAt = Carbon::create($year, $month, 1)->endOfMonth();

                if ($expiresAt->lt(now()->startOfDay())) {
                    $validator->errors()->add('card_expiry', 'This card has expired. Please check the expiry date.');
                }
            }
        });
    }
}
