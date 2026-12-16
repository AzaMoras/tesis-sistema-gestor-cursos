<?php

namespace App\Services;

use App\Models\Institucion;
use App\Models\Rol;
use App\Models\User;
use App\Services\Soporte\AuditoriaService;
use App\Services\Soporte\RevocacionAcceso;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Password;
use Illuminate\Validation\ValidationException;

final class AdministracionGlobalService
{
    public function __construct(
        private readonly SuperadministradoresService $proteccion,
        private readonly AuditoriaService $auditoria,
        private readonly RevocacionAcceso $acceso,
        private readonly InvitacionesCuenta $invitaciones,
    ) {}

    public function guardarInstitucion(User $actor, ?int $id, array $datos): Institucion
    {
        return $this->proteccion->protegerAltaOCatalogo($actor, function (User $responsable) use ($id, $datos): Institucion {
            $institucion = $id === null ? new Institucion : Institucion::query()->lockForUpdate()->findOrFail($id);
            $institucion->fill($datos);
            if ($id !== null && ! $institucion->isDirty()) {
                return $institucion;
            }
            try {
                $institucion->saveOrFail();
            } catch (UniqueConstraintViolationException) {
                throw ValidationException::withMessages(['slug' => 'El identificador de la institución ya está en uso.']);
            }
            $this->auditoria->registrar($responsable, $institucion->id,
                $id === null ? 'superadministracion.institucion_crear' : 'superadministracion.institucion_editar', $institucion);

            return $institucion;
        });
    }

    public function editarCuenta(User $actor, int $id, string $nombre, string $correo): void
    {
        $this->proteccion->protegerCambio($actor, $id, 'cuenta_editar', function (User $usuario, User $responsable) use ($nombre, $correo): ?array {
            $this->exigirCuentaDisponible($usuario);
            $usuario->fill(['name' => $nombre, 'email' => $correo]);
            if (! $usuario->isDirty()) {
                return null;
            }
            $campos = array_keys($usuario->getDirty());
            try {
                if ($usuario->isDirty('email')) {
                    if (User::withTrashed()->paraCorreoNormalizado($correo)->whereKeyNot($usuario->id)->exists()) {
                        throw $this->correoOcupado();
                    }
                    $usuario->email_verified_at = null;
                    $this->invitaciones->invalidarBloqueada($responsable, $usuario, 'correo_modificado');
                    $this->acceso->revocar($usuario);
                } else {
                    $usuario->saveOrFail();
                }
            } catch (UniqueConstraintViolationException) {
                throw $this->correoOcupado();
            }

            return ['campos' => $campos];
        });
    }

    public function cambiarEstado(User $actor, int $id, bool $activar, ?string $motivo = null): void
    {
        $this->proteccion->protegerCambio($actor, $id, $activar ? 'cuenta_activar' : 'cuenta_desactivar',
            function (User $usuario, User $responsable) use ($activar, $motivo): ?array {
                $this->exigirCuentaDisponible($usuario);
                $anterior = $usuario->estado_cuenta;
                if ($activar && $usuario->activacion_pendiente && $anterior !== 'inactiva') {
                    throw ValidationException::withMessages(['estado' => 'La persona debe completar la activación mediante su invitación.']);
                }
                $estado = $activar ? ($usuario->activacion_pendiente ? 'pendiente' : 'activa') : 'inactiva';
                if ($anterior === $estado) {
                    return null;
                }
                $usuario->estado_cuenta = $estado;
                if ($activar) {
                    $usuario->saveOrFail();
                } else {
                    $this->invitaciones->invalidarBloqueada($responsable, $usuario, 'cuenta_suspendida');
                    $this->acceso->revocar($usuario);
                }

                return ['estado_anterior' => $anterior, 'estado_nuevo' => $estado, 'motivo' => $motivo];
            });
    }

    public function reenviarInvitacion(User $actor, int $id): void
    {
        $this->invitaciones->conEmision(fn () => $this->proteccion->protegerCambio($actor, $id, 'invitacion_reenviar',
            function (User $usuario, User $responsable): ?array {
                $this->invitaciones->reenviarBloqueada($responsable, $usuario);

                return null;
            }));
    }

    public function revocarInvitacion(User $actor, int $id): void
    {
        $this->proteccion->protegerCambio($actor, $id, 'invitacion_revocar', function (User $usuario, User $responsable): ?array {
            $this->invitaciones->revocarBloqueada($responsable, $usuario);

            return null;
        });
    }

    public function cambiarRolGlobal(User $actor, int $id, bool $asignar, ?string $motivo = null): void
    {
        $this->proteccion->protegerCambio($actor, $id, $asignar ? 'rol_global_asignar' : 'rol_global_revocar',
            function (User $usuario, User $responsable) use ($asignar, $motivo): ?array {
                $this->exigirCuentaDisponible($usuario);
                $rolId = Rol::query()->where('clave', Rol::SUPERADMINISTRADOR)->value('id');
                $asignacion = $usuario->asignacionesGlobales()->where('rol_id', $rolId)->lockForUpdate()->first();
                if ($asignar && ($usuario->estado_cuenta !== 'activa' || $usuario->activacion_pendiente)) {
                    throw ValidationException::withMessages(['usuario' => 'La cuenta debe estar activa para recibir el rol global.']);
                }
                if ($asignar === ($asignacion !== null && $asignacion->revocado_at === null)) {
                    return null;
                }
                $asignacion ??= $usuario->asignacionesGlobales()->make()->forceFill(['rol_id' => $rolId]);
                $asignacion->revocado_at = $asignar ? null : now();
                if ($asignar) {
                    $asignacion->asignado_por = $responsable->id;
                }
                $asignacion->saveOrFail();

                if (! $asignar) {
                    $this->invitaciones->invalidarBloqueada($responsable, $usuario, 'rol_global_revocado');
                }
                $this->acceso->revocar($usuario);
                Password::broker('users')->deleteToken($usuario);

                return ['rol' => Rol::SUPERADMINISTRADOR, 'asignacion_id' => $asignacion->id, 'motivo' => $motivo];
            });
    }

    private function exigirCuentaDisponible(User $usuario): void
    {
        if ($usuario->trashed()) {
            throw (new ModelNotFoundException)->setModel(User::class, [$usuario->id]);
        }
    }

    private function correoOcupado(): ValidationException
    {
        return ValidationException::withMessages(['correo' => 'El correo está asociado a otra cuenta.']);
    }
}
