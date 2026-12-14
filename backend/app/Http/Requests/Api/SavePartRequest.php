<?php

namespace App\Http\Requests\Api;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SavePartRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $required = $this->isMethod('POST') ? 'required' : 'sometimes';
        $partId = $this->route('part')?->id;

        $rules = [
            'supplier_id' => ['nullable', 'exists:suppliers,id'],
            'sku' => [$required, 'string', 'max:60', Rule::unique('parts', 'sku')->ignore($partId)],
            'name' => [$required, 'string', 'max:150'],
            'reorder_level' => [$required, 'integer', 'min:0'],
            'unit_cost' => [$required, 'numeric', 'min:0'],
            'unit_price' => [$required, 'numeric', 'min:0'],
        ];

        if ($this->isMethod('POST')) {
            $rules['stock_qty'] = ['required', 'integer', 'min:0'];
        }

        return $rules;
    }
}
