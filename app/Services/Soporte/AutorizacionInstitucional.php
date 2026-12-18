<?php

namespace App\Services\Soporte;

use App\Models\Curso;
use App\Models\Edicion;
use App\Models\Grupo;
use App\Models\Inscripcion;
use App\Models\Instructor;
use App\Models\Institucion;
use App\Models\Participante;
use App\Models\User;
use App\Models\UsuarioRol;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use LogicException;

final class AutorizacionInstitucional
{
    /** Recarga al actor: no confía en atributos o relaciones precargadas. */
    public function usuario(User $actor, int $institucionId, ?string $permiso = null): User
    {
        if (! $actor->exists || ! $actor->getKey()) {
            throw new AuthorizationException('Se necesita una cuenta autenticada.');
        }

        $usuario = User::query()->find($actor->getKey());
        if (! $usuario || $usuario->estado_cuenta !== 'activa') {
            throw new AuthorizationException('La cuenta no está activa.');
        }

        $this->institucion($institucionId);
        if (! $usuario->rolesEnInstitucion($institucionId)->exists()) {
            throw new AuthorizationException('No tienes acceso a esta institución.');
        }
        if ($permiso !== null && ! $usuario->permisosEnInstitucion($institucionId)->where('permisos.clave', $permiso)->exists()) {
            throw new AuthorizationException('No tienes el permiso '.$permiso.' en esta institución.');
        }

        return $usuario;
    }

    public function institucion(int $institucionId): Institucion
    {
        return Institucion::query()->where('estado', 'activa')->findOrFail($institucionId);
    }

    public function usuarioBloqueado(User $actor, int $institucionId): User
    {
        if (DB::transactionLevel() === 0) {
            throw new LogicException('Los bloqueos requieren una transacción.');
        }
        $usuario = User::query()->where('estado_cuenta', 'activa')->sharedLock()->find($actor->getKey());
        if (! $usuario) {
            throw new AuthorizationException('La cuenta no está activa.');
        }
        Institucion::query()->where('estado', 'activa')->sharedLock()->findOrFail($institucionId);

        return $usuario;
    }

    public function rolesBloqueados(User $usuario, int $institucionId): Collection
    {
        $asignaciones = UsuarioRol::query()->where('usuario_rol.user_id', $usuario->id)
            ->where('usuario_rol.institucion_id', $institucionId)->join('roles', 'roles.id', '=', 'usuario_rol.rol_id');
        UsuarioRol::filtrarVigentes($asignaciones, lecturaActual: true);

        return $asignaciones->sharedLock()->pluck('roles.clave', 'roles.id');
    }

    public function permisosBloqueados(Collection $roles): Collection
    {
        return DB::table('rol_permiso')->join('permisos', 'permisos.id', '=', 'rol_permiso.permiso_id')
            ->whereIn('rol_permiso.rol_id', $roles->keys())->sharedLock()->pluck('permisos.clave');
    }

    public function exigirRol(User $actor, int $institucionId, string $rol): void
    {
        if (! $actor->rolesEnInstitucion($institucionId)->where('roles.clave', $rol)->exists()) {
            throw new AuthorizationException('No tienes el rol requerido en esta institución.');
        }
    }

    public function participante(int $institucionId, int $participanteId): Participante
    {
        $participante = Participante::query()->with('usuario')->findOrFail($participanteId);
        $usuario = $participante->usuario;
        if (! $usuario || $usuario->estado_cuenta !== 'activa') {
            throw new AuthorizationException('El participante no tiene una cuenta activa.');
        }
        $this->exigirRol($usuario, $institucionId, 'participante');

        return $participante;
    }

    public function exigirPropietarioOPermiso(User $actor, int $institucionId, Participante $participante, string $permiso): void
    {
        if ((int) $participante->user_id !== (int) $actor->getKey()) {
            $this->usuario($actor, $institucionId, $permiso);
        } else {
            $this->exigirRol($actor, $institucionId, 'participante');
        }
    }

    /** Orden común de bloqueo: edición -> grupo -> inscripción -> pago/entrega. */
    public function grupo(int $institucionId, int $grupoId, bool $bloquear = false): Grupo
    {
        if ($bloquear && DB::transactionLevel() === 0) {
            throw new LogicException('Los bloqueos requieren una transacción.');
        }

        $referencia = Grupo::query()->whereHas('edicion.curso', fn ($query) => $query->where('institucion_id', $institucionId))
            ->findOrFail($grupoId);
        $edicion = Edicion::query()->whereHas('curso', fn ($query) => $query->where('institucion_id', $institucionId))
            ->when($bloquear, fn ($query) => $query->lockForUpdate())->findOrFail($referencia->edicion_id);
        $grupo = Grupo::query()->where('edicion_id', $edicion->getKey())
            ->when($bloquear, fn ($query) => $query->lockForUpdate())->findOrFail($grupoId);
        $curso = Curso::query()->where('institucion_id', $institucionId)
            ->when($bloquear, fn ($query) => $query->sharedLock())->findOrFail($edicion->curso_id);

        // Las FK no garantizan que la categoría pertenezca a la misma institución.
        $categoria = $curso->categoria()->where('institucion_id', $institucionId)
            ->when($bloquear, fn ($query) => $query->sharedLock())->first();
        if (! $categoria) {
            throw new AuthorizationException('La categoría del curso no corresponde a esta institución.');
        }

        $curso->setRelation('categoria', $categoria);
        $edicion->setRelation('curso', $curso);
        $grupo->setRelation('edicion', $edicion);

        return $grupo;
    }

    public function inscripcion(int $institucionId, int $inscripcionId, bool $bloquear = false): Inscripcion
    {
        $referencia = Inscripcion::query()
            ->whereHas('grupo.edicion.curso', fn ($query) => $query->where('institucion_id', $institucionId))
            ->findOrFail($inscripcionId);
        $grupo = $this->grupo($institucionId, $referencia->grupo_id, $bloquear);
        $inscripcion = Inscripcion::query()->where('grupo_id', $grupo->getKey())
            ->when($bloquear, fn ($query) => $query->lockForUpdate())->findOrFail($inscripcionId);
        $inscripcion->setRelation('grupo', $grupo);
        $inscripcion->setRelation('participante', $this->participante($institucionId, $inscripcion->participante_id));

        return $inscripcion;
    }

    public function exigirGrupoInstructor(User $actor, int $institucionId, Grupo $grupo): void
    {
        $roles = $actor->rolesEnInstitucion($institucionId)->pluck('roles.clave');
        if ($roles->contains('instructor') && $roles->intersect(['administrador', 'coordinador'])->isEmpty()
            && ! $grupo->instructores()->where('instructores.user_id', $actor->getKey())
                ->wherePivot('fecha_asignacion', '<=', now()->utc())
                ->where('instructores.estado_validacion', Instructor::ESTADO_VALIDADO)
                ->whereHas('usuario', fn ($consulta) => $consulta->where('estado_cuenta', 'activa'))->exists()) {
            throw new AuthorizationException('Se requiere un perfil de instructor validado con asignación vigente a este grupo.');
        }
    }
}
