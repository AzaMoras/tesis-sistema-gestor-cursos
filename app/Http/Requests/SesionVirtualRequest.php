<?php

namespace App\Http\Requests;

use App\Models\Sesion;
use App\Services\Soporte\UrlMaterial;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\ValidationException;

class SesionVirtualRequest extends FormRequest
{
    public function rules(): array
    {
        $motivo = ['required', 'string', 'max:500'];

        return match ($this->route('accion')) {
            'programar', 'editar' => [
                'titulo' => ['required', 'string', 'max:180'],
                'inicio_at' => ['required', 'date_format:Y-m-d\TH:i'],
                'fin_at' => ['required', 'date_format:Y-m-d\TH:i'],
                'instructor_id' => [$this->route('accion') === 'programar' ? 'nullable' : 'prohibited', 'integer', 'min:1'],
                'quitar_enlace' => ['sometimes', 'boolean'],
                'enlace_virtual' => ['nullable', 'string', 'max:500', function ($campo, $valor, $fallar): void {
                    if (! UrlMaterial::segura($valor)) {
                        $fallar('Usa un enlace externo HTTPS válido para la reunión.');
                    }
                }],
            ],
            'transferir' => ['instructor_id' => ['required', 'integer', 'min:1'], 'motivo' => $motivo],
            'cancelar' => ['motivo' => $motivo],
            'realizar' => [],
        };
    }

    public function messages(): array
    {
        return [
            'inicio_at.required' => 'Indica la fecha y hora de inicio.',
            'fin_at.required' => 'Indica la fecha y hora de finalización.',
            'inicio_at.date_format' => 'Indica un inicio válido con hora y año de cuatro dígitos.',
            'fin_at.date_format' => 'Indica una finalización válida con hora y año de cuatro dígitos.',
        ];
    }

    public function datos(): array
    {
        $datos = $this->validated();
        foreach (['inicio_at', 'fin_at'] as $campo) {
            if (isset($datos[$campo])) {
                $fecha = CarbonImmutable::createFromFormat('!Y-m-d\TH:i', $datos[$campo], Sesion::ZONA_HORARIA);
                if ($fecha->format('Y-m-d\TH:i') !== $datos[$campo]) {
                    throw ValidationException::withMessages([$campo => 'El horario local no es válido.']);
                }
                $datos[$campo] = $fecha->utc();
            }
        }

        return $datos;
    }
}
