<?php

namespace App\Http\Middleware;

use App\Services\Soporte\CuotasRecuperacion;
use App\Services\Soporte\OrigenSolicitud;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

final class ProtegerRecuperacion
{
    public function __construct(private readonly CuotasRecuperacion $cuotas) {}

    public function handle(Request $request, Closure $next): Response
    {
        abort_unless(config('recuperacion.enabled') && config('session.driver') === 'database'
            && DB::connection(config('session.connection')) === DB::connection(), 404);

        $respuesta = $this->limiteIp($request) ?? $next($request);
        $respuesta->headers->set('Cache-Control', 'no-store, private');
        $respuesta->headers->set('Referrer-Policy', 'no-referrer');
        $respuesta->headers->set('Content-Security-Policy', "default-src 'self'; img-src 'self' data:; form-action 'self'; frame-ancestors 'none'; base-uri 'none'");

        return $respuesta;
    }

    private function limiteIp(Request $request): ?Response
    {
        if (! $request->isMethod('POST')) {
            return null;
        }

        $tipo = $request->routeIs('password.email') ? 'solicitudes_ip' : 'restablecimientos_ip';
        try {
            if ($this->cuotas->reservar([$tipo.':'.OrigenSolicitud::clave($request) => [config('recuperacion.'.$tipo), 60]])) {
                return null;
            }
        } catch (Throwable) {
            report(new RuntimeException('No fue posible comprobar la cuota de recuperación.'));

            return response('No pudimos procesar la solicitud. Intenta más tarde.', 503);
        }

        return response('Demasiados intentos. Espera un minuto antes de volver a intentarlo.', 429)
            ->header('Retry-After', '60');
    }
}
