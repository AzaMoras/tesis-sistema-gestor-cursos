<?php

namespace App\Services;

use App\Models\ActividadVersion;
use App\Models\Curso;
use App\Models\Edicion;
use App\Models\Grupo;
use App\Models\ModuloCurso;
use App\Models\Participante;
use App\Models\Requisito;
use App\Models\RequisitoInterno;
use App\Services\Soporte\CriteriosAcreditacion;
use App\Services\Soporte\ReglasOperacion;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use LogicException;

final class AcreditacionesInternas
{
    public function __construct(
        private readonly CriteriosAcreditacion $criterios,
        private readonly ReglasOperacion $reglas,
    ) {}

    public function gruposConfigurables(Curso $destino): Collection
    {
        return Grupo::query()->whereIn('estado', ['abierta', 'inactiva'])
            ->whereHas('edicion', fn (Builder $edicion) => $edicion->whereIn('estado', ['abierta', 'inactiva'])
                ->whereHas('curso', fn (Builder $curso) => $curso->deInstitucion($destino->institucion_id)
                    ->whereIn('estado', ['publicado', 'inactiva'])->whereKeyNot($destino->id)))
            ->with('edicion.curso.modulos')->orderBy('codigo')->orderBy('id')->get();
    }

    /** Añade un origen completo, sin alterar las alternativas existentes. */
    public function agregarOrigen(Requisito $requisito, Curso $destino, int $grupoId, ?int $moduloId): array
    {
        $this->exigirConfiguracionExclusiva($requisito, $destino);
        if ($requisito->internos()->where('grupo_origen_id', $grupoId)->sharedLock()->first()) {
            $this->rechazar('grupo_origen_id', 'El requisito ya acepta ese grupo. Puedes autorizar revisiones compatibles en su alternativa.');
        }

        $origen = $this->origen($grupoId, $destino->institucion_id, true);
        if (! $origen || $origen->trashed() || $origen->edicion->trashed() || $origen->edicion->curso->trashed()
            || ! in_array($origen->estado, ['abierta', 'inactiva'], true)
            || ! in_array($origen->edicion->estado, ['abierta', 'inactiva'], true)
            || ! in_array($origen->edicion->curso->estado, ['publicado', 'inactiva'], true)) {
            $this->rechazar('grupo_origen_id', 'Selecciona un grupo de origen válido de esta institución.');
        }
        if (! $this->minimoValido($origen->edicion)) {
            $this->rechazar('grupo_origen_id', 'La edición de origen requiere una calificación mínima válida.');
        }
        $this->exigirSinCiclo($destino, $origen->edicion->curso_id);

        $modulos = $origen->edicion->curso->modulos()
            ->when($moduloId === null, fn ($consulta) => $consulta->where('obligatorio', true),
                fn ($consulta) => $consulta->whereKey($moduloId))
            ->sharedLock()->pluck('id');
        if ($modulos->isEmpty()) {
            $this->rechazar('modulo_origen_id', 'Selecciona un módulo del curso de origen o un curso con módulos obligatorios.');
        }

        $actividades = $origen->actividades()->deCurso($origen->edicion->curso_id)
            ->whereIn('modulo_id', $modulos)->where('estado', 'publicada')->sharedLock()->get();
        $versiones = ActividadVersion::whereIn('actividad_id', $actividades->modelKeys())
            ->where('publicada_at', '<=', now())->orderByDesc('id')->sharedLock()->get()->unique('actividad_id')->keyBy('actividad_id');

        $versionesAceptadas = [];
        foreach ($modulos as $id) {
            $delModulo = $actividades->where('modulo_id', $id);
            $exigidas = $delModulo->filter(fn ($actividad) => $actividad->tipo === 'final'
                || ($versiones->get($actividad->id)?->obligatoria ?? $actividad->esObligatoria()));
            if ($delModulo->where('tipo', 'final')->count() !== 1
                || $exigidas->contains(fn ($actividad) => ! $versiones->has($actividad->id))) {
                $this->rechazar('grupo_origen_id', 'Cada módulo exigido debe tener un final y actividades obligatorias con revisiones publicadas.');
            }
            foreach ($exigidas as $actividad) {
                $versionesAceptadas[] = $versiones->get($actividad->id)->id;
            }
        }

        $interno = $requisito->internos()->forceCreate(['grupo_origen_id' => $grupoId, 'modulo_origen_id' => $moduloId]);
        $interno->versiones()->attach($versionesAceptadas);

        return ['alternativa_id' => $interno->id, 'grupo_origen_id' => $grupoId,
            'modulo_origen_id' => $moduloId, 'versiones' => $versionesAceptadas];
    }

    public function autorizarRevisiones(Requisito $requisito, Curso $destino, RequisitoInterno $alternativa, array $ids): array
    {
        $this->exigirConfiguracionExclusiva($requisito, $destino);
        if ((int) $alternativa->requisito_id !== (int) $requisito->id) {
            $this->rechazar('actividad_version_ids', 'La alternativa no pertenece a este requisito.');
        }

        $origen = $this->origen($alternativa->grupo_origen_id, $destino->institucion_id, true);
        $vigentes = $alternativa->versiones()->with('actividad')->sharedLock()->get();
        $seleccionadas = ActividadVersion::whereKey($ids)->with('actividad')->sharedLock()->get();
        if (! $origen || (int) $origen->edicion->curso_id === (int) $destino->id
            || $seleccionadas->count() !== count($ids)
            || $seleccionadas->whereNotIn('actividad_id', $vigentes->pluck('actividad_id'))->isNotEmpty()
            || $this->planAcreditable($vigentes->merge($seleccionadas), $origen, $alternativa->modulo_origen_id) === null) {
            $this->rechazar('actividad_version_ids', 'Autoriza únicamente revisiones publicadas de las actividades ya exigidas en esta alternativa.');
        }

        $nuevas = $seleccionadas->diff($vigentes)->modelKeys();
        $alternativa->versiones()->attach($nuevas);

        return $nuevas;
    }

    public function comprobar(Requisito $requisito, Curso $destino, Participante $participante, bool $bloquear = false): ?array
    {
        if ($requisito->requiere_documento || $requisito->estado !== 'activo'
            || (int) $requisito->institucion_id !== $destino->institucion_id) {
            return null;
        }
        foreach ($requisito->internos as $interno) {
            $resultado = $this->comprobarAlternativa($interno, $destino, $participante, $bloquear);
            if ($resultado !== null) {
                return ['requisito_id' => $requisito->id] + $resultado;
            }
        }

        return null;
    }

    private function comprobarAlternativa(RequisitoInterno $interno, Curso $destino, Participante $participante, bool $bloquear): ?array
    {
        $origen = $this->origen($interno->grupo_origen_id, $destino->institucion_id, $bloquear);
        if (! $origen || (int) $origen->edicion->curso_id === (int) $destino->id || ! $this->minimoValido($origen->edicion)) {
            return null;
        }
        $inscripcion = $origen->inscripciones()->where('participante_id', $participante->id)
            ->where('estado', $this->reglas->estado('inscripcion.confirmada'))->where('fecha_inscripcion', '<=', now())
            ->whereNull('fecha_cancelacion')->when($bloquear, fn ($consulta) => $consulta->sharedLock())->first();
        if (! $inscripcion) {
            return null;
        }
        $inscripcion->setRelation('grupo', $origen);

        $versiones = $interno->versiones()->with(['actividad' => fn ($consulta) => $consulta->when($bloquear, fn ($q) => $q->sharedLock())])
            ->when($bloquear, fn ($consulta) => $consulta->sharedLock())->get();
        $plan = $this->planAcreditable($versiones, $origen, $interno->modulo_origen_id);
        if ($plan === null) {
            return null;
        }
        $porId = $versiones->keyBy('id');
        // Cada conjunto de resultados se limita a una sola inscripción del titular.
        $resultados = $inscripcion->entregas()->where('estado', 'enviada')->whereIn('actividad_version_id', $versiones->modelKeys())
            ->with(['evaluacion' => fn ($consulta) => $consulta->when($bloquear, fn ($q) => $q->sharedLock())])
            ->when($bloquear, fn ($consulta) => $consulta->sharedLock())->orderBy('id')->get()
            ->filter(function ($entrega) use ($porId): bool {
                $version = $porId[$entrega->actividad_version_id];

                return $entrega->evaluacion && (int) $entrega->actividad_id === (int) $version->actividad_id
                    && $entrega->fecha_entrega->gte($version->publicada_at)
                    && $entrega->evaluacion->calificacion <= $version->puntaje_maximo
                    && ($entrega->evaluacion->tipo_calificacion !== 'manual' || $entrega->evaluacion->calificado_por !== null);
            })
            ->groupBy('actividad_id');
        $versionesUtilizadas = [];
        foreach ($plan as $actividad) {
            $entrega = $this->criterios->mejorEntrega($resultados->get($actividad->id, collect()), $inscripcion);
            if (! $entrega || $entrega->evaluacion->calificacion < $origen->edicion->calificacion_minima) {
                return null;
            }
            $versionesUtilizadas[] = (int) $entrega->actividad_version_id;
        }
        if ($interno->modulo_origen_id === null && $origen->edicion->modalidad === 'acompanada' && $origen->edicion->asistencia_minima > 0) {
            $asistencia = $this->criterios->porcentajeAsistencia($inscripcion, $destino->institucion_id, $bloquear);
            if ($asistencia === null || $asistencia < $origen->edicion->asistencia_minima) {
                return null;
            }
        }

        return ['alternativa_id' => $interno->id, 'inscripcion_origen_id' => $inscripcion->id,
            'actividad_version_ids' => $versionesUtilizadas];
    }

    private function origen(int $grupoId, int $institucion, bool $bloquear): ?Grupo
    {
        $edicionId = Grupo::withTrashed()->whereKey($grupoId)->value('edicion_id');
        $edicion = Edicion::withTrashed()->whereHas('curso', fn (Builder $consulta) => $consulta->withTrashed()->deInstitucion($institucion))
            ->when($bloquear, fn ($consulta) => $consulta->sharedLock())->find($edicionId);
        if (! $edicion) {
            return null;
        }
        $grupo = Grupo::withTrashed()->where('edicion_id', $edicion->id)
            ->when($bloquear, fn ($consulta) => $consulta->sharedLock())->find($grupoId);
        $curso = Curso::withTrashed()->deInstitucion($institucion)->when($bloquear, fn ($consulta) => $consulta->sharedLock())->find($edicion->curso_id);
        $categoria = $curso?->categoria()->withTrashed()->where('institucion_id', $institucion)
            ->when($bloquear, fn ($consulta) => $consulta->sharedLock())->first();
        if (! $grupo || ! $categoria) {
            return null;
        }
        $curso->setRelation('categoria', $categoria);
        $edicion->setRelation('curso', $curso);

        return $grupo->setRelation('edicion', $edicion);
    }

    private function planAcreditable(Collection $versiones, Grupo $origen, ?int $modulo): ?Collection
    {
        if ($versiones->isEmpty()) {
            return null;
        }
        $modulos = ModuloCurso::withTrashed()->where('curso_id', $origen->edicion->curso_id)
            ->whereIn('id', $versiones->pluck('actividad.modulo_id'))->pluck('id');
        $actividades = collect();
        foreach ($versiones as $version) {
            $actividad = $version->actividad;
            if (! $actividad || ! $version->publicada_at || $version->publicada_at->gt(now())
                || (int) $actividad->grupo_id !== (int) $origen->id || ! $modulos->contains($actividad->modulo_id)
                || ($actividad->tipo !== 'final' && ! $version->obligatoria)
                || ($modulo !== null && (int) $actividad->modulo_id !== $modulo)) {
                return null;
            }
            $actividades->put($actividad->id, $actividad);
        }

        if ($actividades->groupBy('modulo_id')->contains(fn ($grupo) => $grupo->where('tipo', 'final')->count() !== 1)) {
            return null;
        }

        return $actividades;
    }

    private function exigirConfiguracionExclusiva(Requisito $requisito, Curso $destino): void
    {
        if (DB::transactionLevel() === 0) {
            throw new LogicException('La configuración interna requiere una transacción de gestión de oferta.');
        }
        $cursos = DB::table('curso_requisito')->where('requisito_id', $requisito->id)
            ->sharedLock()->pluck('curso_id')->map(fn ($id) => (int) $id)->all();
        if ($requisito->requiere_documento || $requisito->estado !== 'activo'
            || (int) $requisito->institucion_id !== $destino->institucion_id || $cursos !== [(int) $destino->id]) {
            $this->rechazar('requisito', 'Solo se pueden ampliar requisitos internos activos y exclusivos de este curso.');
        }
    }

    private function exigirSinCiclo(Curso $destino, int $cursoOrigen): void
    {
        $relaciones = DB::table('curso_requisito as vinculo')->join('requisitos as requisito', 'requisito.id', '=', 'vinculo.requisito_id')
            ->join('requisitos_internos as interno', 'interno.requisito_id', '=', 'vinculo.requisito_id')
            ->join('grupos as grupo', 'grupo.id', '=', 'interno.grupo_origen_id')
            ->join('ediciones as edicion', 'edicion.id', '=', 'grupo.edicion_id')
            ->where('requisito.institucion_id', $destino->institucion_id)->sharedLock()
            ->get(['vinculo.curso_id', 'edicion.curso_id as origen_id'])->groupBy('curso_id');

        $pendientes = [$cursoOrigen];
        $visitados = [];
        while ($pendientes !== []) {
            $curso = (int) array_pop($pendientes);
            if ($curso === (int) $destino->id) {
                $this->rechazar('grupo_origen_id', 'El prerrequisito no puede depender del mismo curso ni generar un ciclo.');
            }
            if (isset($visitados[$curso])) {
                continue;
            }
            $visitados[$curso] = true;
            array_push($pendientes, ...$relaciones->get($curso, collect())->pluck('origen_id')->all());
        }
    }

    private function minimoValido(Edicion $edicion): bool
    {
        return $edicion->calificacion_minima !== null && $edicion->calificacion_minima >= 0 && $edicion->calificacion_minima <= 100;
    }

    private function rechazar(string $campo, string $mensaje): never
    {
        throw ValidationException::withMessages([$campo => $mensaje]);
    }
}
