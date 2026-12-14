<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

final class ReautenticarSuperadministradorRequest extends FormRequest
{
    public function validationData(): array
    {
        return $this->getInputSource()->all();
    }

    public function rules(): array
    {
        return ['current_password' => ['bail', 'required', 'string', 'max:72', 'current_password:web']];
    }

    public function messages(): array
    {
        return ['current_password.current_password' => 'La contraseña no coincide.'];
    }
}
