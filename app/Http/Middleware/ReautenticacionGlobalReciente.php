<?php

namespace App\Http\Middleware;

use App\Http\Requests\ReautenticarSuperadministradorRequest;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\Validator;
use Symfony\Component\HttpFoundation\Response;

final class ReautenticacionGlobalReciente
{
    public const CLAVE = 'superadministracion.reautenticacion';

    public function handle(Request $request, Closure $next): Response
    {
        if (self::vigente($request)) {
            if (! $request->expectsJson()) {
                $request->request->remove('current_password');
            }

            return $next($request);
        }
        if ($request->expectsJson()) {
            return response()->json(['message' => 'Vuelve a confirmar tu contraseña para continuar.'], 423);
        }

        return app(ThrottleRequests::class)->handle($request, function (Request $solicitud) use ($next): Response {
            Validator::make($solicitud->request->all(), ReautenticarSuperadministradorRequest::reglas(),
                ReautenticarSuperadministradorRequest::mensajes())->validate();
            $solicitud->request->remove('current_password');
            self::confirmar($solicitud);

            return $next($solicitud);
        }, 'superadministracion-reautenticar');
    }

    public static function vigente(Request $request): bool
    {
        $usuario = $request->user();
        $confirmacion = $request->session()->get(self::CLAVE, []);
        $antiguedad = now()->timestamp - ($confirmacion['fecha'] ?? 0);

        return ($confirmacion['usuario'] ?? null) === $usuario->getKey()
            && ($confirmacion['version'] ?? null) === (int) $usuario->version_acceso
            && $antiguedad >= 0 && $antiguedad < 300;
    }

    public static function confirmar(Request $request): void
    {
        $usuario = $request->user();
        $request->session()->regenerate(true);
        $request->session()->put(self::CLAVE, [
            'usuario' => $usuario->getKey(),
            'version' => (int) $usuario->version_acceso,
            'fecha' => now()->timestamp,
        ]);
    }
}
