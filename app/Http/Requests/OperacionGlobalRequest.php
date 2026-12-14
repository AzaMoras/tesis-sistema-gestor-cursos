<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

final class OperacionGlobalRequest extends FormRequest
{
    public function validationData(): array
    {
        return $this->getInputSource()->all();
    }

    protected function prepareForValidation(): void
    {
        $entrada = $this->getInputSource()->all();
        foreach (['nombre', 'correo', 'slug', 'correo_contacto', 'motivo'] as $campo) {
            if (is_string($entrada[$campo] ?? null)) {
                $valor = trim($entrada[$campo]);
                $this->merge([$campo => in_array($campo, ['correo', 'correo_contacto', 'slug'], true) ? mb_strtolower($valor) : $valor]);
            }
        }
    }

    public function rules(): array
    {
        return ['confirmacion' => ['required', 'accepted']] + match ($this->route()->getName()) {
            'superadministracion.cuentas.crear', 'superadministracion.cuentas.editar' => [
                'nombre' => ['required', 'string', 'max:255'],
                'correo' => ['required', 'string', 'email', 'max:255'],
            ],
            'superadministracion.instituciones.crear', 'superadministracion.instituciones.editar' => [
                'nombre' => ['required', 'string', 'max:180'],
                'slug' => ['required', 'string', 'max:150', 'regex:/\A[a-z0-9]+(?:-[a-z0-9]+)*\z/'],
                'correo_contacto' => ['nullable', 'string', 'email', 'max:190'],
            ],
            'superadministracion.cuentas.desactivar', 'superadministracion.roles.global.revocar',
            'superadministracion.roles.institucional.revocar' => ['motivo' => ['required', 'string', 'max:4000']],
            default => [],
        };
    }

    public function after(): array
    {
        return [function (Validator $validator): void {
            if (array_diff(array_keys($this->all()), ['_token', '_method', ...array_keys($this->rules())])) {
                $validator->errors()->add('solicitud', 'La solicitud contiene campos que esta operación no admite.');
            }
        }];
    }

    public function messages(): array
    {
        return [
            'confirmacion.required' => 'Confirma la operación para continuar.',
            'confirmacion.accepted' => 'Confirma la operación para continuar.',
            'motivo.required' => 'Escribe el motivo de la operación.',
            'slug.regex' => 'Usa letras, números y guiones para el identificador.',
        ];
    }
}
