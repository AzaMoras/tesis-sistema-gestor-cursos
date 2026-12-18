<?php

namespace App\Http\Controllers;

use App\Services\AulaVirtualService;
use App\Services\VigenciaAccesoService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

final class VigenciaAcademicaController extends Controller
{
    public function activar(Request $request, int $institucion, int $grupo, int $inscripcion, VigenciaAccesoService $vigencia): RedirectResponse
    {
        $vigencia->activar($request->user(), $institucion, $inscripcion, $grupo);

        return redirect()->route('gestion.grupos.show', [$institucion, $grupo])
            ->with('status', 'Acceso académico activado.');
    }

    public function prorrogar(Request $request, int $inscripcion, AulaVirtualService $aula, VigenciaAccesoService $vigencia): RedirectResponse
    {
        $acceso = $aula->consultar($request->user(), $inscripcion);
        $institucion = $acceso['inscripcion']->grupo?->edicion?->curso?->institucion_id;
        abort_unless($institucion, 404);
        $vigencia->aplicarProrrogaGratuita($request->user(), $institucion, $inscripcion);

        return redirect()->route('aula.show', $inscripcion)->with('status', 'Prórroga gratuita aplicada.');
    }
}
