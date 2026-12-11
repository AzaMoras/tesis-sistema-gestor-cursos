<?php

namespace App\Services;

use App\Models\Inactivo;
use App\Models\Institucion;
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

    public const ROLES_DE_PERSONAL = ['coordinador', 'instructor'];

    public const ROLES_GESTIONABLES = [...self::ROLES_DE_PERSONAL, 'participante'];

    public function __construct(
        private readonly AutorizacionInstitucional $acceso,
        private readonly AuditoriaService $auditoria,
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
        return ! $usuario->trashed() && ! $actor->is($usuario)
            && $rolesVinculados !== [] && array_diff($rolesVinculados, self::ROLES_GESTIONABLES) === [];
    }

    public function altaPersonalDisponible(): bool
    {
        return app()->environment(['local', 'testing']);
    }

    /** El titular establece la contraseña con el flujo de recuperación habilitado. */
    public function crearPersonal(User $actor, int $institucionId, string $nombre, string $correo, string $claveRol, ?string $especialidad = null): User
    {
        if (! $this->altaPersonalDisponible()) {
            throw new AuthorizationException('El alta de personal requiere el flujo de invitación y verificación de correo.');
        }

        try {
            return DB::transaction(function () use ($actor, $institucionId, $nombre, $correo, $claveRol, $especialidad): User {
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

                $usuario = $this->crearCuentaParaRecuperacionLocal($datos['nombre'], $datos['correo']);
                if ($claveRol === 'instructor') {
                    // El perfil nuevo nace pendiente por defecto en el esquema.
                    $usuario->instructor()->create(['especialidad' => $datos['especialidad']]);
                }
                $asignacion = $this->crearAsignacion($usuario, $actor, $institucionId, $rol);
                $this->auditoria->registrar($actor, $institucionId, 'usuarios.crear_personal', $usuario, [
                    'rol' => $rol->clave, 'asignacion_id' => $asignacion->id,
                ]);

                return $usuario;
            }, 3);
        } catch (UniqueConstraintViolationException $error) {
            if (User::withTrashed()->paraCorreoNormalizado(Str::lower(trim($correo)))->exists()) {
                throw $this->correoNoDisponible();
            }

            throw $error;
        }
    }

    private function crearCuentaParaRecuperacionLocal(string $nombre, string $correo): User
    {
        // La futura invitación tendrá su propia transición y verificará el correo antes de activar la cuenta.
        $usuario = new User(['name' => $nombre, 'email' => $correo, 'password' => Str::random(64)]);
        $usuario->estado_cuenta = 'activa';
        $usuario->email_verified_at = null;
        $usuario->save();

        return $usuario;
    }

    public function asignarRol(User $actor, int $institucionId, int $usuarioId, string $claveRol): UsuarioRol
    {
        return $this->gestionarUsuario($actor, $institucionId, $usuarioId, function (User $actor, User $usuario) use ($institucionId, $claveRol): UsuarioRol {
            $rol = $this->rolGestionable($claveRol);
            if (($claveRol === 'instructor' && ! $usuario->instructor()->exists())
                || ($claveRol === 'participante' && ! $usuario->participante()->exists())) {
                throw ValidationException::withMessages(['rol' => 'El rol requiere un perfil del usuario previamente registrado.']);
            }

            $asignacion = $this->asignaciones($institucionId, $usuario->id)->where('rol_id', $rol->id)->lockForUpdate()->first();
            $revocacion = $asignacion?->revocacionesVigentes()->lockForUpdate()->first();
            if (! $asignacion || $revocacion) {
                $asignacion ??= $this->crearAsignacion($usuario, $actor, $institucionId, $rol);
                if ($revocacion) {
                    $this->restaurar($revocacion, $actor);
                }
                $this->auditoria->registrar($actor, $institucionId, 'usuarios.rol_asignar', $asignacion, [
                    'usuario_id' => $usuario->id, 'rol' => $rol->clave, 'revocacion_restaurada_id' => $revocacion?->id,
                ]);
            }

            return $asignacion;
        });
    }

    public function revocarRol(User $actor, int $institucionId, int $usuarioId, string $claveRol, string $motivo): void
    {
        $this->gestionarUsuario($actor, $institucionId, $usuarioId, function (User $actor, User $usuario) use ($institucionId, $claveRol, $motivo): void {
            $rol = $this->rolGestionable($claveRol);
            $asignacion = $this->asignaciones($institucionId, $usuario->id)->where('rol_id', $rol->id)->lockForUpdate()->firstOrFail();
            if ($asignacion->revocacionesVigentes()->lockForUpdate()->first(['id'])) {
                return;
            }
            $baja = $this->registrarBaja($actor, $institucionId, Inactivo::ASIGNACION_DE_ROL, $asignacion->id, $motivo);
            $this->auditoria->registrar($actor, $institucionId, 'usuarios.rol_revocar', $asignacion, [
                'usuario_id' => $usuario->id, 'rol' => $rol->clave, 'baja_id' => $baja->id,
            ]);
        });
    }

    public function suspenderAcceso(User $actor, int $institucionId, int $usuarioId, string $motivo): void
    {
        $this->gestionarUsuario($actor, $institucionId, $usuarioId, function (User $actor, User $usuario) use ($institucionId, $motivo): void {
            if (Inactivo::suspensionesDeAcceso($institucionId, $usuario->id)->lockForUpdate()->first(['id'])) {
                return;
            }
            $baja = $this->registrarBaja($actor, $institucionId, Inactivo::ACCESO_INSTITUCIONAL, $usuario->id, $motivo);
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

    private function rolGestionable(string $clave): Rol
    {
        if (! in_array($clave, self::ROLES_GESTIONABLES, true)) {
            throw ValidationException::withMessages(['rol' => 'El rol solicitado está fuera de la administración institucional.']);
        }

        return Rol::query()->where('clave', $clave)->sharedLock()->first()
            ?? throw ValidationException::withMessages(['rol' => 'El rol solicitado todavía no está configurado.']);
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
