<?php

namespace App\Http\Controllers;

use App\Http\Requests\FiltrosReportesRequest;
use App\Models\Institucion;
use App\Services\ReportesInstitucionales;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

final class ReportesInstitucionalesController extends Controller
{
    public function __invoke(FiltrosReportesRequest $request, ReportesInstitucionales $reportes, ?Institucion $institucion = null): View
    {
        $filtros = $request->validated();
        $esPanelGlobal = $institucion === null;
        $alcance = $institucion?->id ?? $request->integer('institucion_filtro') ?: null;
        $consultas = [
            'inscripciones' => ['Inscripciones por curso, grupo y estado', 'total', ['curso' => 'Curso', 'grupo' => 'Grupo', 'estado' => 'Estado', 'total' => 'Inscripciones']],
            'ocupacion' => ['Ocupación actual', 'ocupados', ['curso' => 'Curso', 'grupo' => 'Grupo', 'estado' => 'Estado del grupo', 'cupo_maximo' => 'Capacidad', 'ocupados' => 'Ocupados', 'disponibles' => 'Disponibles']],
            'pagos' => ['Pagos por estado', 'total', ['estado' => 'Estado', 'moneda' => 'Moneda', 'total' => 'Registros', 'importe' => 'Importe registrado']],
            'avance' => ['Participantes y avance registrado', 'entregas', ['curso' => 'Curso', 'participantes' => 'Personas', 'entregas' => 'Entregas', 'evaluaciones' => 'Evaluaciones', 'constancias' => 'Constancias emitidas']],
            'oferta' => ['Oferta por institución, modalidad y estado', 'ediciones', ['institucion' => 'Institución', 'modalidad' => 'Modalidad', 'estado' => 'Estado de edición', 'cursos' => 'Cursos', 'ediciones' => 'Ediciones', 'grupos' => 'Grupos']],
        ];
        $tablas = [];
        foreach ($consultas as $clave => [$titulo, $medida, $columnas]) {
            $consulta = $reportes->$clave($alcance, $filtros);
            $tablas[$clave] = [
                'titulo' => $titulo, 'columnas' => $columnas, 'medida' => $columnas[$medida],
                'total' => (int) DB::query()->fromSub((clone $consulta)->reorder(), 'conteo')->sum($medida),
                'resultados' => $consulta->paginate(12, pageName: $clave)->withQueryString(),
            ];
        }
        $instituciones = $esPanelGlobal ? Institucion::orderBy('nombre')->get(['id', 'nombre']) : collect();
        $cursos = $reportes->cursos($alcance);

        return view('reportes.tablero', compact('institucion', 'esPanelGlobal', 'filtros', 'tablas', 'instituciones', 'cursos'));
    }
}
