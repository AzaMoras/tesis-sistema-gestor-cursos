<?php

namespace App\Services;

use App\Models\Institucion;
use App\Models\User;
use Illuminate\Support\Collection;

final class PanelInstitucional
{
    public function __construct(
        private readonly AdministracionUsuariosService $usuarios,
        private readonly GestionOfertaService $oferta,
    ) {}

    public function contextos(User $usuario): Collection
    {
        if ($usuario->estado_cuenta !== 'activa') {
            return collect();
        }

        return Institucion::query()->where('estado', 'activa')->whereHas('usuarios', fn ($query) => $query->whereKey($usuario->id))
            ->orderBy('nombre')->get()->map(fn ($institucion) => $this->contexto($usuario, $institucion))
            ->filter(fn ($contexto) => $contexto['usuarios'] || $contexto['oferta']);
    }

    public function contexto(User $usuario, Institucion $institucion): array
    {
        $id = $institucion->id;
        $usuarios = $this->usuarios->tienePermisoAdministrativo($usuario, $id);
        $oferta = $this->oferta->puedeGestionar($usuario, $id);
        $esAdministrador = $usuarios || ($oferta && $usuario->rolesEnInstitucion($id)->where('roles.clave', 'administrador')->exists());

        return [
            'institucion' => $institucion,
            'rol' => $esAdministrador ? 'Administrador institucional' : 'Coordinador académico',
            'usuarios' => $usuarios,
            'alta' => $usuarios && $this->usuarios->altaPersonalDisponible(),
            'oferta' => $oferta,
            'inscripciones' => $oferta && $usuario->permisosEnInstitucion($id)->where('clave', 'inscripciones.gestionar')->exists(),
        ];
    }
}
