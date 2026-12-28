<?php

namespace App\Http\Controllers;

use App\Http\Requests\FiltrosReportesRequest;
use App\Models\Institucion;
use App\Services\ReportesInstitucionales;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\StreamedResponse;

final class ExportacionReportesController extends Controller
{
    public function inscripciones(FiltrosReportesRequest $request, ReportesInstitucionales $reportes, ?Institucion $institucion = null): StreamedResponse
    {
        $alcance = $institucion?->id ?? ($request->integer('institucion_filtro') ?: null);
        $consulta = $reportes->inscripciones($alcance, $request->validated());

        return response()->streamDownload(function () use ($consulta): void {
            $salida = fopen('php://output', 'w');
            try {
                fputcsv($salida, ['Curso', 'Grupo', 'Estado', 'Inscripciones'], escape: '');
                foreach ($consulta->cursor() as $fila) {
                    fputcsv($salida, [
                        $this->campoCsv($fila->curso), $this->campoCsv($fila->grupo), $this->campoCsv($fila->estado), (int) $fila->total,
                    ], escape: '');
                }
            } finally {
                fclose($salida);
            }
        }, 'inscripciones.csv', ['Content-Type' => 'text/csv; charset=UTF-8', 'Cache-Control' => 'private, no-store']);
    }

    public function ocupacion(FiltrosReportesRequest $request, ReportesInstitucionales $reportes, ?Institucion $institucion = null): JsonResponse
    {
        $request->validate(['pagina' => ['nullable', 'integer', 'min:1', 'max:100000']]);
        $alcance = $institucion?->id ?? ($request->integer('institucion_filtro') ?: null);
        $consulta = $reportes->ocupacion($alcance, $request->validated());
        $sumas = DB::query()->fromSub((clone $consulta)->reorder(), 'ocupacion')
            ->selectRaw('COALESCE(SUM(ocupados), 0) AS ocupados, COALESCE(SUM(disponibles), 0) AS disponibles')->first();
        $pagina = $consulta->paginate(25, pageName: 'pagina');
        $filas = $pagina->getCollection()->map(fn ($fila) => [
            'grupo_id' => (int) $fila->grupo_id,
            'curso' => $fila->curso,
            'grupo' => $fila->grupo,
            'estado' => $fila->estado,
            'cupo_maximo' => $fila->cupo_maximo === null ? null : (int) $fila->cupo_maximo,
            'ocupados' => (int) $fila->ocupados,
            'disponibles' => $fila->disponibles === null ? null : (int) $fila->disponibles,
        ]);

        return response()->json([
            'datos' => $filas, 'pagina' => $pagina->currentPage(), 'total' => $pagina->total(), 'ultima_pagina' => $pagina->lastPage(),
            'ocupados' => (int) $sumas->ocupados, 'disponibles_con_capacidad' => (int) $sumas->disponibles,
        ])->header('Cache-Control', 'private, no-store');
    }

    private function campoCsv(string $valor): string
    {
        return preg_match('/^(?:[\t\r\n]|[\p{Z}\p{C}]*[=+@＝＋－＠-])/u', $valor) ? "'".$valor : $valor;
    }
}
