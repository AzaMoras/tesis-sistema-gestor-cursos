<?php

namespace App\Services;

use App\Models\Inscripcion;
use App\Models\Pago;
use App\Models\User;
use App\Services\Soporte\AutorizacionInstitucional;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

final class PagoSimuladoService
{
    public const METODO = 'simulado';

    public function __construct(
        private readonly PagoService $pagos,
        private readonly InscripcionService $inscripciones,
        private readonly AutorizacionInstitucional $acceso,
    ) {}

    public function inscripcionPropia(User $actor, int $id): Inscripcion
    {
        $participante = $this->inscripciones->perfilParticipante($actor);
        $referencia = Inscripcion::where('participante_id', $participante->id)
            ->with('grupo.edicion.curso')->findOrFail($id);
        $institucion = $referencia->grupo?->edicion?->curso?->institucion_id;
        abort_unless($institucion && $referencia->precio_acordado > 0, 404);
        $this->acceso->usuario($actor, $institucion);
        $this->acceso->exigirRol($actor, $institucion, 'participante');

        return $this->acceso->inscripcion($institucion, $id);
    }

    public function registrar(User $actor, int $id, string $referencia): Pago
    {
        return DB::transaction(function () use ($actor, $id, $referencia): Pago {
            $propia = $this->inscripcionPropia($actor, $id);
            $institucion = $propia->grupo->edicion->curso->institucion_id;
            $bloqueada = $this->acceso->inscripcion($institucion, $id, true);
            $activo = $bloqueada->pagos()->where('metodo', self::METODO)
                ->whereIn('estado', ['pendiente', 'verificado'])->lockForUpdate()->first();
            if ($activo) {
                return $activo;
            }

            return $this->pagos->registrar($actor, $institucion, $id, $referencia, [
                'metodo' => self::METODO, 'monto' => $bloqueada->precio_acordado,
            ]);
        }, 3);
    }

    public function consulta(User $actor, int $institucion): Builder
    {
        $this->acceso->usuario($actor, $institucion, 'pagos.verificar');

        return Pago::query()->where('metodo', self::METODO)
            ->whereHas('inscripcion.grupo.edicion.curso', fn (Builder $q) => $q->where('institucion_id', $institucion));
    }

    public function revisar(User $actor, int $institucion, int $id, bool $aprobar, string $motivo): void
    {
        DB::transaction(function () use ($actor, $institucion, $id, $aprobar, $motivo): void {
            $pago = $this->consulta($actor, $institucion)->findOrFail($id);
            if (! $aprobar) {
                $this->pagos->rechazar($actor, $institucion, $id, $motivo);

                return;
            }
            $this->pagos->verificarManual($actor, $institucion, $id, now(), $motivo);
            $this->inscripciones->confirmarConPagosVerificados($actor, $institucion, $pago->inscripcion_id);
        }, 3);
    }
}
