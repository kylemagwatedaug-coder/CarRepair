<?php

namespace App\Http\Requests\Api;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SaveVehicleRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $required = $this->isMethod('POST') ? 'required' : 'sometimes';
        $vehicleId = $this->route('vehicle')?->id;

        return [
            'customer_id' => [$required, 'exists:customers,id'],
            'plate_no' => [$required, 'string', 'max:30', Rule::unique('vehicles', 'plate_no')->ignore($vehicleId)],
            'vin' => ['nullable', 'string', 'max:60', Rule::unique('vehicles', 'vin')->ignore($vehicleId)],
            'make' => [$required, 'string', 'max:80'],
            'model' => [$required, 'string', 'max:80'],
            'year' => ['nullable', 'integer', 'min:1950', 'max:'.(date('Y') + 1)],
            'mileage' => ['nullable', 'integer', 'min:0'],
            'vehicle_type' => ['nullable', 'string', 'max:60'],
        ];
    }
}
