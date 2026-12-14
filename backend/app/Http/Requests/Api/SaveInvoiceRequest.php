<?php

namespace App\Http\Requests\Api;

use App\Models\Invoice;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SaveInvoiceRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        if ($this->isMethod('POST')) {
            return [
                'repair_order_id' => ['required', 'exists:repair_orders,id', 'unique:invoices,repair_order_id'],
                'issued_at' => ['required', 'date'],
                'subtotal' => ['nullable', 'numeric', 'min:0'],
                'tax' => ['required', 'numeric', 'min:0'],
                'status' => ['required', Rule::in(Invoice::STATUSES)],
            ];
        }

        return [
            'status' => ['sometimes', 'required', Rule::in(Invoice::STATUSES)],
        ];
    }
}
