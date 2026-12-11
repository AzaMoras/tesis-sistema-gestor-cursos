<?php

namespace App\Http\Requests;

use App\Services\AdministracionUsuariosService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

final class OperacionUsuarioRequest extends FormRequest
{
    public function validationData(): array
    {
        return $this->getInputSource()->all();
    }

    public function rules(): array
    {
        $confirmacion = ['confirmacion' => ['required', 'accepted']];
        if ($this->routeIs('gestion.usuarios.store')) {
            return $confirmacion + [
                'nombre' => ['required', 'string', 'max:255'],
                'correo' => ['required', 'email', 'max:255'],
                'rol' => ['required', Rule::in(AdministracionUsuariosService::ROLES_DE_PERSONAL)],
                'especialidad' => ['required_if:rol,instructor', 'nullable', 'string', 'max:180'],
            ];
        }

        $rol = ['rol' => ['required', Rule::in(AdministracionUsuariosService::ROLES_GESTIONABLES)]];
        $motivo = ['motivo' => ['required', 'string', 'max:4000']];

        return $confirmacion + match ($this->route('accion')) {
            'asignar' => $rol,
            'revocar' => $rol + $motivo,
            'suspender' => $motivo,
            default => [],
        };
    }

    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if (array_diff(array_keys($this->all()), ['_token', ...array_keys($this->rules())]) !== []) {
                    $validator->errors()->add('solicitud', 'La solicitud contiene campos que esta operación no admite.');
                }
            },
        ];
    }

    public function messages(): array
    {
        return [
            'confirmacion.required' => 'Confirma la operación para continuar.',
            'confirmacion.accepted' => 'Confirma la operación para continuar.',
            'nombre.required' => 'Escribe el nombre de la persona.',
            'nombre.string' => 'Escribe un nombre válido.',
            'nombre.max' => 'El nombre admite hasta 255 caracteres.',
            'correo.required' => 'Escribe el correo electrónico.',
            'correo.email' => 'Escribe un correo electrónico válido.',
            'correo.max' => 'El correo admite hasta 255 caracteres.',
            'rol.required' => 'Selecciona un rol.',
            'rol.in' => 'El rol solicitado está fuera de la administración institucional.',
            'especialidad.required_if' => 'Escribe la especialidad del instructor.',
            'especialidad.max' => 'La especialidad admite hasta 180 caracteres.',
            'motivo.required' => 'Escribe el motivo de la operación.',
            'motivo.string' => 'Escribe el motivo como texto.',
            'motivo.max' => 'El motivo admite hasta 4000 caracteres.',
        ];
    }

    public function destinoFormulario(): string
    {
        if ($this->routeIs('gestion.usuarios.store')) {
            return route('gestion.usuarios.create', $this->route('institucion'));
        }

        return route('gestion.usuarios.confirmar', [$this->route('institucion'), $this->route('usuario'), $this->route('accion')]);
    }

    protected function getRedirectUrl(): string
    {
        return $this->destinoFormulario();
    }
}
