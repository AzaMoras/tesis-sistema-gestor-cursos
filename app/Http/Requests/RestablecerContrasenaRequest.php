<?php

namespace App\Http\Requests;

use Closure;
use Illuminate\Validation\Rules\Password;

final class RestablecerContrasenaRequest extends SolicitarRecuperacionRequest
{
    protected $redirectRoute = 'password.reset';

    public function rules(): array
    {
        return parent::rules() + [
            'codigo' => ['bail', 'required', 'string', 'max:4096'],
            'password' => ['bail', 'required', 'string', 'max:72', function (string $campo, mixed $valor, Closure $fallar): void {
                if (strlen($valor) > 72) {
                    $fallar('La contraseña es demasiado larga. Usa menos caracteres.');
                }
            }, 'confirmed', Password::min(12)->mixedCase()->numbers()->symbols()],
            'password_confirmation' => ['required', 'string'],
        ];
    }

    public function messages(): array
    {
        return parent::messages() + [
            'codigo.required' => 'Vuelve a abrir el enlace o escribe el código que recibiste.',
            'codigo.string' => 'Escribe un código válido.',
            'codigo.max' => 'Escribe un código válido.',
            'password.required' => 'Escribe tu nueva contraseña.',
            'password.string' => 'Escribe una contraseña válida.',
            'password.max' => 'La contraseña no debe superar los 72 caracteres.',
            'password.confirmed' => 'La confirmación de contraseña no coincide.',
            'password.min' => 'La contraseña debe tener al menos 12 caracteres.',
            'password.mixed' => 'La contraseña debe incluir mayúsculas y minúsculas.',
            'password.numbers' => 'La contraseña debe incluir un número.',
            'password.symbols' => 'La contraseña debe incluir un símbolo.',
            'password_confirmation.required' => 'Confirma tu contraseña.',
            'password_confirmation.string' => 'Escribe una confirmación de contraseña válida.',
        ];
    }
}
