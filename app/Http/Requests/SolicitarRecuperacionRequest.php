<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class SolicitarRecuperacionRequest extends FormRequest
{
    protected $redirectRoute = 'password.request';

    protected function prepareForValidation(): void
    {
        $correo = $this->validationData()['email'] ?? null;
        if (is_string($correo)) {
            $this->merge(['email' => mb_strtolower(trim($correo))]);
        }
    }

    public function validationData(): array
    {
        return $this->getInputSource()->all();
    }

    public function rules(): array
    {
        return ['email' => ['bail', 'required', 'string', 'email', 'max:255']];
    }

    public function messages(): array
    {
        return [
            'email.required' => 'Escribe tu correo electrónico.',
            'email.string' => 'Escribe un correo electrónico válido.',
            'email.email' => 'Escribe un correo electrónico válido.',
            'email.max' => 'El correo no debe superar los 255 caracteres.',
        ];
    }
}
