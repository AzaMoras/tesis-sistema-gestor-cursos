<?php

namespace App\Services;

use App\Models\Bitacora;
use App\Models\Inactivo;
use App\Models\Institucion;
use App\Models\Instructor;
use App\Models\Rol;
use App\Models\User;
use App\Models\UsuarioRol;
use App\Services\Soporte\AuditoriaService;
use App\Services\Soporte\AutorizacionInstitucional;
use Closure;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

final class AdministracionUsuariosService
{
    public const PERMISO = 'usuarios.gestionar';

    public const VALIDACION_INSTRUCTOR = 'usuarios.instructor_validar';

    public const ROLES_DE_PERSONAL = ['coordinador', 'instructor'];

    public const ROLES_GESTIONABLES = [...self::ROLES_DE_PERSONAL, 'participante'];

    public function __construct(
        private readonly AutorizacionInstitucional $acceso,
        private readonly AuditoriaService $auditoria,
        private readonly SuperadministradoresService $superadministradores,
        private readonly InvitacionesCuenta $invitaciones,
    ) {}

    public function autorizar(User $actor, int $institucionId): User
    {
        $usuario = $this->acceso->usuario($actor, $institucionId);
        if (! $this->tienePermisoAdministrativo($usuario, $institucionId)) {
            throw new AuthorizationException('Se requiere el rol Administrador con el permiso de gestionar usuarios en esta institución.');
        }

        return $usuario;
    }

    public function tienePermisoAdministrativo(User $usuario, int $institucionId): bool
    {
        return $usuario->rolesEnInstitucion($institucionId)->where('roles.clave', 'administrador')
            ->whereHas('permisos', fn (Builder $permisos) => $permisos->where('permisos.clave', self::PERMISO))->exists();
    }

    public function puedeGestionarCuenta(User $actor, User $usuario, array $rolesVinculados): bool
    {
        $rolesVinculados = array_diff($rolesVinculados, [Rol::RECEPCION_RETIRADA]);

        return ! $usuario->trashed() && ! $actor->is($usuario)
            && $rolesVinculados !== [] && array_diff($rolesVinculados, self::ROLES_GESTIONABLES) === []
            && ! $usuario->asignacionesGlobales()->whereNull('revocado_at')->exists();
    }

    public function altaPersonalDisponible(): bool
    {
        return $this->invitaciones->disponible();
    }

    public function altaGlobalDisponible(): bool
    {
        return $this->altaPersonalDisponible();
    }

    public function crearPersonal(User $actor, int $institucionId, string $nombre, string $correo, string $claveRol, ?string $especialidad = null): User
    {
        try {
            return $this->invitaciones->conEmision(function () use ($actor, $institucionId, $nombre, $correo, $claveRol, $especialidad): User {
                $actor = $this->administradorBloqueado($actor, $institucionId);
                $datos = Validator::make([
                    'nombre' => trim($nombre), 'correo' => Str::lower(trim($correo)), 'rol' => $claveRol,
                    'especialidad' => trim($especialidad ?? ''),
                ], [
                    'nombre' => ['required', 'string', 'max:255'],
                    'correo' => ['required', 'email', 'max:255'],
                    'rol' => ['required', Rule::in(self::ROLES_DE_PERSONAL)],
                    'especialidad' => ['required_if:rol,instructor', 'string', 'max:180'],
                ])->validate();
                $rol = $this->rolGestionable($claveRol);
                if (User::withTrashed()->paraCorreoNormalizado($datos['correo'])->exists()) {
                    throw $this->correoNoDisponible();
                }

                $usuario = $this->crearCuentaPendiente($datos['nombre'], $datos['correo']);
                $asignacion = $this->crearAsignacion($usuario, $actor, $institucionId, $rol);
                $this->auditoria->registrar($actor, $institucionId, 'usuarios.crear_personal', $usuario, [
                    'rol' => $rol->clave, 'asignacion_id' => $asignacion->id,
                ]);
                if ($claveRol === 'instructor') {
                    $instructor = $usuario->instructor()->make(['especialidad' => $datos['especialidad']]);
                    $this->validarInstructor($actor, $asignacion, $instructor);
                }
                $this->invitaciones->emitirBloqueada($actor, $usuario, $asignacion);

                return $usuario;
            });
        } catch (UniqueConstraintViolationException $error) {
            if (User::withTrashed()->paraCorreoNormalizado(Str::lower(trim($correo)))->exists()) {
                throw $this->correoNoDisponible();
            }

            throw $error;
        }
    }

    private function crearCuentaPendiente(string $nombre, string $correo): User
    {
        $usuario = new User(['name' => $nombre, 'email' => $correo, 'password' => Str::random(64)]);
        $usuario->estado_cuenta = 'pendiente';
        $usuario->activacion_pendiente = true;
        $usuario->email_verified_at = null;
        $usuario->save();

        return $usuario;
    }

    public function crearCuentaDesdeGlobal(User $actor, string $nombre, string $correo): User
    {
        return $this->invitaciones->conEmision(function () use ($actor, $nombre, $correo): User {
            return $this->superadministradores->protegerAltaOCatalogo($actor, function (User $responsable) use ($nombre, $correo): User {
                $correo = Str::lower(trim($correo));
                if (User::withTrashed()->paraCorreoNormalizado($correo)->exists()) {
                    throw $this->correoNoDisponible();
                }
                try {
                    $usuario = $this->crearCuentaPendiente($nombre, $correo);
                } catch (UniqueConstraintViolationException) {
                    throw $this->correoNoDisponible();
                }
                $this->auditoria->registrar($responsable, null, 'superadministracion.cuenta_crear', $usuario);
                $this->invitaciones->emitirBloqueada($responsable, $usuario);

                return $usuario;
            });
        });
    }

    public function reenviarInvitacion(User $actor, int $institucionId, int $usuarioId): void
    {
        $this->invitaciones->conEmision(fn () => $this->gestionarUsuario($actor, $institucionId, $usuarioId,
            fn (User $responsable, User $usuario) => $this->invitaciones->reenviarBloqueada($responsable, $usuario, $institucionId)));
    }

    public function revocarInvitacion(User $actor, int $institucionId, int $usuarioId): void
    {
        $this->gestionarUsuario($actor, $institucionId, $usuarioId,
            fn (User $responsable, User $usuario) => $this->invitaciones->revocarBloqueada($responsable, $usuario, $institucionId));
    }

    public function asignarRol(User $actor, int $institucionId, int $usuarioId, string $claveRol): UsuarioRol
    {
        return $this->gestionarUsuario($actor, $institucionId, $usuarioId,
            fn (User $actor, User $usuario) => $this->asignarEnInstitucion($actor, $usuario, $institucionId, $this->rolGestionable($claveRol))[0]);
    }

    /** @return array{UsuarioRol, bool} Asignación y cambio de vigencia. */
    private function asignarEnInstitucion(User $actor, User $usuario, int $institucionId, Rol $rol): array
    {
        $instructor = $rol->clave === 'instructor' ? $usuario->instructor()->lockForUpdate()->first() : null;
        if (($rol->clave === 'instructor' && $instructor === null)
            || ($rol->clave === 'participante' && ! $usuario->participante()->exists())) {
            throw ValidationException::withMessages(['rol' => 'El rol requiere un perfil del usuario previamente registrado.']);
        }

        $asignacion = $this->asignaciones($institucionId, $usuario->id)->where('rol_id', $rol->id)->lockForUpdate()->first();
        $revocacion = $asignacion?->revocacionesVigentes()->lockForUpdate()->first();
        $cambio = ! $asignacion || $revocacion !== null;
        if ($cambio) {
            $asignacion ??= $this->crearAsignacion($usuario, $actor, $institucionId, $rol);
            if ($revocacion) {
                $this->restaurar($revocacion, $actor);
            }
            $this->auditoria->registrar($actor, $institucionId, 'usuarios.rol_asignar', $asignacion, [
                'usuario_id' => $usuario->id, 'rol' => $rol->clave, 'revocacion_restaurada_id' => $revocacion?->id,
            ]);
        }
        if ($instructor !== null) {
            $this->validarInstructor($actor, $asignacion, $instructor);
        }

        return [$asignacion, $cambio];
    }

    public function revocarRol(User $actor, int $institucionId, int $usuarioId, string $claveRol, string $motivo): void
    {
        $this->gestionarUsuario($actor, $institucionId, $usuarioId,
            fn (User $actor, User $usuario) => $this->revocarEnInstitucion($actor, $usuario, $institucionId, $this->rolGestionable($claveRol), $motivo));
    }

    private function revocarEnInstitucion(User $actor, User $usuario, int $institucionId, Rol $rol, string $motivo): bool
    {
        $asignacion = $this->asignaciones($institucionId, $usuario->id)->where('rol_id', $rol->id)->lockForUpdate()->firstOrFail();
        if ($asignacion->revocacionesVigentes()->lockForUpdate()->first(['id'])) {
            return false;
        }
        $baja = $this->registrarBaja($actor, $institucionId, Inactivo::ASIGNACION_DE_ROL, $asignacion->id, $motivo);
        $this->invitaciones->invalidarBloqueada($actor, $usuario, 'rol_revocado', $institucionId, $asignacion->id);
        $this->auditoria->registrar($actor, $institucionId, 'usuarios.rol_revocar', $asignacion, [
            'usuario_id' => $usuario->id, 'rol' => $rol->clave, 'baja_id' => $baja->id,
        ]);

        return true;
    }

    public function cambiarRolDesdeGlobal(User $actor, int $institucionId, int $usuarioId, string $claveRol, bool $asignar, ?string $motivo = null): void
    {
        $accion = $asignar ? 'rol_institucional_asignar' : 'rol_institucional_revocar';
        $this->superadministradores->protegerCambio($actor, $usuarioId, $accion, function (User $usuario, User $responsable) use ($institucionId, $claveRol, $asignar, $motivo): ?array {
            Institucion::query()->where('estado', 'activa')->sharedLock()->findOrFail($institucionId);
            abort_if($usuario->trashed(), 404);
            $rol = $this->rolGestionable($claveRol, incluirAdministrador: true, preparar: $asignar);
            if ($asignar) {
                [, $cambio] = $this->asignarEnInstitucion($responsable, $usuario, $institucionId, $rol);
            } else {
                $cambio = $this->revocarEnInstitucion($responsable, $usuario, $institucionId, $rol, $motivo ?? '');
            }

            return $cambio ? ['institucion_id' => $institucionId, 'rol' => $rol->clave] : null;
        });
    }

    public function suspenderAcceso(User $actor, int $institucionId, int $usuarioId, string $motivo): void
    {
        $this->gestionarUsuario($actor, $institucionId, $usuarioId, function (User $actor, User $usuario) use ($institucionId, $motivo): void {
            if (Inactivo::suspensionesDeAcceso($institucionId, $usuario->id)->lockForUpdate()->first(['id'])) {
                return;
            }
            $baja = $this->registrarBaja($actor, $institucionId, Inactivo::ACCESO_INSTITUCIONAL, $usuario->id, $motivo);
            $this->invitaciones->invalidarBloqueada($actor, $usuario, 'acceso_suspendido', $institucionId);
            $this->auditoria->registrar($actor, $institucionId, 'usuarios.acceso_suspender', $usuario, ['baja_id' => $baja->id]);
        });
    }

    public function reactivarAcceso(User $actor, int $institucionId, int $usuarioId): void
    {
        $this->gestionarUsuario($actor, $institucionId, $usuarioId, function (User $actor, User $usuario) use ($institucionId): void {
            $baja = Inactivo::suspensionesDeAcceso($institucionId, $usuario->id)->lockForUpdate()->first();
            if ($baja) {
                $this->restaurar($baja, $actor);
                $this->auditoria->registrar($actor, $institucionId, 'usuarios.acceso_reactivar', $usuario, ['baja_id' => $baja->id]);
            }
        });
    }

    private function gestionarUsuario(User $actor, int $institucionId, int $usuarioId, Closure $operacion): mixed
    {
        return DB::transaction(function () use ($actor, $institucionId, $usuarioId, $operacion): mixed {
            $actor = $this->administradorBloqueado($actor, $institucionId);
            if ((int) $actor->getKey() === $usuarioId) {
                throw new AuthorizationException('No puedes modificar tus propios accesos ni roles.');
            }
            // Usa las asignaciones históricas para poder restaurar el acceso de una cuenta ya vinculada.
            $usuario = User::query()->whereExists($this->asignaciones($institucionId, $usuarioId)->selectRaw('1')->toBase())
                ->lockForUpdate()->findOrFail($usuarioId);
            if ($usuario->asignacionesGlobales()->whereNull('revocado_at')->lockForUpdate()->first(['id'])) {
                throw new AuthorizationException('La cuenta requiere administración global.');
            }
            $asignaciones = $this->asignaciones($institucionId, $usuario->id)->lockForUpdate()->get(['rol_id']);
            $roles = Rol::query()->whereIn('id', $asignaciones->pluck('rol_id'))->pluck('clave');
            if (! $this->puedeGestionarCuenta($actor, $usuario, $roles->all())) {
                throw new AuthorizationException('Esta cuenta tiene roles fuera del alcance de la administración institucional.');
            }

            return $operacion($actor, $usuario);
        }, 3);
    }

    private function administradorBloqueado(User $actor, int $institucionId): User
    {
        if (! $actor->exists || ! $actor->getKey()) {
            throw new AuthorizationException('Se necesita una cuenta autenticada.');
        }
        User::query()->whereKey($actor->getKey())->lockForUpdate()->first();
        Institucion::query()->where('estado', 'activa')->sharedLock()->findOrFail($institucionId);

        return $this->autorizar($actor, $institucionId);
    }

    private function rolGestionable(string $clave, bool $incluirAdministrador = false, bool $preparar = false): Rol
    {
        if (! in_array($clave, self::ROLES_GESTIONABLES, true) && ! ($incluirAdministrador && $clave === 'administrador')) {
            throw ValidationException::withMessages(['rol' => 'El rol solicitado está fuera de la administración institucional.']);
        }

        $rol = Rol::query()->where('clave', $clave)->sharedLock()->first();
        if (! $rol && $preparar) {
            try {
                return Rol::forceCreate(['clave' => $clave, 'nombre' => ucfirst($clave)]);
            } catch (UniqueConstraintViolationException) {
                return Rol::query()->where('clave', $clave)->sharedLock()->firstOrFail();
            }
        }

        return $rol ?? throw ValidationException::withMessages(['rol' => 'El rol solicitado todavía no está configurado.']);
    }

    private function asignaciones(int $institucionId, int $usuarioId): Builder
    {
        return UsuarioRol::query()->where('institucion_id', $institucionId)->where('user_id', $usuarioId);
    }

    private function crearAsignacion(User $usuario, User $actor, int $institucionId, Rol $rol): UsuarioRol
    {
        $asignacion = new UsuarioRol;
        $asignacion->forceFill([
            'user_id' => $usuario->id, 'rol_id' => $rol->id, 'institucion_id' => $institucionId, 'asignado_por' => $actor->id,
        ])->save();

        return $asignacion;
    }

    private function validarInstructor(User $actor, UsuarioRol $asignacion, Instructor $instructor): void
    {
        $estadoAnterior = $instructor->exists ? $instructor->estado_validacion : 'pendiente';
        if ($estadoAnterior === 'pendiente') {
            $instructor->forceFill(['estado_validacion' => 'validado', 'validado_por' => $actor->id])->saveOrFail();
        } elseif ($estadoAnterior !== 'validado') {
            throw ValidationException::withMessages(['rol' => 'El estado del perfil de instructor no permite validarlo.']);
        } elseif (Bitacora::query()->where('entidad', $instructor->getTable())->where('registro_id', $instructor->id)
            ->where('institucion_id', $asignacion->institucion_id)->where('accion', self::VALIDACION_INSTRUCTOR)
            ->lockForUpdate()->first(['id'])) {
            return;
        }

        // El perfil es global. La bitácora identifica la institución y fecha de cada aprobación.
        $this->auditoria->registrar($actor, $asignacion->institucion_id, self::VALIDACION_INSTRUCTOR, $instructor, [
            'usuario_id' => $instructor->user_id, 'rol' => 'instructor', 'asignacion_id' => $asignacion->id,
            'estado_perfil_anterior' => $estadoAnterior, 'estado_perfil_nuevo' => 'validado',
        ]);
    }

    private function registrarBaja(User $actor, int $institucionId, string $entidad, int $registroId, string $motivo): Inactivo
    {
        $datos = Validator::make(['motivo' => trim($motivo)], ['motivo' => ['required', 'string', 'max:4000']])->validate();
        $baja = new Inactivo;
        $baja->forceFill([
            'institucion_id' => $institucionId, 'entidad' => $entidad, 'registro_id' => $registroId,
            'motivo' => $datos['motivo'], 'desactivado_por' => $actor->id, 'desactivado_en' => now(),
        ])->save();

        return $baja;
    }

    private function restaurar(Inactivo $baja, User $actor): void
    {
        $baja->forceFill(['restaurado_por' => $actor->id, 'restaurado_en' => now()])->save();
    }

    private function correoNoDisponible(): ValidationException
    {
        return ValidationException::withMessages(['correo' => 'El correo no está disponible para crear una cuenta nueva.']);
    }
}
