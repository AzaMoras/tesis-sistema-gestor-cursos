<?php

namespace App\Services;

use App\Models\Institucion;
use App\Models\Instructor;
use App\Models\Sesion;
use App\Models\User;
use App\Services\Soporte\AutorizacionInstitucional;
use Illuminate\Support\Collection;

final class AgendaInstructorService
{
    public function __construct(
        private AutorizacionInstitucional $acceso,
        private GestionOfertaService $oferta,
    ) {}

    public function instituciones(User $actor): Collection
    {
        if ($actor->estado_cuenta !== 'activa' || ! $this->perfilValidado($actor)) {
            return collect();
        }

        return Institucion::query()->where('estado', 'activa')
            ->whereIn('id', $actor->roles()->where('roles.clave', 'instructor')->pluck('usuario_rol.institucion_id'))
            ->orderBy('nombre')->orderBy('id')->get(['id', 'nombre']);
    }

    public function consultar(User $actor, int $institucion, array $filtros): array
    {
        $usuario = $this->acceso->usuario($actor, $institucion);
        $this->acceso->exigirRol($usuario, $institucion, 'instructor');
        $instructor = $this->perfilValidado($usuario);
        abort_unless($instructor, 403, 'Se requiere un perfil de instructor validado.');

        $asignados = $instructor->grupos()->wherePivot('fecha_asignacion', '<=', now()->utc())->select('grupos.id');
        $grupos = $this->oferta->consulta('grupos', $institucion)
            ->whereIn('grupos.id', $asignados->getQuery())
            ->whereHas('edicion', fn ($edicion) => $edicion->where('modalidad', 'acompanada'));

        $sesiones = Sesion::query()->enAgenda()->where('instructor_id', $instructor->id)
            ->whereIn('grupo_id', (clone $grupos)->select('grupos.id'))
            ->with('grupo.edicion.curso')
            ->when($filtros['q'] ?? null, fn ($consulta, $texto) => $consulta->where('titulo', 'like', '%'.$texto.'%'))
            ->when($filtros['estado'] ?? null, fn ($consulta, $estado) => $consulta->where('estado', $estado))
            ->orderByDesc('inicio_at')->orderByDesc('id')->paginate(15, ['*'], 'pagina_sesiones')
            ->appends($filtros)->fragment('sesiones-virtuales');

        $grupos = $grupos->orderBy('codigo')->orderBy('id')->paginate(10, ['*'], 'pagina_grupos')
            ->appends($filtros)->fragment('grupos-asignados');

        return compact('grupos', 'sesiones');
    }

    private function perfilValidado(User $usuario): ?Instructor
    {
        return $usuario->instructor()->where('estado_validacion', Instructor::ESTADO_VALIDADO)->first();
    }
}
