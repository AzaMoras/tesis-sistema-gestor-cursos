<?php

namespace App\Services;

use App\Models\Grupo;
use App\Models\Instructor;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;

final class ConsultaInstructoresGrupoService
{
    /** Recibe el grupo ya resuelto por la consulta institucional de oferta. */
    public function consultar(Grupo $grupo, ?string $nombre, bool $asignados, ?int $sustituir = null): LengthAwarePaginator
    {
        $institucion = $grupo->edicion->curso->institucion_id;
        $perteneceAlGrupo = fn (Builder $consulta) => $consulta->whereKey($grupo->getKey());

        return Instructor::query()
            ->with('usuario:id,name')
            ->whereHas('usuario', function (Builder $usuario) use ($institucion, $nombre, $asignados): void {
                $usuario->whereHas('roles', fn (Builder $rol) => $rol
                    ->where('roles.clave', 'instructor')
                    ->where('usuario_rol.institucion_id', $institucion))
                    ->when($nombre, fn (Builder $consulta) => $consulta->where('name', 'like', '%'.$nombre.'%'));

                if (! $asignados) {
                    $usuario->where('estado_cuenta', 'activa');
                }
            })
            ->when($asignados,
                fn (Builder $consulta) => $consulta->whereHas('grupos', $perteneceAlGrupo),
                fn (Builder $consulta) => $consulta->where('estado_validacion', Instructor::ESTADO_VALIDADO)
                    ->whereDoesntHave('grupos', $perteneceAlGrupo))
            ->when($asignados, fn (Builder $consulta) => $consulta
                ->with(['grupos' => fn ($grupos) => $grupos->whereKey($grupo->id)]))
            ->orderBy('instructores.id')
            ->paginate(15, ['instructores.id', 'user_id', 'especialidad'], 'pagina_instructores')
            ->appends(array_filter(['nombre_instructor' => $nombre, 'instructores' => $asignados ? 'asignados' : null, 'sustituir' => $sustituir]))
            ->fragment('instructores-grupo');
    }

    public function historial(Grupo $grupo, ?string $nombre): LengthAwarePaginator
    {
        return $grupo->periodosInstructor()->with(['instructor.usuario', 'finalizador'])
            ->when($nombre, fn (Builder $consulta) => $consulta->whereHas('instructor.usuario',
                fn (Builder $usuario) => $usuario->where('name', 'like', '%'.$nombre.'%')))
            ->latest('fecha_asignacion')->orderByDesc('id')
            ->paginate(15, ['*'], 'pagina_instructores')
            ->appends(array_filter(['nombre_instructor' => $nombre, 'instructores' => 'historial']))
            ->fragment('instructores-grupo');
    }
}
