<?php

namespace App\Services;

use App\Models\Actividad;
use App\Models\Curso;
use App\Models\Inscripcion;
use App\Models\Institucion;
use App\Models\ListaEspera;
use App\Models\User;
use App\Services\Soporte\AutorizacionInstitucional;
use App\Services\Soporte\ReglasOperacion;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

final class ReportesInstitucionales
{
    public const PERMISO = 'reportes.consultar';

    public function __construct(
        private readonly AutorizacionInstitucional $acceso,
        private readonly ReglasOperacion $reglas,
    ) {}

    public function autorizar(User $actor, ?Institucion $institucion): void
    {
        if ($institucion) {
            $this->acceso->usuario($actor, $institucion->id, self::PERMISO);
        } else {
            Gate::forUser($actor)->authorize('superadministracion.acceder');
        }
    }

    public function cursos(?int $institucion)
    {
        return Curso::query()->when($institucion, fn ($q) => $q->deInstitucion($institucion))
            ->orderBy('titulo')->get(['id', 'titulo']);
    }

    public function inscripciones(?int $institucion, array $filtros): Builder
    {
        $consulta = $this->grupos($institucion, $filtros)->join('inscripciones as i', 'i.grupo_id', '=', 'g.id')
            ->when($filtros['estado'] ?? null, fn (Builder $q, string $estado) => $q->where('i.estado', $estado));
        $this->periodo($consulta, $filtros, 'i.created_at');

        return $consulta->select(['g.id as grupo_id', 'c.titulo as curso', 'g.codigo as grupo', 'i.estado'])
            ->selectRaw('COUNT(i.id) AS total')->groupBy('g.id', 'c.titulo', 'g.codigo', 'i.estado')
            ->orderBy('c.titulo')->orderBy('g.id')->orderBy('i.estado');
    }

    public function ocupacion(?int $institucion, array $filtros): Builder
    {
        $ocupadas = Inscripcion::query()
            ->ocupanCupo($this->reglas->estado('inscripcion.pendiente_pago'), $this->reglas->estado('inscripcion.cancelada'), now())
            ->selectRaw('grupo_id, COUNT(id) AS lugares')->groupBy('grupo_id');
        $ofrecidas = ListaEspera::query()->ofertasVigentes(now())
            ->selectRaw('grupo_id, COUNT(id) AS lugares')->groupBy('grupo_id');
        $ocupacion = '(COALESCE(o.lugares, 0) + COALESCE(w.lugares, 0))';

        return $this->grupos($institucion, $filtros)
            ->leftJoinSub($ocupadas, 'o', 'o.grupo_id', '=', 'g.id')
            ->leftJoinSub($ofrecidas, 'w', 'w.grupo_id', '=', 'g.id')
            ->select(['g.id as grupo_id', 'c.titulo as curso', 'g.codigo as grupo', 'g.estado', 'g.cupo_maximo'])
            ->selectRaw("$ocupacion AS ocupados")
            // Solo un grupo abierto ofrece lugares. Los demás conservan sus ocupados.
            ->selectRaw("CASE WHEN g.cupo_maximo IS NULL THEN NULL WHEN g.estado <> ? OR g.cupo_maximo < $ocupacion
                THEN 0 ELSE g.cupo_maximo - $ocupacion END AS disponibles", [config('operacion.publicacion.grupos')])
            ->orderBy('c.titulo')->orderBy('g.id');
    }

    public function pagos(?int $institucion, array $filtros): Builder
    {
        $consulta = $this->grupos($institucion, $filtros)->join('inscripciones as i', 'i.grupo_id', '=', 'g.id')
            ->join('pagos as p', 'p.inscripcion_id', '=', 'i.id')
            ->when($filtros['estado'] ?? null, fn (Builder $q, string $estado) => $q->where('i.estado', $estado));
        $this->periodo($consulta, $filtros, 'p.created_at');

        return $consulta->select('p.estado', 'p.moneda')->selectRaw('COUNT(p.id) AS total, SUM(p.monto) AS importe')
            ->groupBy('p.estado', 'p.moneda')->orderBy('p.estado')->orderBy('p.moneda');
    }

    public function avance(?int $institucion, array $filtros): Builder
    {
        $consulta = $this->grupos($institucion, $filtros)->join('inscripciones as i', 'i.grupo_id', '=', 'g.id')
            ->leftJoin('entregas as en', 'en.inscripcion_id', '=', 'i.id')
            ->leftJoinSub(Actividad::consultaConCurso(), 'a', fn ($join) => $join->on('a.id', '=', 'en.actividad_id')->on('a.curso_resuelto_id', '=', 'c.id')
                ->whereNull('a.deleted_at')->where(fn ($q) => $q->whereNull('a.grupo_id')->orWhereColumn('a.grupo_id', 'g.id')))
            ->leftJoin('evaluaciones as ev', 'ev.entrega_id', '=', 'en.id')
            ->leftJoin('constancias as co', 'co.inscripcion_id', '=', 'i.id')
            ->when($filtros['estado'] ?? null, fn (Builder $q, string $estado) => $q->where('i.estado', $estado));
        $this->periodo($consulta, $filtros, 'i.created_at');

        return $consulta->select('c.id as curso_id', 'c.titulo as curso')
            ->selectRaw("COUNT(DISTINCT i.participante_id) AS participantes,
                COUNT(DISTINCT CASE WHEN a.id IS NOT NULL AND en.estado = 'enviada' THEN en.id END) AS entregas,
                COUNT(DISTINCT CASE WHEN a.id IS NOT NULL THEN ev.id END) AS evaluaciones,
                COUNT(DISTINCT CASE WHEN co.estado = 'emitida' THEN co.id END) AS constancias")
            ->groupBy('c.id', 'c.titulo')->orderBy('c.titulo')->orderBy('c.id');
    }

    public function oferta(?int $institucion, array $filtros): Builder
    {
        return $this->ediciones($institucion, $filtros)
            ->leftJoin('grupos as g', fn ($join) => $join->on('g.edicion_id', '=', 'e.id')->whereNull('g.deleted_at'))
            ->select(['n.nombre as institucion', 'e.modalidad', 'e.estado'])
            ->selectRaw('COUNT(DISTINCT c.id) AS cursos, COUNT(DISTINCT e.id) AS ediciones, COUNT(g.id) AS grupos')
            ->groupBy('n.id', 'n.nombre', 'e.modalidad', 'e.estado')->orderBy('n.nombre')->orderBy('e.modalidad')->orderBy('e.estado');
    }

    private function grupos(?int $institucion, array $filtros): Builder
    {
        return $this->ediciones($institucion, $filtros)->join('grupos as g', 'g.edicion_id', '=', 'e.id')->whereNull('g.deleted_at');
    }

    private function ediciones(?int $institucion, array $filtros): Builder
    {
        return DB::table('ediciones as e')->join('cursos as c', 'c.id', '=', 'e.curso_id')
            ->join('categorias_curso as cc', 'cc.id', '=', 'c.categoria_id')
            ->join('instituciones as n', 'n.id', '=', 'cc.institucion_id')
            ->whereNull('n.deleted_at')->whereNull('c.deleted_at')->whereNull('e.deleted_at')
            ->when($institucion, fn (Builder $q, int $id) => $q->where('n.id', $id))
            ->when($filtros['curso'] ?? null, fn (Builder $q, int $id) => $q->where('c.id', $id))
            ->when($filtros['modalidad'] ?? null, fn (Builder $q, string $modalidad) => $q->where('e.modalidad', $modalidad));
    }

    private function periodo(Builder $consulta, array $filtros, string $campo): void
    {
        $consulta->when($filtros['desde'] ?? null, fn (Builder $q, string $desde) => $q->where($campo, '>=', $desde.' 00:00:00'))
            ->when($filtros['hasta'] ?? null, fn (Builder $q, string $hasta) => $q->where($campo, '<', \Illuminate\Support\Carbon::parse($hasta)->addDay()->toDateString().' 00:00:00'));
    }
}
