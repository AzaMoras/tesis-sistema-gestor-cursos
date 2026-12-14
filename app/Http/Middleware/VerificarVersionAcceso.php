<?php

namespace App\Http\Middleware;

use App\Models\User;
use App\Services\Soporte\RevocacionAcceso;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

final class VerificarVersionAcceso
{
    public function handle(Request $request, Closure $next): Response
    {
        $guard = Auth::guard('web');
        $sesion = $request->session();
        $usuario = $guard->user();
        if ($usuario instanceof User) {
            $version = User::query()->useWritePdo()->whereKey($usuario->getKey())->value('version_acceso');
            // Las sesiones previas a la migración pertenecen a la versión cero.
            if ($version === null || (int) $version !== $sesion->get(RevocacionAcceso::VERSION_SESION, 0)
                || (int) $usuario->version_acceso !== (int) $version) {
                $guard->logoutCurrentDevice();
                $sesion->invalidate();
                $sesion->regenerateToken();
            }
        }

        return $next($request);
    }
}
