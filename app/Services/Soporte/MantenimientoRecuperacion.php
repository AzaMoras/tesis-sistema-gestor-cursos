<?php

namespace App\Services\Soporte;

use App\Jobs\EnviarInvitacionCuenta;
use App\Jobs\EnviarRecuperacion;
use App\Jobs\PrepararRecuperacion;
use Illuminate\Database\Query\Builder;
use Illuminate\Queue\Queue;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Password;

final class MantenimientoRecuperacion
{
    private const TRABAJOS = [PrepararRecuperacion::class, EnviarRecuperacion::class, EnviarInvitacionCuenta::class];

    public static function registrarMetadatos(): void
    {
        Queue::createPayloadUsing(static function ($conexion, $cola, array $payload): array {
            $trabajo = $payload['data']['command'] ?? null;
            if ($conexion === 'mail' && $cola === 'mail' && $trabajo instanceof EnviarInvitacionCuenta) {
                return ['invitacion_caduca' => $trabajo->caduca];
            }

            return $conexion === 'mail' && $cola === 'mail'
                && ($trabajo instanceof PrepararRecuperacion || $trabajo instanceof EnviarRecuperacion)
                    ? ['recuperacion_caduca' => $trabajo->caduca]
                    : [];
        });
    }

    public function __construct(private readonly CuotasRecuperacion $cuotas) {}

    /** @return array{cuotas: int, pendientes: int, fallidos: int}|false */
    public function limpiar(): array|false
    {
        return Cache::store('database')->lock('recuperacion:mantenimiento', 900)->get(function (): array {
            Password::broker('users')->getRepository()->deleteExpired();

            return [
                'cuotas' => $this->cuotas->limpiarVencidas(),
                'pendientes' => $this->limpiarPendientes(),
                'fallidos' => $this->limpiarFallidos(),
            ];
        });
    }

    private function limpiarPendientes(): int
    {
        $ahora = now()->timestamp;
        $pendientes = DB::connection(config('queue.connections.mail.connection'))
            ->table(config('queue.connections.mail.table'))->where('queue', 'mail')
            ->whereNull('reserved_at')->where('created_at', '<=', $ahora);

        return $this->eliminar($pendientes, static function (array $payload) use ($ahora): bool {
            $caduca = $payload['recuperacion_caduca'] ?? $payload['invitacion_caduca'] ?? null;

            return is_int($caduca) && $caduca <= $ahora;
        });
    }

    private function limpiarFallidos(): int
    {
        if (! in_array(config('queue.failed.driver'), ['database', 'database-uuids'], true)) {
            return 0;
        }

        $corte = now()->subDays(max(1, config('recuperacion.retencion_fallidos_dias')));
        $fallidos = DB::connection(config('queue.failed.database'))->table(config('queue.failed.table'))
            ->where('connection', 'mail')->where('queue', 'mail')->where('failed_at', '<', $corte);

        return $this->eliminar($fallidos, static fn (): bool => true);
    }

    private function eliminar(Builder $consulta, callable $corresponde): int
    {
        $eliminados = 0;
        (clone $consulta)->select(['id', 'payload'])->chunkById(100, function (Collection $filas) use ($consulta, $corresponde, &$eliminados): void {
            $ids = [];
            foreach ($filas as $fila) {
                $payload = json_decode($fila->payload, true);
                if (in_array($payload['data']['commandName'] ?? null, self::TRABAJOS, true) && $corresponde($payload)) {
                    $ids[] = $fila->id;
                }
            }

            if ($ids !== []) {
                $eliminados += (clone $consulta)->whereIn('id', $ids)->delete();
            }
        });

        return $eliminados;
    }
}
