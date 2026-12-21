<?php

namespace App\Http\Requests\Api;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreWalkInRequest extends FormRequest
{
    public function authorize(): bool { return true; }

    public function rules(): array
    {
        return [
            'request_key' => ['required', 'uuid'],
            'customer_id' => ['nullable', 'integer', 'exists:customers,id', 'required_without:customer'],
            'customer' => ['nullable', 'array', 'required_without:customer_id'],
            'customer.full_name' => ['required_with:customer', 'string', 'max:150'],
            'customer.phone' => ['nullable', 'string', 'max:30'],
            'customer.email' => ['nullable', 'email', 'max:150'],
            'vehicle_id' => ['nullable', 'integer', 'exists:vehicles,id', 'required_without:vehicle'],
            'vehicle' => ['nullable', 'array', 'required_without:vehicle_id'],
            'vehicle.plate_no' => ['required_with:vehicle', 'string', 'max:30'],
            'vehicle.make' => ['required_with:vehicle', 'string', 'max:80'],
            'vehicle.model' => ['required_with:vehicle', 'string', 'max:80'],
            'vehicle.vehicle_type' => ['nullable', 'string', 'max:60'],
            'vehicle.mileage' => ['nullable', 'integer', 'min:0'],
            'reported_problem' => ['required', 'string', 'max:2000'],
            'inspection' => ['nullable', 'string', 'max:2000'],
            'service_ids' => ['required', 'array', 'min:1'],
            'service_ids.*' => ['required', 'integer', 'distinct', 'exists:services,id'],
            'mechanic_id' => ['nullable', 'integer', 'exists:employees,id'],
            'estimated_completion_at' => ['nullable', 'date', 'after_or_equal:now'],
        ];
    }
}
