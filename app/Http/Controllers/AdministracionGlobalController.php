<?php

namespace App\Http\Controllers;

use App\Http\Middleware\ReautenticacionGlobalReciente;
use App\Http\Requests\OperacionGlobalRequest;
use App\Http\Requests\ReautenticarSuperadministradorRequest;
use App\Services\AdministracionGlobalService;
use App\Services\AdministracionUsuariosService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Response;
use Illuminate\Validation\ValidationException;

final class AdministracionGlobalController extends Controller
{
    public function __construct(
        private readonly AdministracionGlobalService $global,
        private readonly AdministracionUsuariosService $institucional,
    ) {}

    public function reautenticar(ReautenticarSuperadministradorRequest $request): Response
    {
        ReautenticacionGlobalReciente::confirmar($request);

        return response()->noContent();
    }

    public function crearCuenta(OperacionGlobalRequest $request): JsonResponse|RedirectResponse
    {
        $cuenta = $this->institucional->crearCuentaDesdeGlobal(
            $request->user(), $request->validated('nombre'), $request->validated('correo'),
        );

        return $request->expectsJson() ? response()->json(['id' => $cuenta->id], 201)
            : to_route('superadministracion.cuentas.detalle', $cuenta)->with('status', 'Cuenta creada. Invitación en proceso de envío.');
    }

    public function editarCuenta(OperacionGlobalRequest $request, int $usuario): Response|RedirectResponse
    {
        $this->global->editarCuenta($request->user(), $usuario, $request->validated('nombre'), $request->validated('correo'));

        return $this->resultadoCuenta($request, $usuario, 'Cuenta actualizada.');
    }

    public function guardarInstitucion(OperacionGlobalRequest $request, ?int $institucion = null): JsonResponse|Response|RedirectResponse
    {
        $registro = $this->global->guardarInstitucion($request->user(), $institucion,
            $request->safe()->only(['nombre', 'slug', 'correo_contacto']));

        if ($request->expectsJson()) {
            return $institucion === null ? response()->json(['id' => $registro->id], 201) : response()->noContent();
        }

        return to_route('superadministracion.instituciones.detalle', $registro)
            ->with('status', $institucion === null ? 'Institución creada.' : 'Institución actualizada.');
    }

    public function cambiarEstado(OperacionGlobalRequest $request, int $usuario): Response|RedirectResponse
    {
        $this->global->cambiarEstado($request->user(), $usuario, $request->routeIs('superadministracion.cuentas.activar'),
            $request->validated('motivo'));

        return $this->resultadoCuenta($request, $usuario, $request->routeIs('superadministracion.cuentas.activar')
            ? 'Estado de cuenta actualizado.' : 'Cuenta desactivada y accesos revocados.');
    }

    public function reenviarInvitacion(OperacionGlobalRequest $request, int $usuario): Response|RedirectResponse
    {
        try {
            $this->global->reenviarInvitacion($request->user(), $usuario);
        } catch (ValidationException $error) {
            throw $error->redirectTo(route('superadministracion.cuentas.confirmar', [$usuario, 'reenviar-invitacion']));
        }

        return $this->resultadoCuenta($request, $usuario, 'Invitación en proceso de envío.');
    }

    public function cambiarRolGlobal(OperacionGlobalRequest $request, int $usuario): Response|RedirectResponse
    {
        $this->global->cambiarRolGlobal($request->user(), $usuario, $request->isMethod('POST'), $request->validated('motivo'));

        return $this->resultadoCuenta($request, $usuario, $request->isMethod('POST') ? 'Rol global asignado.' : 'Rol global revocado.');
    }

    public function cambiarRolInstitucional(OperacionGlobalRequest $request, int $institucion, int $usuario, string $rol): Response|RedirectResponse
    {
        $this->institucional->cambiarRolDesdeGlobal($request->user(), $institucion, $usuario, $rol,
            $request->isMethod('POST'), $request->validated('motivo'));

        $mensaje = $request->isMethod('POST') ? 'Rol institucional asignado.' : 'Rol institucional revocado.';
        if (! $request->expectsJson() && $rol === 'administrador') {
            return to_route('superadministracion.instituciones.detalle', $institucion)->with('status', $mensaje);
        }

        return $this->resultadoCuenta($request, $usuario, $mensaje);
    }

    private function resultadoCuenta(OperacionGlobalRequest $request, int $usuario, string $mensaje): Response|RedirectResponse
    {
        return $request->expectsJson() ? response()->noContent()
            : to_route('superadministracion.cuentas.detalle', $usuario)->with('status', $mensaje);
    }
}
