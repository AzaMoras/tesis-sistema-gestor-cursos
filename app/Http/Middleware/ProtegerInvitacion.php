<?php

namespace App\Http\Middleware;

use App\Services\InvitacionesCuenta;
use App\Services\Soporte\CuotasRecuperacion;
use App\Services\Soporte\OrigenSolicitud;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class ProtegerInvitacion
{
    public function __construct(
        private readonly InvitacionesCuenta $invitaciones,
        private readonly CuotasRecuperacion $cuotas,
    ) {}

    public function handle(Request $request, Closure $next): Response
    {
        abort_unless($this->invitaciones->disponible() && (! app()->isProduction() || $request->isSecure()), 404);

        $respuesta = $request->isMethod('POST') && ! $this->cuotas->reservar([
            'invitaciones:aceptacion:'.OrigenSolicitud::clave($request) => [config('invitaciones.aceptaciones_ip'), 60],
        ]) ? response('Demasiados intentos. Espera un minuto.', 429)->header('Retry-After', '60') : $next($request);

        $respuesta->headers->set('Cache-Control', 'no-store, private');
        $respuesta->headers->set('Referrer-Policy', 'no-referrer');
        $respuesta->headers->set('Content-Security-Policy', "default-src 'self'; img-src 'self' data:; form-action 'self'; frame-ancestors 'none'; base-uri 'none'");

        return $respuesta;
    }
}
