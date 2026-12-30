<?php

namespace App\Services\Soporte;

use Illuminate\Http\Request;

final class OrigenSolicitud
{
    /** Prefijo binario de una IPv4 escrita como IPv6, ::ffff:a.b.c.d. */
    private const IPV4_MAPEADA = "\0\0\0\0\0\0\0\0\0\0\xff\xff";

    /**
     * Identifica el origen para los límites de intentos.
     *
     * Un equipo con IPv6 dispone de toda una red /64 y puede cambiar de dirección
     * en cada solicitud. Por eso se cuenta la red. IPv4 conserva la dirección completa.
     * nginx/production.conf aplica la misma regla.
     */
    public static function clave(Request $request): string
    {
        $ip = (string) $request->ip();
        $binaria = filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6) ? inet_pton($ip) : false;

        return match (true) {
            $binaria === false => $ip,
            str_starts_with($binaria, self::IPV4_MAPEADA) => inet_ntop(substr($binaria, 12)),
            default => inet_ntop(substr($binaria, 0, 8).str_repeat("\0", 8)).'/64',
        };
    }
}
