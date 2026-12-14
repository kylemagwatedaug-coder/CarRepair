<?php

namespace App\Http\Requests\Api;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SaveEmployeeRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $required = $this->isMethod('POST') ? 'required' : 'sometimes';
        $employeeId = $this->route('employee')?->id;

        return [
            'user_id' => ['nullable', 'exists:users,id'],
            'full_name' => [$required, 'string', 'max:150'],
            'phone' => ['nullable', 'string', 'max:30'],
            'email' => [$required, 'email', 'max:150', Rule::unique('employees', 'email')->ignore($employeeId)],
            'position' => [$required, 'string', 'max:80'],
            'hire_date' => ['nullable', 'date'],
            'status' => [$required, 'in:Active,Inactive'],
        ];
    }
}
