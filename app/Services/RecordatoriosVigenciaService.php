<?php

namespace App\Services;

use App\Models\Inscripcion;
use App\Notifications\AvisoAcademico;
use App\Services\Soporte\AutorizacionInstitucional;
use App\Services\Soporte\ReglasOperacion;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Ramsey\Uuid\Uuid;

final class RecordatoriosVigenciaService
{
    private const DIAS = [7, 3, 1];

    public function __construct(
        private readonly VigenciaAccesoService $vigencia,
        private readonly AutorizacionInstitucional $acceso,
        private readonly ReglasOperacion $reglas,
    ) {}

    public function procesar(): int
    {
        $ahora = CarbonImmutable::now('UTC');
        $candidatas = Inscripcion::query()
            ->where('estado', $this->reglas->estado('inscripcion.confirmada'))
            ->whereNull('fecha_cancelacion')
            ->where('fecha_inscripcion', '<=', $ahora)
            ->where('acceso_inicia_at', '<=', $ahora)
            ->where(function (Builder $consulta) use ($ahora) {
                foreach (self::DIAS as $dias) {
                    $consulta->orWhere(fn (Builder $q) => $q
                        ->where('acceso_vence_at', '>', $ahora->addDays($dias - 1))
                        ->where('acceso_vence_at', '<=', $ahora->addDays($dias)));
                }
            })
            ->with(['grupo.edicion.curso.categoria', 'participante.usuario']);

        $enviados = 0;
        $candidatas->chunkById(100, function (Collection $lote) use ($ahora, &$enviados) {
            // Evita bloquear de nuevo toda la oferta cada quince minutos por avisos ya persistidos.
            $porAviso = $lote->toBase()->keyBy(fn (Inscripcion $i) => $this->aviso($i, $ahora)?->id)->forget('');
            $existentes = DatabaseNotification::whereKey($porAviso->keys()->all())->pluck('id');
            foreach ($porAviso->except($existentes->all()) as $candidata) {
                if ($this->enviar($candidata)) {
                    $enviados++;
                }
            }
        });

        return $enviados;
    }

    private function enviar(Inscripcion $candidata): bool
    {
        $titular = $candidata->participante?->usuario;
        $institucion = $candidata->grupo?->edicion?->curso?->categoria?->institucion_id;
        if (! $institucion || $titular?->estado_cuenta !== 'activa') {
            return false;
        }

        return DB::transaction(function () use ($candidata, $titular, $institucion): bool {
            try {
                // Relee y bloquea la inscripción en el orden habitual de las operaciones académicas.
                $actual = $this->vigencia->exigirPuedeIniciar($titular, $institucion, $candidata->id);
                $usuario = $this->acceso->usuarioBloqueado($titular, $institucion);
                $perfil = $actual->participante()->sharedLock()->first();
                if ($perfil?->user_id !== $usuario->id
                    || ! $this->acceso->rolesBloqueados($usuario, $institucion)->contains('participante')) {
                    return false;
                }
            } catch (AuthorizationException|ModelNotFoundException|ValidationException) {
                return false;
            }

            $aviso = $this->aviso($actual, CarbonImmutable::now('UTC'));
            if (! $aviso || DatabaseNotification::whereKey($aviso->id)->exists()) {
                return false;
            }

            $usuario->notify($aviso);

            return true;
        }, 3);
    }

    private function aviso(Inscripcion $inscripcion, CarbonImmutable $ahora): ?AvisoAcademico
    {
        $vence = $inscripcion->acceso_vence_at?->utc();
        $curso = $inscripcion->grupo?->edicion?->curso?->titulo;
        if (! $vence || $curso === null) {
            return null;
        }

        // En UTC, el aviso de N días corresponde a (N-1, N] periodos de 24 horas restantes.
        foreach (self::DIAS as $dias) {
            if ($vence->gt($ahora->addDays($dias)) || $vence->lte($ahora->addDays($dias - 1))) {
                continue;
            }

            $plazo = $dias === 1 ? '1 día' : "$dias días";
            $mensaje = "Tu acceso a «{$curso}» vence en {$plazo} o menos, el ".$vence->format('d/m/Y H:i:s').' UTC.';
            $aviso = new AvisoAcademico($mensaje, $inscripcion->id);
            // La clave primaria de notifications protege también ante ejecuciones simultáneas.
            $clave = "urn:aula-verde:vigencia:{$inscripcion->id}:{$vence->timestamp}:{$dias}";
            $aviso->id = Uuid::uuid5(Uuid::NAMESPACE_URL, $clave)->toString();

            return $aviso;
        }

        return null;
    }
}
