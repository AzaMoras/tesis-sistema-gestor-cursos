<?php

namespace App\Services;

use App\Models\Grupo;
use App\Models\ListaEspera;
use App\Models\User;
use App\Services\Soporte\AuditoriaService;
use App\Services\Soporte\AutorizacionInstitucional;
use App\Services\Soporte\DecisionOperacionPendiente;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class ListaEsperaService
{
    public function __construct(
        private readonly InscripcionService $inscripciones,
        private readonly AutorizacionInstitucional $acceso,
        private readonly AuditoriaService $auditoria,
        private readonly CatalogoCursosService $catalogo,
    ) {}

    public function solicitar(User $actor, int $cursoId, int $grupoId): ListaEspera
    {
        abort_unless(config('operacion.lista_espera') === true, 404);

        $solicitud = DB::transaction(function () use ($actor, $cursoId, $grupoId): ?ListaEspera {
            $curso = $this->catalogo->cursos()->findOrFail($cursoId);
            $grupo = $this->acceso->grupo($curso->institucion_id, $grupoId, true);
            abort_unless((int) $grupo->edicion->curso_id === $cursoId, 404);
            $this->inscripciones->comprobarGrupoParaEspera($grupo);
            $participante = $this->inscripciones->comprobarAspiranteEnEspera($actor, $grupo);
            if ($previa = $grupo->listaEspera()->where('participante_id', $participante->id)->lockForUpdate()->first()) {
                return $previa;
            }
            $this->procesar($grupo);
            if ($this->inscripciones->ocupacionConOfertas($grupo) < $grupo->cupo_maximo) {
                return null;
            }
            $posicion = (int) $grupo->listaEspera()->orderByDesc('posicion')->lockForUpdate()->value('posicion') + 1;
            $solicitud = ListaEspera::forceCreate([
                'grupo_id' => $grupo->id, 'participante_id' => $participante->id,
                'posicion' => $posicion, 'estado' => ListaEspera::ESPERANDO, 'fecha_solicitud' => now(),
            ]);
            $this->auditoria->registrar($actor, $curso->institucion_id, 'lista_espera.solicitar', $solicitud, ['posicion' => $posicion]);

            return $solicitud;
        }, 3);

        return $solicitud ?? throw ValidationException::withMessages(['espera' => 'Hay cupo. Puedes solicitar tu inscripción directamente.']);
    }

    public function decidir(User $actor, int $id, bool $aceptar): string
    {
        return DB::transaction(function () use ($actor, $id, $aceptar): string {
            // Mismo orden que la inscripción pública. Los procesos automáticos nunca bloquean al usuario.
            User::whereKey($actor->id)->lockForUpdate()->firstOrFail();
            $participante = $this->inscripciones->perfilParticipante($actor);
            $referencia = ListaEspera::where('participante_id', $participante->id)->with('grupo.edicion.curso')->findOrFail($id);
            $curso = $referencia->grupo?->edicion?->curso;
            abort_unless($curso, 404);
            $grupo = $this->acceso->grupo($curso->institucion_id, $referencia->grupo_id, true);
            $this->procesar($grupo);
            $solicitud = $grupo->listaEspera()->where('participante_id', $participante->id)->lockForUpdate()->findOrFail($id);
            if ($solicitud->estado !== ListaEspera::OFRECIDA || ! $solicitud->oferta_vence_at?->isFuture()) {
                return $solicitud->estado;
            }
            $this->inscripciones->comprobarAspiranteEnEspera($actor, $grupo);
            $solicitud->forceFill(['estado' => $aceptar ? ListaEspera::ACEPTADA : ListaEspera::RECHAZADA])->save();
            if ($aceptar) {
                if ($grupo->edicion->precio == 0) {
                    $this->inscripciones->inscribirGratuita($actor, $curso->id, $grupo->id);
                } else {
                    $this->inscripciones->reservarPagoSimulado($actor, $curso->id, $grupo->id);
                }
            }
            $this->auditoria->registrar($actor, $curso->institucion_id, 'lista_espera.'.$solicitud->estado, $solicitud);
            $this->procesar($grupo);

            return $solicitud->estado;
        }, 3);
    }

    /** Se invoca manteniendo el bloqueo compartido por inscripciones, cancelaciones y pagos. */
    public function procesar(Grupo $grupo, bool $ofrecer = true): void
    {
        $institucion = $grupo->edicion->curso->institucion_id;
        foreach ($grupo->listaEspera()->where('estado', ListaEspera::OFRECIDA)->where('oferta_vence_at', '<=', now())
            ->lockForUpdate()->get() as $vencida) {
            $vencida->forceFill(['estado' => ListaEspera::VENCIDA])->save();
            $this->auditoria->registrar(null, $institucion, 'lista_espera.vencida', $vencida);
        }
        if ($this->inscripciones->plazoConcluido($grupo)) {
            foreach ($grupo->listaEspera()->where('estado', ListaEspera::ESPERANDO)->lockForUpdate()->get() as $solicitud) {
                $solicitud->forceFill(['estado' => ListaEspera::VENCIDA])->save();
                $this->auditoria->registrar(null, $institucion, 'lista_espera.vencida', $solicitud, [
                    'motivo' => 'plazo_inscripcion_concluido',
                ]);
            }

            return;
        }
        if (! $ofrecer || config('operacion.lista_espera') !== true) {
            return;
        }
        try {
            $this->acceso->institucion($institucion);
            $this->inscripciones->comprobarGrupoParaEspera($grupo);
        } catch (ValidationException|DecisionOperacionPendiente|ModelNotFoundException) {
            return;
        }
        $lugares = $grupo->cupo_maximo - $this->inscripciones->ocupacionConOfertas($grupo);
        if ($lugares <= 0) {
            return;
        }
        foreach ($grupo->listaEspera()->where('estado', ListaEspera::ESPERANDO)
            ->with('participante.usuario')->orderBy('posicion')->lockForUpdate()->get() as $solicitud) {
            $actor = $solicitud->participante?->usuario;
            try {
                if (! $actor) {
                    throw new AuthorizationException;
                }
                $this->inscripciones->comprobarAspiranteEnEspera($actor, $grupo);
            } catch (AuthorizationException|ValidationException) {
                $solicitud->forceFill(['estado' => ListaEspera::NO_ELEGIBLE])->save();
                $this->auditoria->registrar(null, $institucion, 'lista_espera.no_elegible', $solicitud);

                continue;
            } catch (DecisionOperacionPendiente) {
                return;
            }
            $solicitud->forceFill([
                'estado' => ListaEspera::OFRECIDA, 'oferta_enviada_at' => now(),
                'oferta_vence_at' => now()->addHours(config('operacion.horas_oferta_espera')),
            ])->save();
            $this->auditoria->registrar(null, $institucion, 'lista_espera.ofrecida', $solicitud);
            if (--$lugares === 0) {
                return;
            }
        }
    }

    public function procesarPendientes(): void
    {
        Grupo::query()->whereHas('listaEspera', fn ($q) => $q->whereIn('estado', [ListaEspera::ESPERANDO, ListaEspera::OFRECIDA]))
            ->with('edicion.curso')->eachById(function (Grupo $referencia): void {
                $curso = $referencia->edicion?->curso;
                if ($curso) {
                    try {
                        DB::transaction(fn () => $this->procesar(
                            $this->acceso->grupo($curso->institucion_id, $referencia->id, true),
                        ), 3);
                    } catch (ModelNotFoundException|AuthorizationException) {
                        // El grupo dejó de estar disponible antes de adquirir el bloqueo.
                    }
                }
            });
    }
}
