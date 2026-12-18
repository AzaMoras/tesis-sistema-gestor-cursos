<?php

namespace App\Http\Middleware;

use App\Services\VerificacionCorreo;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class VerificacionCorreoHabilitada
{
    public function handle(Request $request, Closure $next): Response
    {
        abort_unless(config('auth.verification.enabled') && (! app()->isProduction() || $request->isSecure()), 404);
        if (VerificacionCorreo::usaCodigo()) {
            abort_if($request->routeIs('verification.verify'), 404);
            $respuesta = $next($request);
            $respuesta->headers->set('Cache-Control', 'no-store, private');
            $respuesta->headers->set('Referrer-Policy', 'no-referrer');
            $respuesta->headers->set('Content-Security-Policy', "default-src 'self'; img-src 'self' data:; form-action 'self'; frame-ancestors 'none'; base-uri 'none'");

            return $respuesta;
        }

        return $next($request);
    }
}
