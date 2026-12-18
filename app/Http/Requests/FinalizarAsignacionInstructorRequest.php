<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class FinalizarAsignacionInstructorRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'motivo_finalizacion' => ['required', 'string', 'max:500'],
            'instructor_id' => [$this->routeIs('gestion.grupos.instructores.sustituir') ? 'required' : 'prohibited', 'integer', 'min:1'],
        ];
    }

    public function attributes(): array
    {
        return ['motivo_finalizacion' => 'motivo de finalización', 'instructor_id' => 'instructor sustituto'];
    }
}
