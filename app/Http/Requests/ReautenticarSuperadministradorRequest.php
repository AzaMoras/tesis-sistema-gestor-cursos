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
        return self::reglas();
    }

    public function messages(): array
    {
        return self::mensajes();
    }

    public static function reglas(): array
    {
        return ['current_password' => ['bail', 'required', 'string', 'max:72', 'current_password:web']];
    }

    public static function mensajes(): array
    {
        return [
            'current_password.required' => 'Escribe tu contraseña actual.',
            'current_password.current_password' => 'La contraseña no coincide.',
        ];
    }
}
