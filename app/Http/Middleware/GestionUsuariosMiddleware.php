<?php

namespace App\Http\Middleware;

use App\Services\AdministracionUsuariosService;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class GestionUsuariosMiddleware extends AccesoMiddleware
{
    public function __construct(private readonly AdministracionUsuariosService $usuarios) {}

    public function handle(Request $request, Closure $next): Response
    {
        [$actor, $institucion] = $this->contexto($request);
        $this->usuarios->autorizar($actor, $institucion->id);
        $respuesta = $next($request);
        $respuesta->headers->set('Cache-Control', 'private, no-store');

        return $respuesta;
    }
}
