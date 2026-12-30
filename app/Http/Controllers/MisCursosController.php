<?php

namespace App\Http\Controllers;

use App\Models\Inscripcion;
use App\Services\AulaVirtualService;
use App\Services\CatalogoCursosService;
use App\Services\InscripcionService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;
use Illuminate\View\View;

class MisCursosController extends Controller
{
    public function __invoke(Request $request, CatalogoCursosService $catalogo, AulaVirtualService $aula, InscripcionService $inscripciones): View
    {
        $participante = $request->user()->participante()->first();
        abort_unless($participante, 403, 'Tu cuenta no tiene un perfil de participante activo.');
        $request->validate(['page' => ['nullable', 'integer', 'min:1', 'max:100000']]);
        $vigencia = ['acceso_inicia_at', 'prorroga_gratuita_dias', 'prorroga_gratuita_aplicada_at'];
        $columnas = ['id', 'participante_id', 'grupo_id', 'estado', 'fecha_inscripcion', 'fecha_cancelacion', 'precio_acordado'];
        if (Schema::hasColumns('inscripciones', $vigencia)) {
            $columnas = [...$columnas, ...$vigencia];
        }
        $registros = Inscripcion::query()->select($columnas)
            ->where('participante_id', $participante->id)
            ->with([
                'grupo' => fn ($q) => $q->withTrashed()->select(['id', 'edicion_id', 'codigo']),
                'grupo.edicion' => fn ($q) => $q->withTrashed()->select(['id', 'curso_id', 'clave', 'modalidad']),
                'grupo.edicion.curso' => fn ($q) => $q->withTrashed()->select(['id', 'categoria_id', 'titulo']),
                'grupo.edicion.curso.institucion' => fn ($q) => $q->withTrashed()->select(['instituciones.id', 'instituciones.nombre']),
            ])->orderByDesc('id')->paginate(12);
        $publicos = $catalogo->cursos()->whereIn('id', $registros->getCollection()
            ->map(fn ($registro) => $registro->grupo?->edicion?->curso_id)->filter())->pluck('id');

        $accesosAula = $registros->getCollection()->mapWithKeys(fn ($registro) => [$registro->id => $aula->disponibilidad($request->user(), $registro->id)]);
        $cancelables = $registros->getCollection()->filter(function (Inscripcion $registro) use ($request, $inscripciones): bool {
            $institucion = $registro->grupo?->edicion?->curso?->institucion;

            return $institucion && $inscripciones->puedeCancelar($request->user(), $institucion->id, $registro);
        })->modelKeys();

        return view('participante.mis-cursos', ['inscripciones' => $registros, 'cursosPublicos' => $publicos,
            'accesosAula' => $accesosAula, 'cancelables' => $cancelables]);
    }
}
