<?php

namespace App\Http\Controllers;

use App\Http\Middleware\ReautenticacionGlobalReciente;
use App\Http\Requests\OperacionGlobalRequest;
use App\Http\Requests\ReautenticarSuperadministradorRequest;
use App\Services\AdministracionGlobalService;
use App\Services\AdministracionUsuariosService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;

final class AdministracionGlobalController extends Controller
{
    public function __construct(
        private readonly AdministracionGlobalService $global,
        private readonly AdministracionUsuariosService $institucional,
    ) {}

    public function reautenticar(ReautenticarSuperadministradorRequest $request): Response
    {
        $usuario = $request->user();
        $request->session()->regenerate(true);
        $request->session()->put(ReautenticacionGlobalReciente::CLAVE, [
            'usuario' => $usuario->getKey(),
            'version' => (int) $usuario->version_acceso,
            'fecha' => now()->timestamp,
        ]);

        return response()->noContent();
    }

    public function crearCuenta(OperacionGlobalRequest $request): JsonResponse
    {
        $cuenta = $this->institucional->crearCuentaDesdeGlobal(
            $request->user(), $request->validated('nombre'), $request->validated('correo'),
        );

        return response()->json(['id' => $cuenta->id], 201);
    }

    public function editarCuenta(OperacionGlobalRequest $request, int $usuario): Response
    {
        $this->global->editarCuenta($request->user(), $usuario, $request->validated('nombre'), $request->validated('correo'));

        return response()->noContent();
    }

    public function guardarInstitucion(OperacionGlobalRequest $request, ?int $institucion = null): JsonResponse|Response
    {
        $registro = $this->global->guardarInstitucion($request->user(), $institucion,
            $request->safe()->only(['nombre', 'slug', 'correo_contacto']));

        return $institucion === null ? response()->json(['id' => $registro->id], 201) : response()->noContent();
    }

    public function cambiarEstado(OperacionGlobalRequest $request, int $usuario): Response
    {
        $this->global->cambiarEstado($request->user(), $usuario, $request->routeIs('superadministracion.cuentas.activar'),
            $request->validated('motivo'));

        return response()->noContent();
    }

    public function cambiarRolGlobal(OperacionGlobalRequest $request, int $usuario): Response
    {
        $this->global->cambiarRolGlobal($request->user(), $usuario, $request->isMethod('POST'), $request->validated('motivo'));

        return response()->noContent();
    }

    public function cambiarRolInstitucional(OperacionGlobalRequest $request, int $institucion, int $usuario, string $rol): Response
    {
        $this->institucional->cambiarRolDesdeGlobal($request->user(), $institucion, $usuario, $rol,
            $request->isMethod('POST'), $request->validated('motivo'));

        return response()->noContent();
    }
}
