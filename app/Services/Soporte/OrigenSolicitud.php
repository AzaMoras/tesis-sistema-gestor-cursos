<?php

namespace App\Services\Soporte;

use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\IpUtils;

final class OrigenSolicitud
{
    /**
     * Identifica el origen para los límites de intentos.
     *
     * Un equipo con IPv6 dispone de toda una red /64 y puede cambiar de dirección
     * en cada solicitud. Por eso se cuenta la red. IPv4 conserva la dirección completa.
     */
    public static function clave(Request $request): string
    {
        return IpUtils::anonymize((string) $request->ip(), 0, 8);
    }
}
