<?php

namespace App\Services;

use App\Models\Bitacora;
use App\Models\Grupo;
use App\Models\Institucion;
use App\Models\Instructor;
use App\Models\Sesion;
use App\Models\User;
use App\Notifications\AvisoAcademico;
use App\Services\Soporte\AuditoriaService;
use App\Services\Soporte\AutorizacionInstitucional;
use Carbon\CarbonInterface;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

final class SesionVirtualService
{
    public const GESTION = 'sesiones.gestionar';
    public const ASISTENCIA = 'asistencias.registrar';

    public function __construct(private AutorizacionInstitucional $acceso, private AuditoriaService $auditoria) {}

    public function institucionesAsistencia(User $actor): Collection
    {
        if ($actor->estado_cuenta !== 'activa') {
            return collect();
        }

        return Institucion::query()->where('estado', 'activa')
            ->whereIn('id', $actor->roles()->whereIn('roles.clave', ['administrador', 'coordinador'])->pluck('usuario_rol.institucion_id'))
            ->orderBy('nombre')->orderBy('id')->get(['id', 'nombre'])
            ->filter(fn (Institucion $institucion) => $actor->permisosEnInstitucion($institucion->id)->where('clave', self::ASISTENCIA)->exists());
    }

    public function contexto(User $actor, int $institucion, int $grupoId, bool $bloquear = false): array
    {
        $usuario = $bloquear ? $this->acceso->usuarioBloqueado($actor, $institucion) : $this->acceso->usuario($actor, $institucion);
        $roles = $bloquear ? $this->acceso->rolesBloqueados($usuario, $institucion) : $usuario->rolesEnInstitucion($institucion)->pluck('roles.clave');
        $permisos = $bloquear ? $this->acceso->permisosBloqueados($roles) : $usuario->permisosEnInstitucion($institucion)->pluck('clave');
        $personal = $roles->intersect(['administrador', 'coordinador'])->isNotEmpty();
        $gestionaGrupo = $personal && $permisos->contains('cursos.gestionar');
        $grupo = $this->acceso->grupo($institucion, $grupoId, $bloquear);
        abort_unless($grupo->edicion->modalidad === 'acompanada', 404);

        $responsable = $roles->contains('instructor')
            ? $grupo->instructores()->wherePivot('fecha_asignacion', '<=', now()->utc())
                ->where('instructores.user_id', $usuario->id)->where('estado_validacion', Instructor::ESTADO_VALIDADO)
                ->when($bloquear, fn ($consulta) => $consulta->sharedLock())->first()
            : null;
        if (! $gestionaGrupo && ! $responsable && ! ($personal && $permisos->contains(self::ASISTENCIA))) {
            throw new AuthorizationException('No tienes acceso a las sesiones del grupo.');
        }

        $gestionaPropias = $responsable && $permisos->contains(self::GESTION);
        $asistencia = $permisos->contains(self::ASISTENCIA);

        return compact('grupo', 'gestionaGrupo', 'gestionaPropias', 'responsable', 'personal', 'asistencia');
    }

    public function sesionVisible(array $contexto, int $id): Sesion
    {
        $sesion = $contexto['grupo']->sesiones()->findOrFail($id);
        if (! $contexto['gestionaGrupo'] && ! ($contexto['personal'] && $contexto['asistencia'])
            && (int) $sesion->instructor_id !== $contexto['responsable']?->id) {
            throw new AuthorizationException('La sesión no está a tu cargo.');
        }

        return $sesion;
    }

    public function puedeGestionar(array $contexto, ?Sesion $sesion = null): bool
    {
        return $contexto['gestionaGrupo'] || ($contexto['gestionaPropias']
            && ($sesion === null || (int) $sesion->instructor_id === $contexto['responsable']->id));
    }

    public function puedeRegistrar(array $contexto, Sesion $sesion): bool
    {
        return $contexto['asistencia'] && ($contexto['personal']
            || (int) $sesion->instructor_id === $contexto['responsable']?->id);
    }

    public function candidatos(Grupo $grupo)
    {
        $institucion = $grupo->edicion->curso->institucion_id;

        return $grupo->instructores()->wherePivot('fecha_asignacion', '<=', now()->utc())
            ->where('estado_validacion', Instructor::ESTADO_VALIDADO)
            ->whereHas('usuario', fn ($usuario) => $usuario->where('estado_cuenta', 'activa')
                ->whereHas('roles', fn ($rol) => $rol->where('roles.clave', 'instructor')->where('usuario_rol.institucion_id', $institucion)));
    }

    public function motivoCancelacion(int $institucion, Sesion $sesion): ?string
    {
        if ($sesion->estado !== 'cancelada') {
            return null;
        }

        return Bitacora::query()->where('institucion_id', $institucion)->where('entidad', 'sesiones')
            ->where('registro_id', $sesion->id)->where('accion', 'sesiones.cancelar')
            ->latest('id')->first()?->detalles_json['motivo'] ?? null;
    }

    public function cambiar(User $actor, int $institucion, int $grupoId, ?int $sesionId, string $accion, array $datos): Sesion
    {
        return DB::transaction(function () use ($actor, $institucion, $grupoId, $sesionId, $accion, $datos): Sesion {
            $contexto = $this->contexto($actor, $institucion, $grupoId, true);
            $grupo = $contexto['grupo'];
            $referencia = $sesionId === null ? null : $this->sesionVisible($contexto, $sesionId);
            if (! $this->puedeGestionar($contexto, $referencia) || ($accion === 'transferir' && ! $contexto['gestionaGrupo'])) {
                throw new AuthorizationException('No puedes realizar esta operación en la sesión.');
            }

            $anterior = $referencia?->instructor_id;
            $receptor = match ($accion) {
                'programar' => $contexto['gestionaGrupo'] ? (int) ($datos['instructor_id'] ?? 0) : $contexto['responsable']->id,
                'transferir' => (int) $datos['instructor_id'],
                default => $anterior,
            };
            // La fila del instructor serializa los cambios incluso entre grupos distintos.
            $ids = array_unique(array_filter([$anterior, $receptor]));
            sort($ids, SORT_NUMERIC);
            $instructores = [];
            foreach ($ids as $id) {
                $instructores[$id] = Instructor::query()->lockForUpdate()->find($id);
            }

            if (in_array($accion, ['programar', 'editar', 'transferir'], true)) {
                $this->exigirGrupoAbierto($grupo);
                $perfil = $instructores[$receptor] ?? null;
                $cuenta = $perfil?->usuario()->where('estado_cuenta', 'activa')->lockForUpdate()->first();
                if (! $cuenta || $perfil->estado_validacion !== Instructor::ESTADO_VALIDADO
                    || ! $this->acceso->rolesBloqueados($cuenta, $institucion)->contains('instructor')
                    || ! $grupo->periodosInstructor()->where('instructor_id', $receptor)->whereNull('finalizada_at')
                        ->where('fecha_asignacion', '<=', now()->utc())->lockForUpdate()->first(['id'])) {
                    $this->rechazar('El responsable debe estar validado y tener una asignación vigente.', 'instructor_id');
                }
            }

            $sesion = $referencia ? $grupo->sesiones()->lockForUpdate()->findOrFail($sesionId) : new Sesion;
            if ($accion === 'realizar' && $sesion->estado === 'realizada') {
                $this->rechazar('Esta sesión ya está marcada como realizada.');
            }
            if ($referencia && ($anterior !== $sesion->instructor_id || $sesion->estado !== 'programada')) {
                $this->rechazar('Solo se pueden cambiar sesiones programadas. Actualiza la página si hubo otro cambio.');
            }
            $ahora = now()->utc();
            $detalle = ['grupo_id' => $grupoId, 'instructor_id' => $receptor];
            if (in_array($accion, ['programar', 'editar', 'transferir'], true)) {
                if ($sesion->inicio_at?->lte($ahora)) {
                    $this->rechazar('La sesión ya comenzó.');
                }
                $inicio = $datos['inicio_at'] ?? $sesion->inicio_at;
                $fin = $datos['fin_at'] ?? $sesion->fin_at;
                if ($accion === 'editar') {
                    // Comparar con la precisión y zona horaria de las fechas persistidas.
                    $inicio = $inicio->copy()->utc()->startOfSecond();
                    $fin = $fin->copy()->utc()->startOfSecond();
                }
                if ($inicio->lte($ahora) || $fin->lte($inicio)
                    || $inicio->copy()->setTimezone(Sesion::ZONA_HORARIA)->toDateString() < $grupo->edicion->fecha_inicio->toDateString()
                    || $fin->copy()->setTimezone(Sesion::ZONA_HORARIA)->toDateString() > $grupo->edicion->fecha_fin->toDateString()) {
                    $this->rechazar('El horario debe ser futuro, con fin posterior al inicio y dentro de la edición.', 'inicio_at');
                }
                $this->validarHorario($grupo, $receptor, $sesionId, $inicio, $fin);
                if ($accion === 'transferir') {
                    if ((int) $anterior === $receptor) {
                        $this->rechazar('Selecciona un instructor diferente.', 'instructor_id');
                    }
                    $detalle += ['instructor_anterior_id' => $anterior, 'instructor_nuevo_id' => $receptor, 'motivo' => $datos['motivo']];
                } else {
                    $enlace = ($datos['quitar_enlace'] ?? false) ? null : ($datos['enlace_virtual'] ?? $sesion->enlace_virtual);
                    $titulo = $accion === 'editar' ? trim($datos['titulo']) : $datos['titulo'];
                    $sesion->fill(['titulo' => $titulo, 'inicio_at' => $inicio, 'fin_at' => $fin, 'enlace_virtual' => $enlace]);
                    if ($accion === 'editar') {
                        if ($sesion->isClean()) {
                            return $sesion;
                        }
                        $detalle += [
                            'anterior' => [
                                'inicio_at' => $sesion->getOriginal('inicio_at')->toIso8601String(),
                                'fin_at' => $sesion->getOriginal('fin_at')->toIso8601String(),
                            ],
                            'nuevo' => ['inicio_at' => $inicio->toIso8601String(), 'fin_at' => $fin->toIso8601String()],
                            'enlace_modificado' => $sesion->isDirty('enlace_virtual'),
                            'titulo_modificado' => $sesion->isDirty('titulo'),
                        ];
                    }
                }
                $sesion->forceFill(['grupo_id' => $grupoId, 'instructor_id' => $receptor, 'estado' => 'programada']);
            } elseif ($accion === 'cancelar') {
                $sesion->estado = 'cancelada';
                $detalle['motivo'] = $datos['motivo'];
            } elseif ($accion === 'realizar') {
                if ($sesion->fin_at->gt($ahora)) {
                    $this->rechazar('La sesión solo puede marcarse como realizada al terminar su horario.');
                }
                $sesion->estado = 'realizada';
            } else {
                throw new \LogicException('Operación de sesión desconocida.');
            }
            $sesion->save();
            $this->auditoria->registrar($actor, $institucion, 'sesiones.'.$accion, $sesion, $detalle + ['estado' => $sesion->estado]);
            if ($accion === 'programar') {
                AvisoAcademico::avisarGrupo($grupo, 'Se programó una sesión virtual para tu grupo.');
            }

            return $sesion;
        }, 3);
    }

    private function exigirGrupoAbierto(Grupo $grupo): void
    {
        $publicacion = config('operacion.publicacion');
        if ($grupo->estado !== $publicacion['grupos'] || $grupo->edicion->estado !== $publicacion['ediciones']
            || $grupo->edicion->curso->estado !== $publicacion['cursos'] || $grupo->edicion->curso->categoria->estado !== 'activa') {
            $this->rechazar('El curso, la edición y el grupo deben estar habilitados para programar sesiones.');
        }
    }

    private function validarHorario(Grupo $grupo, int $instructor, ?int $sesion, CarbonInterface $inicio, CarbonInterface $fin): void
    {
        $grupos = DB::table('grupo_instructor')->where('instructor_id', $instructor)->whereNull('finalizada_at')
            ->lockForUpdate()->pluck('grupo_id');
        $conflicto = Sesion::query()->whereIn('estado', ['programada', 'realizada'])
            ->when($sesion, fn ($consulta) => $consulta->whereKeyNot($sesion))
            ->where('inicio_at', '<', $fin)->where('fin_at', '>', $inicio)
            ->where(fn ($consulta) => $consulta->where('grupo_id', $grupo->id)->orWhere('instructor_id', $instructor)
                ->orWhere(fn ($legado) => $legado->whereNull('instructor_id')->whereIn('grupo_id', $grupos)))
            ->lockForUpdate()->first(['id']);
        if ($conflicto) {
            $this->rechazar('El horario se superpone con otra sesión del grupo o del instructor.', 'inicio_at');
        }
    }

    private function rechazar(string $mensaje, string $campo = 'sesion'): never
    {
        throw ValidationException::withMessages([$campo => $mensaje]);
    }
}
