<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class LoginRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'username' => ['required', 'string', 'max:255'],
            'password' => ['required', 'string'],
            'client' => ['sometimes', 'in:android,web'],
            'installation' => ['nullable', 'uuid'],
        ];
    }

    public function messages(): array
    {
        return [
            'username.required' => 'Informe o usuário.',
            'password.required' => 'Informe a senha.',
        ];
    }
}
