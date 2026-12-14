<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class ReautenticacionGlobalReciente
{
    public const CLAVE = 'superadministracion.reautenticacion';

    public function handle(Request $request, Closure $next): Response
    {
        $usuario = $request->user();
        $confirmacion = $request->session()->get(self::CLAVE, []);
        $antiguedad = now()->timestamp - ($confirmacion['fecha'] ?? 0);
        if (($confirmacion['usuario'] ?? null) !== $usuario->getKey()
            || ($confirmacion['version'] ?? null) !== (int) $usuario->version_acceso
            || $antiguedad < 0 || $antiguedad >= 300) {
            return response()->json(['message' => 'Vuelve a confirmar tu contraseña para continuar.'], 423);
        }

        return $next($request);
    }
}
