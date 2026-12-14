<?php

namespace App\Services\Soporte;

use App\Models\User;
use Illuminate\Support\Str;
use LogicException;

final class RevocacionAcceso
{
    public const VERSION_SESION = 'auth.version_acceso';

    /** El llamador mantiene bloqueada la fila del usuario en la transacción. */
    public function revocar(User $usuario): void
    {
        $conexion = $usuario->getConnection();
        if ($conexion->transactionLevel() === 0) {
            throw new LogicException('La revocación requiere una transacción.');
        }
        if (config('session.driver') === 'database'
            && (config('session.connection') ?? $conexion->getName()) !== $conexion->getName()) {
            throw new LogicException('Las sesiones de base de datos deben compartir la conexión de usuarios.');
        }

        $usuario->version_acceso = (int) $usuario->version_acceso + 1;
        $usuario->setRememberToken(Str::random(60));
        $usuario->saveOrFail();

        if (config('session.driver') === 'database') {
            $conexion->table(config('session.table'))->where('user_id', $usuario->id)->delete();
        }
    }
}
