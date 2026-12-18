<?php

namespace App\Services;

use App\Models\Grupo;
use App\Models\GrupoInstructor;
use App\Models\Instructor;
use App\Models\Sesion;
use App\Models\User;
use App\Services\Soporte\AuditoriaService;
use App\Services\Soporte\AutorizacionInstitucional;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class AsignacionInstructorService
{
    public function __construct(
        private AutorizacionInstitucional $acceso,
        private AuditoriaService $auditoria,
    ) {}

    public function asignar(User $actor, int $institucion, int $grupoId, int $instructorId): void
    {
        DB::transaction(function () use ($actor, $institucion, $grupoId, $instructorId): void {
            $grupo = $this->grupo($actor, $institucion, $grupoId);
            $instructor = Instructor::query()->lockForUpdate()->find($instructorId);
            $this->crearPeriodo($actor, $institucion, $grupo, $instructor, now()->utc());
        }, 3);
    }

    public function finalizar(User $actor, int $institucion, int $grupoId, int $periodoId, string $motivo, ?int $sustitutoId = null): void
    {
        DB::transaction(function () use ($actor, $institucion, $grupoId, $periodoId, $motivo, $sustitutoId): void {
            $grupo = $this->grupo($actor, $institucion, $grupoId);
            $referencia = $grupo->periodosInstructor()->findOrFail($periodoId);
            $ids = array_unique(array_filter([$referencia->instructor_id, $sustitutoId]));
            sort($ids, SORT_NUMERIC);
            $instructores = [];
            foreach ($ids as $id) {
                $instructores[$id] = Instructor::withTrashed()->lockForUpdate()->find($id);
            }

            $periodo = $grupo->periodosInstructor()->lockForUpdate()->findOrFail($periodoId);
            $ahora = now()->utc();
            if ($periodo->finalizada_at !== null || $periodo->fecha_asignacion->gt($ahora)) {
                $this->rechazar('Solo se puede finalizar un período vigente.', 'motivo_finalizacion');
            }
            if ((int) $instructores[$periodo->instructor_id]->user_id === (int) $actor->getKey()) {
                $this->rechazar('No puedes modificar tu propia asignación.', 'motivo_finalizacion');
            }
            if ($sustitutoId !== null && $sustitutoId === (int) $periodo->instructor_id) {
                $this->rechazar('Selecciona a otro instructor para la sustitución.');
            }
            if ($grupo->sesiones()->where('estado', 'programada')->where('fin_at', '>', $ahora)
                ->where(fn ($consulta) => $consulta->where('instructor_id', $periodo->instructor_id)->orWhereNull('instructor_id'))
                ->lockForUpdate()->first(['id'])) {
                $this->rechazar('Hay sesiones programadas a cargo del instructor o sin responsable identificado. La asignación se conserva.', 'motivo_finalizacion');
            }

            $periodo->forceFill([
                'finalizada_at' => $ahora,
                'finalizada_por' => $actor->getKey(),
                'motivo_finalizacion' => $motivo,
            ])->save();
            $detalles = ['grupo_id' => $grupoId, 'instructor_id' => $periodo->instructor_id, 'motivo' => $motivo];
            if ($sustitutoId !== null) {
                $nuevo = $this->crearPeriodo($actor, $institucion, $grupo, $instructores[$sustitutoId], $ahora);
                $detalles['periodo_sustituto_id'] = $nuevo->id;
            }
            $this->auditoria->registrar($actor, $institucion, $sustitutoId === null ? 'instructores.finalizar' : 'instructores.sustituir', $periodo, $detalles);
        }, 3);
    }

    private function grupo(User $actor, int $institucion, int $grupoId): Grupo
    {
        $usuario = $this->acceso->usuarioBloqueado($actor, $institucion);
        $roles = $this->acceso->rolesBloqueados($usuario, $institucion);
        if ($roles->intersect(['administrador', 'coordinador'])->isEmpty()
            || ! $this->acceso->permisosBloqueados($roles)->contains('cursos.gestionar')) {
            throw new \Illuminate\Auth\Access\AuthorizationException('No puedes gestionar asignaciones de este grupo.');
        }
        // Orden común: edición, grupo, instructores por ID, períodos y sesiones.
        $grupo = $this->acceso->grupo($institucion, $grupoId, bloquear: true);
        if ($grupo->edicion->modalidad !== 'acompanada') {
            $this->rechazar('Solo se pueden gestionar asignaciones de grupos acompañados.');
        }

        return $grupo;
    }

    private function crearPeriodo(User $actor, int $institucion, Grupo $grupo, ?Instructor $instructor, CarbonInterface $inicio): GrupoInstructor
    {
        if ($instructor && (int) $instructor->user_id === (int) $actor->getKey()) {
            $this->rechazar('No puedes asignarte a un grupo.');
        }
        $cuenta = $instructor?->usuario()->where('estado_cuenta', 'activa')->lockForUpdate()->first();
        if (! $instructor || $instructor->trashed() || $instructor->estado_validacion !== Instructor::ESTADO_VALIDADO
            || ! $cuenta || ! $this->acceso->rolesBloqueados($cuenta, $institucion)->contains('instructor')) {
            $this->rechazar('El instructor seleccionado no está disponible para esta institución.');
        }

        $gruposAsignados = $instructor->grupos()->newPivotQuery()->lockForUpdate()->pluck('grupo_id');
        if ($gruposAsignados->contains($grupo->id)) {
            $this->rechazar('El instructor ya está asignado a este grupo.');
        }
        if ($grupo->periodosInstructor()->where('instructor_id', $instructor->id)
            ->where('finalizada_at', '>', $inicio)->lockForUpdate()->first(['id'])) {
            $this->rechazar('La nueva asignación se superpone con un período anterior.');
        }

        $this->validarHorarios($grupo, $instructor->id, $gruposAsignados->all(), $inicio);

        $asignacion = $grupo->instructores()->newPivot([
            'grupo_id' => $grupo->id,
            'instructor_id' => $instructor->id,
            'funcion' => 'principal',
            'fecha_asignacion' => $inicio,
        ]);
        $asignacion->save();
        $this->auditoria->registrar($actor, $institucion, 'instructores.asignar', $asignacion, [
            'grupo_id' => $grupo->id,
            'instructor_id' => $instructor->id,
        ]);

        return $asignacion;
    }

    private function validarHorarios(Grupo $grupo, int $instructorId, array $otrosGrupos, CarbonInterface $inicio): void
    {
        $sesiones = Sesion::query()
            ->where(fn ($consulta) => $consulta->where('grupo_id', $grupo->id)
                ->orWhere('instructor_id', $instructorId)
                ->orWhere(fn ($desconocidas) => $desconocidas->whereNull('instructor_id')->whereIn('grupo_id', $otrosGrupos)))
            ->where('estado', 'programada')
            ->where('fin_at', '>', $inicio)
            ->orderBy('inicio_at')->orderBy('id')
            ->lockForUpdate()->get(['id', 'grupo_id', 'instructor_id', 'inicio_at', 'fin_at']);

        $finGrupo = null;
        $finInstructorEnGrupo = null;
        $finOtrosGrupos = null;
        foreach ($sesiones as $sesion) {
            if ((int) $sesion->grupo_id === (int) $grupo->id) {
                $ocupaInstructor = $sesion->instructor_id === null || (int) $sesion->instructor_id === $instructorId;
                if ($finGrupo?->gt($sesion->inicio_at) || ($ocupaInstructor && $finOtrosGrupos?->gt($sesion->inicio_at))) {
                    $this->rechazar('La asignación presenta un cruce con sesiones programadas.');
                }
                $finGrupo = $sesion->fin_at;
                if ($ocupaInstructor) {
                    $finInstructorEnGrupo = $finGrupo;
                }
            } else {
                if ($finInstructorEnGrupo?->gt($sesion->inicio_at)) {
                    $this->rechazar('La asignación presenta un cruce con sesiones programadas.');
                }
                if ($finOtrosGrupos === null || $sesion->fin_at->gt($finOtrosGrupos)) {
                    $finOtrosGrupos = $sesion->fin_at;
                }
            }
        }
    }

    private function rechazar(string $mensaje, string $campo = 'instructor_id'): never
    {
        throw ValidationException::withMessages([$campo => $mensaje]);
    }
}
