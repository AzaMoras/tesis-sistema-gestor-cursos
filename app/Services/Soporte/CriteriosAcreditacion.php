<?php

namespace App\Services\Soporte;

use App\Models\Entrega;
use App\Models\Inscripcion;
use App\Services\VigenciaAccesoService;
use Illuminate\Support\Collection;

final class CriteriosAcreditacion
{
    public function __construct(private readonly VigenciaAccesoService $vigencia) {}

    public function resultadoModulo(Collection $actividades, Collection $resultados, Inscripcion $inscripcion, ?string $minimo): array
    {
        $finales = $actividades->where('tipo', 'final');
        $final = $finales->count() === 1 ? $finales->first() : null;
        $calificacion = $final ? $this->mejorCalificacion($resultados->get($final->id, collect()), $inscripcion) : null;
        $obligatorias = $actividades->filter(fn ($actividad) => $actividad->tipo !== 'final' && $actividad->esObligatoria());
        $acreditado = $minimo !== null && $calificacion !== null && $calificacion >= $minimo
            && $obligatorias->every(function ($actividad) use ($resultados, $inscripcion, $minimo): bool {
                $mejor = $this->mejorCalificacion($resultados->get($actividad->id, collect()), $inscripcion);

                return $mejor !== null && $mejor >= $minimo;
            });

        return compact('calificacion', 'acreditado');
    }

    public function mejorCalificacion(Collection $entregas, Inscripcion $inscripcion): ?float
    {
        $mejor = $this->mejorEntrega($entregas, $inscripcion);

        return $mejor ? (float) $mejor->evaluacion->calificacion : null;
    }

    public function mejorEntrega(Collection $entregas, Inscripcion $inscripcion): ?Entrega
    {
        return $entregas->filter(fn ($entrega) => $entrega->numero_intento > 0 && $inscripcion->fecha_inscripcion
            && $entrega->fecha_entrega->gte($inscripcion->fecha_inscripcion) && $entrega->evaluacion
            && $entrega->evaluacion->fecha_evaluacion->gte($entrega->fecha_entrega)
            && $entrega->evaluacion->fecha_evaluacion->lte(now())
            && $entrega->evaluacion->calificacion >= 0 && $entrega->evaluacion->calificacion <= 100)
            ->sortByDesc('evaluacion.calificacion', SORT_NUMERIC)->first();
    }

    public function porcentajeAsistencia(Inscripcion $inscripcion, int $institucion, bool $bloquear = false): ?float
    {
        $sesiones = $inscripcion->grupo->sesiones()->where('estado', 'realizada')->where('fin_at', '<=', now())
            ->when($bloquear, fn ($consulta) => $consulta->sharedLock())->get()
            ->filter(fn ($sesion) => $this->vigencia->eraElegible($inscripcion, $institucion, $sesion->inicio_at));
        if ($sesiones->isEmpty()) {
            return null;
        }

        $asistencias = $inscripcion->asistencias()->whereIn('sesion_id', $sesiones->modelKeys())
            ->where('estado', 'presente')->where('fecha_registro', '<=', now());
        $presentes = $bloquear ? $asistencias->sharedLock()->get(['id'])->count() : $asistencias->count();

        return 100 * $presentes / $sesiones->count();
    }
}
