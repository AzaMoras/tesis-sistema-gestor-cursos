<?php

namespace App\Http\Requests;

use App\Services\ReportesInstitucionales;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class FiltrosReportesRequest extends FormRequest
{
    public function authorize(ReportesInstitucionales $reportes): bool
    {
        $reportes->autorizar($this->user(), $this->route('institucion'));

        return true;
    }

    public function rules(): array
    {
        return [
            'institucion_filtro' => [$this->route('institucion') ? 'prohibited' : 'nullable', 'integer', 'min:1'],
            'curso' => ['nullable', 'integer', 'min:1'],
            'modalidad' => ['nullable', Rule::in(['autogestionado', 'acompanada'])],
            'estado' => ['nullable', Rule::in(['confirmada', 'pendiente_pago', 'cancelada'])],
            'desde' => ['nullable', 'date_format:Y-m-d'],
            'hasta' => ['nullable', 'date_format:Y-m-d', Rule::when($this->filled('desde'), 'after_or_equal:desde')],
        ];
    }
}
