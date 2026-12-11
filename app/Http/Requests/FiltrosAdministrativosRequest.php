<?php

namespace App\Http\Requests;

use App\Services\AdministracionUsuariosService;
use App\Services\ConsultaAdministracionInstitucional;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class FiltrosAdministrativosRequest extends FormRequest
{
    public function rules(): array
    {
        $pagina = ['page' => ['nullable', 'integer', 'min:1', 'max:100000']];
        if ($this->routeIs('gestion.historial')) {
            return $pagina + [
                'accion' => ['nullable', Rule::in(array_keys(ConsultaAdministracionInstitucional::OPERACIONES))],
                'desde' => ['nullable', 'date_format:Y-m-d'],
                'hasta' => ['nullable', 'date_format:Y-m-d', Rule::when($this->filled('desde'), ['after_or_equal:desde'])],
            ];
        }

        return $pagina + [
            'q' => ['nullable', 'string', 'max:255'],
            'rol' => ['nullable', Rule::in(AdministracionUsuariosService::ROLES_GESTIONABLES)],
            'acceso' => ['nullable', Rule::in(array_keys(ConsultaAdministracionInstitucional::ACCESOS))],
        ];
    }

    public function messages(): array
    {
        return [
            'rol.in' => 'Selecciona un rol válido.',
            'acceso.in' => 'Selecciona un estado de acceso válido.',
            'accion.in' => 'Selecciona una operación válida.',
            'q.max' => 'La búsqueda admite hasta 255 caracteres.',
            'desde.date_format' => 'Selecciona una fecha inicial válida.',
            'hasta.date_format' => 'Selecciona una fecha final válida.',
            'hasta.after_or_equal' => 'La fecha final debe ser igual o posterior a la inicial.',
        ];
    }

    protected function getRedirectUrl(): string
    {
        return route($this->routeIs('gestion.historial') ? 'gestion.historial' : 'gestion.usuarios.index', $this->route('institucion'));
    }
}
