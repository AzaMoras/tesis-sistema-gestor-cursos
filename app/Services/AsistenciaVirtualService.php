<?php

namespace App\Services;

use App\Models\Asistencia;
use App\Models\User;
use App\Services\Soporte\AuditoriaService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class AsistenciaVirtualService
{
    public const ESTADOS = ['presente', 'ausente', 'justificada'];

    public function __construct(
        private SesionVirtualService $sesiones,
        private VigenciaAccesoService $vigencia,
        private AuditoriaService $auditoria,
    ) {}

    public function guardar(User $actor, int $institucion, int $grupoId, int $sesionId, int $inscripcionId, string $estado, ?string $motivo, bool $corregir): void
    {
        DB::transaction(function () use ($actor, $institucion, $grupoId, $sesionId, $inscripcionId, $estado, $motivo, $corregir): void {
            $contexto = $this->sesiones->contexto($actor, $institucion, $grupoId, true);
            $referencia = $this->sesiones->sesionVisible($contexto, $sesionId);
            if (! $this->sesiones->puedeRegistrar($contexto, $referencia)) {
                throw new AuthorizationException('No puedes registrar asistencia en esta sesión.');
            }
            $grupo = $contexto['grupo'];
            $sesion = $grupo->sesiones()->lockForUpdate()->findOrFail($sesionId);
            if (! $this->sesiones->puedeRegistrar($contexto, $sesion)) {
                throw new AuthorizationException('No puedes registrar asistencia en esta sesión.');
            }
            if (! in_array($sesion->estado, ['programada', 'realizada'], true)
                || $sesion->inicio_at->gt(now()->utc()) || $sesion->fin_at->lte($sesion->inicio_at)) {
                $this->rechazar('La asistencia requiere una sesión iniciada y no cancelada.');
            }

            $inscripcion = $grupo->inscripciones()->lockForUpdate()->findOrFail($inscripcionId)->setRelation('grupo', $grupo);
            $asistencia = $sesion->asistencias()->where('inscripcion_id', $inscripcionId)->lockForUpdate()->first();
            $anterior = $asistencia?->estado;
            if (! $corregir && $asistencia) {
                $this->rechazar('Esta inscripción ya tiene asistencia registrada.');
            }
            if ($corregir && (! $asistencia || $motivo === null || trim($motivo) === '')) {
                $this->rechazar('La corrección requiere un registro existente y un motivo.', 'motivo');
            }
            if (! $this->vigencia->eraElegible($inscripcion, $institucion, $sesion->inicio_at)) {
                $this->rechazar('La inscripción no era elegible al inicio de la sesión o faltan datos históricos.');
            }
            if ($anterior === $estado) {
                $this->rechazar('Selecciona un estado diferente para corregir la asistencia.', 'estado');
            }

            $asistencia ??= (new Asistencia)->forceFill([
                'sesion_id' => $sesionId, 'inscripcion_id' => $inscripcionId,
                'registrado_por' => $actor->id, 'fecha_registro' => now()->utc(),
            ]);
            $asistencia->estado = $estado;
            $asistencia->save();
            $this->auditoria->registrar($actor, $institucion, $anterior === null ? 'asistencias.registrar' : 'asistencias.corregir', $asistencia, [
                'sesion_id' => $sesionId, 'inscripcion_id' => $inscripcionId,
                'anterior' => $anterior, 'nuevo' => $estado, 'motivo' => $motivo,
            ]);
        }, 3);
    }

    private function rechazar(string $mensaje, string $campo = 'inscripcion_id'): never
    {
        throw ValidationException::withMessages([$campo => $mensaje]);
    }
}
