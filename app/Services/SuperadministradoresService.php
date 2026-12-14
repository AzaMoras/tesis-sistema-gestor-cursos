<?php

namespace App\Services;

use App\Models\Rol;
use App\Models\User;
use App\Models\UsuarioRolGlobal;
use App\Services\Soporte\AuditoriaService;
use Closure;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;

final class SuperadministradoresService
{
    public function __construct(private readonly AuditoriaService $auditoria) {}

    public function inicializacionDisponible(): bool
    {
        return $this->puedeInicializar(Rol::query()->useWritePdo()->where('clave', Rol::SUPERADMINISTRADOR)->sole());
    }

    public function inicializar(
        string $nombre,
        string $correo,
        #[\SensitiveParameter] string $password,
        #[\SensitiveParameter] string $confirmacion,
    ): User {
        $datos = Validator::make([
            'name' => trim($nombre),
            'email' => mb_strtolower(trim($correo)),
            'password' => $password,
            'password_confirmation' => $confirmacion,
        ], [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'email', 'max:255'],
            'password' => ['bail', 'required', function (string $attribute, string $value, Closure $fail): void {
                if (strlen($value) > 72 || str_contains($value, "\0")) {
                    $fail('La contraseña debe tener como máximo 72 bytes y no contener caracteres nulos.');
                }
            }, 'confirmed', Password::min(12)->mixedCase()->numbers()->symbols()],
        ])->validate();

        return DB::transaction(function () use ($datos): User {
            $rol = $this->bloquearRol();
            if (! $this->puedeInicializar($rol)) {
                throw ValidationException::withMessages(['inicializacion' => 'La inicialización global ya se completó.']);
            }
            if (User::withTrashed()->paraCorreoNormalizado($datos['email'])->lockForUpdate()->first(['id'])) {
                throw ValidationException::withMessages(['email' => 'El correo corresponde a una cuenta existente.']);
            }

            $usuario = new User($datos);
            $usuario->estado_cuenta = 'activa';
            $usuario->saveOrFail();

            $asignacion = new UsuarioRolGlobal;
            $asignacion->user_id = $usuario->getKey();
            $asignacion->rol_id = $rol->getKey();
            $asignacion->saveOrFail();

            $rol->inicializado_global_at = now();
            $rol->saveOrFail();
            $this->auditoria->registrar(null, null, 'superadministracion.inicializar', $usuario, [
                'rol' => Rol::SUPERADMINISTRADOR,
                'asignacion_id' => $asignacion->getKey(),
                'origen' => 'consola',
            ]);

            return $usuario;
        }, 3);
    }

    /**
     * Las operaciones sobre el estado de una cuenta o sus privilegios pasan
     * por esta transacción. La operación devuelve solo los detalles auditables.
     */
    public function protegerCambio(User $actor, int $usuarioId, string $accion, Closure $operacion): void
    {
        if (! $actor->exists || (int) $actor->getKey() === $usuarioId) {
            throw new AuthorizationException('No puedes modificar tus propios privilegios ni dar de baja tu cuenta.');
        }

        DB::transaction(function () use ($actor, $usuarioId, $accion, $operacion): void {
            $rol = $this->bloquearRol();
            $usuarios = User::withTrashed()->whereKey([$actor->getKey(), $usuarioId])
                ->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            $responsable = $usuarios->get($actor->getKey());
            $activos = $this->activosBloqueados($rol);
            $this->exigirActorVigente($rol, $actor, $responsable);
            $objetivo = $usuarios->get($usuarioId) ?? throw (new ModelNotFoundException)->setModel(User::class, [$usuarioId]);
            $detalles = $operacion($objetivo, $responsable);

            if (! (clone $activos)->first(['users.id'])) {
                throw ValidationException::withMessages(['superadministrador' => 'Debe quedar al menos un Superadministrador activo.']);
            }
            if (! $activos->where('users.id', $responsable->getKey())->first(['users.id'])) {
                throw new AuthorizationException('La operación modificaría tus privilegios globales.');
            }

            if ($detalles !== null) {
                $this->auditoria->registrar($responsable, null, 'superadministracion.'.$accion, $objetivo, $detalles);
            }
        }, 3);
    }

    /** Para altas y cambios en instituciones que no modifican cuentas existentes. */
    public function protegerAltaOCatalogo(User $actor, Closure $operacion): mixed
    {
        return DB::transaction(function () use ($actor, $operacion): mixed {
            $rol = $this->bloquearRol();
            $responsable = User::query()->whereKey($actor->getKey())->lockForUpdate()->first();
            $this->exigirActorVigente($rol, $actor, $responsable);

            return $operacion($responsable);
        }, 3);
    }

    private function exigirActorVigente(Rol $rol, User $actor, ?User $responsable): void
    {
        if (! $actor->exists || $rol->inicializado_global_at === null || ! $responsable
            || (int) $actor->version_acceso !== (int) $responsable->version_acceso
            || ! $this->activosBloqueados($rol)->where('users.id', $responsable->getKey())->first(['users.id'])) {
            throw new AuthorizationException('Se requiere una sesión vigente de Superadministrador.');
        }
    }

    private function activosBloqueados(Rol $rol): Builder
    {
        // Una lectura con bloqueo observa también las operaciones ya confirmadas.
        return DB::table('usuario_rol_global')
            ->join('users', 'users.id', '=', 'usuario_rol_global.user_id')
            ->where('usuario_rol_global.rol_id', $rol->getKey())
            ->whereNull('usuario_rol_global.revocado_at')->whereNull('users.deleted_at')
            ->where('users.estado_cuenta', 'activa')->lockForUpdate();
    }

    private function bloquearRol(): Rol
    {
        return Rol::query()->where('clave', Rol::SUPERADMINISTRADOR)->lockForUpdate()->sole();
    }

    private function puedeInicializar(Rol $rol): bool
    {
        return $rol->inicializado_global_at === null
            && ! UsuarioRolGlobal::query()->where('rol_id', $rol->getKey())->useWritePdo()->exists();
    }
}
