<?php

namespace App\Services\Soporte;

use Closure;
use Illuminate\Support\Facades\DB;

final class CuotasRecuperacion
{
    /** @param  array<string, array{int, int}>  $limites  Máximo y duración en segundos por clave. */
    public function reservar(array $limites): bool
    {
        $this->limpiarVencidas();
        ksort($limites);

        return DB::transaction(function () use ($limites): bool {
            $ahora = now()->timestamp;
            $actualizaciones = [];
            foreach ($limites as $ambito => [$maximo, $duracion]) {
                [$clave, $intentos] = $this->obtener($ambito, $ahora, $duracion);
                if (count($intentos) >= $maximo) {
                    return false;
                }

                $actualizaciones[] = [$clave, [...$intentos, $ahora], $ahora + $duracion];
            }

            foreach ($actualizaciones as [$clave, $intentos, $vence]) {
                $this->actualizar($clave, $intentos, $vence);
            }

            return true;
        }, 3);
    }

    public function limitarFallos(#[\SensitiveParameter] string $correo, Closure $intentar): bool
    {
        return DB::transaction(function () use ($correo, $intentar): bool {
            $ahora = now()->timestamp;
            [$clave, $intentos] = $this->obtener('fallos-correo:'.$correo, $ahora, 900);
            if (count($intentos) >= config('recuperacion.fallos_correo')) {
                return false;
            }
            if ($intentar()) {
                return true;
            }

            $this->actualizar($clave, [...$intentos, $ahora], $ahora + 900);

            return false;
        }, 3);
    }

    public function conColaBloqueada(Closure $operacion): mixed
    {
        return DB::transaction(function () use ($operacion): mixed {
            $this->obtener('cola', now()->timestamp, null);

            return $operacion();
        }, 3);
    }

    /** @return array{string, list<int>} */
    private function obtener(#[\SensitiveParameter] string $ambito, int $ahora, ?int $duracion): array
    {
        $clave = hash_hmac('sha256', 'recuperacion:'.$ambito, config('app.key'));
        // El upsert adquiere un bloqueo exclusivo incluso si la fila ya existe.
        DB::table('cuotas_recuperacion')->upsert([[
            'clave' => $clave,
            'intentos' => '[]',
            'vence' => $duracion === null ? null : $ahora + $duracion,
        ]], ['clave'], ['clave']);
        $fila = DB::table('cuotas_recuperacion')->where('clave', $clave)->lockForUpdate()->first();
        $intentos = $duracion === null ? [] : json_decode($fila->intentos, true, flags: JSON_THROW_ON_ERROR);

        return [$clave, array_values(array_filter($intentos, fn (int $intento): bool => $intento > $ahora - $duracion))];
    }

    private function actualizar(string $clave, array $intentos, int $vence): void
    {
        DB::table('cuotas_recuperacion')->where('clave', $clave)->update([
            'intentos' => json_encode($intentos, JSON_THROW_ON_ERROR),
            'vence' => $vence,
        ]);
    }

    private function limpiarVencidas(): void
    {
        if (random_int(1, 20) !== 1) {
            return;
        }

        $ahora = now()->timestamp;
        $vencidas = DB::table('cuotas_recuperacion')->where('vence', '<=', $ahora);
        $claves = (clone $vencidas)->orderBy('vence')->limit(100)->pluck('clave');
        if ($claves->isNotEmpty()) {
            $vencidas->whereIn('clave', $claves)->delete();
        }
    }
}
