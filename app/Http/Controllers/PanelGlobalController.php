<?php

namespace App\Http\Controllers;

use App\Models\Bitacora;
use App\Models\Institucion;
use App\Models\Rol;
use App\Models\User;
use App\Services\AdministracionUsuariosService;
use App\Services\ConsultaAdministracionGlobal;
use App\Services\InvitacionesCuenta;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

final class PanelGlobalController extends Controller
{
    public function __construct(
        private readonly ConsultaAdministracionGlobal $consulta,
        private readonly AdministracionUsuariosService $usuarios,
        private readonly InvitacionesCuenta $invitaciones,
    ) {}

    public function inicio(): View
    {
        return view('superadministracion.inicio', [
            'indicadores' => $this->consulta->indicadores(),
            'actividad' => $this->consulta->actividadReciente(),
        ]);
    }

    public function cuentas(Request $request): View
    {
        $roles = ConsultaAdministracionGlobal::ROLES;
        unset($roles[Rol::RECEPCION_RETIRADA]);
        $filtros = $request->validate([
            'q' => ['nullable', 'string', 'max:255'],
            'estado' => ['nullable', Rule::in(array_keys(ConsultaAdministracionGlobal::ESTADOS))],
            'institucion' => ['nullable', 'integer', 'min:1'],
            'rol' => ['nullable', Rule::in(array_keys($roles))],
            'designar_en' => ['nullable', 'integer', 'min:1'],
        ]);
        $designarEn = isset($filtros['designar_en']) ? $this->institucionActiva((int) $filtros['designar_en']) : null;

        return view('superadministracion.cuentas', [
            'usuarios' => $this->consulta->cuentas($filtros),
            'instituciones' => $this->consulta->institucionesDisponibles(),
            'altaDisponible' => $this->usuarios->altaGlobalDisponible(),
            'roles' => $roles, 'filtros' => $filtros, 'designarEn' => $designarEn,
        ]);
    }

    public function detalleCuenta(Request $request, int $usuario): View
    {
        $cuenta = $this->consulta->cuenta($usuario);

        return view('superadministracion.cuenta', [
            'usuario' => $cuenta, 'rolGlobal' => $cuenta->asignacionesGlobales->first(),
            'operable' => ! $cuenta->trashed() && ! $cuenta->is($request->user()),
            'puedeReenviar' => ! $cuenta->is($request->user()) && $this->invitaciones->permiteReenvio($cuenta),
            'instituciones' => $this->consulta->institucionesDisponibles(),
            'rolesAsignables' => collect(['administrador', ...AdministracionUsuariosService::ROLES_GESTIONABLES])
                ->reject(fn ($clave) => ($clave === 'instructor' && ! $cuenta->instructor_exists)
                    || ($clave === 'participante' && ! $cuenta->participante_exists)),
        ]);
    }

    public function formularioCuenta(Request $request, ?int $usuario = null): View
    {
        $cuenta = $usuario === null ? null : $this->cuentaOperable($request, $usuario);
        abort_unless($cuenta || $this->usuarios->altaGlobalDisponible(), 403);

        return view('superadministracion.formulario', [
            'titulo' => $cuenta ? 'Editar cuenta' : 'Crear cuenta',
            'registro' => $cuenta, 'esCuenta' => true,
            'accion' => $cuenta ? route('superadministracion.cuentas.editar', $cuenta) : route('superadministracion.cuentas.crear'),
            'volver' => $cuenta ? route('superadministracion.cuentas.detalle', $cuenta) : route('superadministracion.cuentas.index'),
        ]);
    }

    public function instituciones(Request $request): View
    {
        $filtros = $request->validate([
            'q' => ['nullable', 'string', 'max:180'], 'estado' => ['nullable', Rule::in(['activa', 'inactiva'])],
        ]);

        return view('superadministracion.instituciones', [
            'instituciones' => $this->consulta->instituciones($filtros), 'filtros' => $filtros,
        ]);
    }

    public function detalleInstitucion(int $institucion): View
    {
        $registro = Institucion::findOrFail($institucion);

        return view('superadministracion.institucion', [
            'institucionGlobal' => $registro, 'administradores' => $this->consulta->administradores($registro),
        ]);
    }

    public function formularioInstitucion(?int $institucion = null): View
    {
        $registro = $institucion === null ? null : Institucion::findOrFail($institucion);

        return view('superadministracion.formulario', [
            'titulo' => $registro ? 'Editar institución' : 'Crear institución',
            'registro' => $registro, 'esCuenta' => false,
            'accion' => $registro ? route('superadministracion.instituciones.editar', $registro) : route('superadministracion.instituciones.crear'),
            'volver' => $registro ? route('superadministracion.instituciones.detalle', $registro) : route('superadministracion.instituciones.index'),
        ]);
    }

    public function confirmarCuenta(Request $request, int $usuario, string $operacion): View
    {
        $cuenta = $this->cuentaOperable($request, $usuario);
        $esGlobal = $cuenta->asignacionesGlobales->contains(fn ($asignacion) => $asignacion->revocado_at === null);
        $activa = $cuenta->estado_cuenta === 'activa';
        [$titulo, $efecto, $ruta, $metodo, $motivo, $disponible] = match ($operacion) {
            'activar' => $cuenta->activacion_pendiente
                ? ['Levantar suspensión', 'La cuenta seguirá pendiente de activación. Envía una nueva invitación para que la persona establezca su contraseña.', 'cuentas.activar', 'POST', false, $cuenta->estado_cuenta === 'inactiva']
                : ['Activar cuenta', 'La persona podrá iniciar sesión. Sus accesos institucionales conservan su estado.', 'cuentas.activar', 'POST', false, ! $activa],
            'desactivar' => ['Desactivar cuenta', 'Se cerrarán sus sesiones y se invalidarán los enlaces de invitación y recuperación. Se conservará el historial.', 'cuentas.desactivar', 'POST', true, $cuenta->estado_cuenta !== 'inactiva'],
            'reenviar-invitacion' => ['Reenviar invitación', 'Se enviará un enlace nuevo al correo indicado. Tendrá 12 horas de vigencia y el enlace anterior quedará invalidado.', 'cuentas.reenviar-invitacion', 'POST', false, $this->invitaciones->permiteReenvio($cuenta)],
            'asignar-global' => ['Asignar Superadministrador', 'La persona adquirirá permisos globales y deberá iniciar sesión de nuevo.', 'roles.global.asignar', 'POST', false, $activa && ! $esGlobal],
            'revocar-global' => ['Revocar Superadministrador', 'Se retirarán los privilegios globales y se cerrarán las sesiones de la cuenta.', 'roles.global.revocar', 'DELETE', true, $esGlobal],
        };
        abort_unless($disponible, 404);

        return view('superadministracion.confirmar', [
            'usuario' => $cuenta, 'titulo' => $titulo, 'efecto' => $efecto, 'metodo' => $metodo, 'motivo' => $motivo,
            'accion' => route('superadministracion.'.$ruta, $cuenta), 'volver' => route('superadministracion.cuentas.detalle', $cuenta),
        ]);
    }

    public function prepararRol(Request $request, int $usuario): View
    {
        $datos = $request->validate([
            'institucion' => ['required', 'integer', 'min:1'],
            'rol' => ['required', Rule::in(['administrador', ...AdministracionUsuariosService::ROLES_GESTIONABLES])],
        ]);

        return $this->confirmarRol($request, (int) $datos['institucion'], $usuario, $datos['rol'], 'asignar');
    }

    public function confirmarRol(Request $request, int $institucion, int $usuario, string $rol, string $operacion): View
    {
        $cuenta = $this->cuentaOperable($request, $usuario);
        $registro = $this->institucionActiva($institucion);
        $revocar = $operacion === 'revocar';
        $asignado = $cuenta->asignacionesInstitucionales->contains(fn ($asignacion) => $asignacion->institucion_id === $institucion
            && $asignacion->rol->clave === $rol && ! $asignacion->revocada);
        abort_if($revocar && ! $asignado, 404);

        return view('superadministracion.confirmar', [
            'usuario' => $cuenta, 'institucionGlobal' => $registro, 'rol' => ConsultaAdministracionGlobal::ROLES[$rol],
            'titulo' => $revocar ? 'Revocar rol institucional' : 'Asignar rol institucional',
            'efecto' => match (true) {
                $revocar => 'Se retirarán los permisos de este rol en la institución indicada.',
                $rol === 'instructor' => 'La asignación valida el perfil docente en esta institución.',
                default => 'La cuenta recibirá los permisos vigentes de este rol en la institución indicada.',
            },
            'metodo' => $revocar ? 'DELETE' : 'POST', 'motivo' => $revocar,
            'accion' => route('superadministracion.roles.institucional.'.$operacion, [$registro, $cuenta, $rol]),
            'volver' => $rol === 'administrador' ? route('superadministracion.instituciones.detalle', $registro)
                : route('superadministracion.cuentas.detalle', $cuenta),
        ]);
    }

    public function historial(Request $request): View
    {
        $filtros = $request->validate([
            'ambito' => ['nullable', 'string', 'regex:/\A(?:global|[1-9][0-9]{0,18})\z/'],
            'accion' => ['nullable', 'string', 'max:120'],
            'desde' => ['nullable', 'date_format:Y-m-d'],
            'hasta' => ['nullable', 'date_format:Y-m-d', Rule::when($request->filled('desde'), ['after_or_equal:desde'])],
        ]);

        return view('superadministracion.historial', [
            'actividad' => $this->consulta->historial($filtros), 'filtros' => $filtros,
            'instituciones' => Institucion::withTrashed()->orderBy('nombre')->get(['id', 'nombre']),
            'acciones' => Bitacora::query()->distinct()->orderBy('accion')->pluck('accion'),
        ]);
    }

    private function institucionActiva(int $institucion): Institucion
    {
        return Institucion::query()->where('estado', 'activa')->findOrFail($institucion);
    }

    private function cuentaOperable(Request $request, int $id): User
    {
        $cuenta = $this->consulta->cuenta($id);
        abort_if($cuenta->trashed(), 404);
        abort_if($cuenta->is($request->user()), 403);

        return $cuenta;
    }
}
