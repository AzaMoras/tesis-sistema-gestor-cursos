<?php

namespace App\Http\Controllers;

use App\Models\Sesion;
use App\Services\AgendaInstructorService;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;

class AgendaInstructorController extends Controller
{
    public function instituciones(Request $request, AgendaInstructorService $agenda): Response
    {
        $instituciones = $agenda->instituciones($request->user());
        abort_if($instituciones->isEmpty(), 403, 'Se requiere un perfil de instructor validado en una institución activa.');

        return $this->vista(['instituciones' => $instituciones]);
    }

    public function mostrar(Request $request, AgendaInstructorService $agenda): Response
    {
        $institucion = $request->attributes->get('institucion_autorizada');
        $filtros = $request->validate([
            'q' => ['nullable', 'string', 'max:180'],
            'estado' => ['nullable', Rule::in(array_keys(Sesion::ESTADOS))],
        ]);

        return $this->vista(compact('institucion', 'filtros') + $agenda->consultar($request->user(), $institucion->id, $filtros));
    }

    private function vista(array $datos): Response
    {
        return response()->view('instructor.agenda', $datos)->header('Cache-Control', 'private, no-store');
    }
}
