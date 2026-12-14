<?php

namespace App\Http\Requests\Api;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SaveUserRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $isPost = $this->isMethod('POST');
        $required = $isPost ? 'required' : 'sometimes';
        $userId = $this->route('user')?->id;

        return [
            'name' => [$required, 'string', 'max:120'],
            'email' => [$required, 'email', 'max:150', Rule::unique('users', 'email')->ignore($userId)],
            'password' => [$isPost ? 'required' : 'nullable', 'string', 'min:8'],
            'role' => [$required, 'in:admin,manager,service_advisor,cashier,mechanic,staff'],
            'is_active' => ['boolean'],
            'employee_id' => ['nullable', 'exists:employees,id'],
        ];
    }
}
