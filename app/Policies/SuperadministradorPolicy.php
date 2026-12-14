<?php

namespace App\Policies;

use App\Models\Rol;
use App\Models\User;

final class SuperadministradorPolicy
{
    public function acceder(User $actor): bool
    {
        return $actor->exists && User::query()->whereKey($actor->getKey())
            ->useWritePdo()->where('estado_cuenta', 'activa')
            ->where('version_acceso', (int) $actor->version_acceso)
            ->whereHas('asignacionesGlobales', fn ($asignaciones) => $asignaciones->whereNull('revocado_at')
                ->whereHas('rol', fn ($roles) => $roles->where('clave', Rol::SUPERADMINISTRADOR)
                    ->whereNotNull('inicializado_global_at')))
            ->exists();
    }
}
