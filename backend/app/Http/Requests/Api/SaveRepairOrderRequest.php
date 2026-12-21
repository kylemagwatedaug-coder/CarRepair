<?php

namespace App\Http\Requests\Api;

use App\Models\RepairOrder;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SaveRepairOrderRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $isPost = $this->isMethod('POST');
        $required = $isPost ? 'required' : 'sometimes';

        return [
            'customer_id' => [$required, 'exists:customers,id'],
            'vehicle_id' => [$required, 'exists:vehicles,id'],
            'mechanic_id' => ['nullable', 'exists:employees,id'],
            'appointment_at' => ['nullable', 'date'],
            'status' => [$isPost ? 'required' : 'sometimes', Rule::in(RepairOrder::STATUSES)],
            'priority' => ['sometimes', Rule::in(RepairOrder::PRIORITIES)],
            'diagnosis' => ['nullable', 'string', 'max:2000'],
            'vehicle_condition' => ['nullable', 'string', 'max:2000'],
            'recommended_services' => ['nullable', 'string', 'max:2000'],
            'inspection_checklist' => ['sometimes', 'array', 'max:100'],
            'inspection_checklist.*.item' => ['required', 'string', 'max:120'],
            'inspection_checklist.*.status' => ['required', Rule::in(['Pass', 'Attention', 'Fail', 'Not Checked'])],
            'inspection_checklist.*.note' => ['nullable', 'string', 'max:500'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'labor_total' => ['nullable', 'numeric', 'min:0'],
            'parts_total' => ['nullable', 'numeric', 'min:0'],
            'services' => ['sometimes', 'array'],
            'services.*.service_id' => ['required', 'exists:services,id'],
            'services.*.hours_billed' => ['nullable', 'numeric', 'min:0'],
            'services.*.price' => ['nullable', 'numeric', 'min:0'],
            'parts' => ['sometimes', 'array'],
            'parts.*.part_id' => ['required', 'exists:parts,id'],
            'parts.*.quantity' => ['required', 'integer', 'min:1'],
            'parts.*.unit_price' => ['nullable', 'numeric', 'min:0'],
        ];
    }
}
