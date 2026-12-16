<?php

namespace App\Http\Controllers;

use App\Http\Requests\FiltrosAdministrativosRequest;
use App\Http\Requests\OperacionUsuarioRequest;
use App\Models\Institucion;
use App\Models\Rol;
use App\Models\User;
use App\Services\AdministracionUsuariosService;
use App\Services\ConsultaAdministracionInstitucional;
use App\Services\InvitacionesCuenta;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

final class GestionUsuariosController extends Controller
{
    public const ACCIONES = [
        'asignar' => ['Asignar rol', 'El rol y sus permisos se conceden únicamente en esta institución.', 'El rol quedó asignado.'],
        'revocar' => ['Revocar rol', 'El usuario pierde los permisos que dependan de este rol en la institución. La asignación y su historial se conservan.', 'El rol quedó revocado.'],
        'suspender' => ['Suspender acceso', 'Se bloquean las operaciones privadas de esta cuenta en la institución. Sus otros accesos y su historial se conservan.', 'El acceso institucional quedó suspendido.'],
        'reactivar' => ['Reactivar acceso', 'Se retira la suspensión en esta institución. Los roles previamente revocados siguen revocados y requieren una asignación explícita.', 'El acceso institucional quedó reactivado.'],
        'reenviar-invitacion' => ['Reenviar invitación', 'Se enviará un enlace nuevo al correo de la cuenta. Tendrá 12 horas de vigencia y el enlace anterior quedará invalidado.', 'Invitación en proceso de envío.'],
    ];

    public function __construct(
        private readonly AdministracionUsuariosService $administracion,
        private readonly ConsultaAdministracionInstitucional $consulta,
        private readonly InvitacionesCuenta $invitaciones,
    ) {}

    public function index(FiltrosAdministrativosRequest $request): View
    {
        $institucion = $this->institucion($request);
        $filtros = $request->validated();
        $usuarios = $this->consulta->listado($institucion->id, $filtros);
        $altaDisponible = $this->administracion->altaPersonalDisponible();

        return view('gestion.usuarios.index', compact('institucion', 'usuarios', 'filtros', 'altaDisponible'));
    }

    public function mostrar(Request $request): View
    {
        $institucion = $this->institucion($request);
        $usuario = $this->usuario($request, $institucion);
        $gestionable = $this->puedeGestionar($request, $usuario);
        $puedeReenviar = $gestionable && $this->invitaciones->permiteReenvio($usuario, $institucion->id);

        return view('gestion.usuarios.detalle', compact('institucion', 'usuario', 'gestionable', 'puedeReenviar'));
    }

    public function crear(Request $request): View
    {
        $this->exigirAltaDisponible();
        $institucion = $this->institucion($request);
        $roles = Rol::query()->whereIn('clave', AdministracionUsuariosService::ROLES_DE_PERSONAL)->pluck('clave');

        return view('gestion.usuarios.crear', compact('institucion', 'roles'));
    }

    public function guardar(OperacionUsuarioRequest $request): RedirectResponse
    {
        $this->exigirAltaDisponible();
        $institucion = $this->institucion($request);
        $datos = $request->validated();
        try {
            $usuario = $this->administracion->crearPersonal(
                $request->user(), $institucion->id, $datos['nombre'], $datos['correo'], $datos['rol'], $datos['especialidad'] ?? null,
            );
        } catch (ValidationException $error) {
            throw $error->redirectTo($request->destinoFormulario());
        }

        return redirect()->route('gestion.usuarios.show', [$institucion, $usuario])->with('status', 'Cuenta registrada. Invitación en proceso de envío.');
    }

    public function confirmar(Request $request): View
    {
        $institucion = $this->institucion($request);
        $usuario = $this->usuario($request, $institucion);
        abort_unless($this->puedeGestionar($request, $usuario), 403);
        $accion = $request->route('accion');
        $roles = match ($accion) {
            'asignar' => $this->consulta->rolesParaAsignar($usuario),
            'revocar' => $this->consulta->rolesParaRevocar($usuario),
            'reactivar' => $usuario->asignacionesInstitucionales->filter(fn ($rol) => $rol->revocada)
                ->pluck('rol.clave')->intersect(AdministracionUsuariosService::ROLES_GESTIONABLES),
            default => collect(),
        };
        $disponible = match ($accion) {
            'asignar', 'revocar' => $roles->isNotEmpty(),
            'suspender' => ! $usuario->acceso_suspendido,
            'reactivar' => $usuario->acceso_suspendido,
            'reenviar-invitacion' => $this->invitaciones->permiteReenvio($usuario, $institucion->id),
        };
        [$titulo, $efecto] = self::ACCIONES[$accion];

        return view('gestion.usuarios.confirmar', compact('institucion', 'usuario', 'accion', 'roles', 'disponible', 'titulo', 'efecto'));
    }

    public function operar(OperacionUsuarioRequest $request): RedirectResponse
    {
        $institucion = $this->institucion($request);
        $usuario = $this->usuario($request, $institucion);
        $accion = $request->route('accion');
        $actor = $request->user();
        $datos = $request->validated();
        try {
            match ($accion) {
                'asignar' => $this->administracion->asignarRol($actor, $institucion->id, $usuario->id, $datos['rol']),
                'revocar' => $this->administracion->revocarRol($actor, $institucion->id, $usuario->id, $datos['rol'], $datos['motivo']),
                'suspender' => $this->administracion->suspenderAcceso($actor, $institucion->id, $usuario->id, $datos['motivo']),
                'reactivar' => $this->administracion->reactivarAcceso($actor, $institucion->id, $usuario->id),
                'reenviar-invitacion' => $this->administracion->reenviarInvitacion($actor, $institucion->id, $usuario->id),
            };
        } catch (ValidationException $error) {
            throw $error->redirectTo($request->destinoFormulario());
        }

        return redirect()->route('gestion.usuarios.show', [$institucion, $usuario])->with('status', self::ACCIONES[$accion][2]);
    }

    public function historial(FiltrosAdministrativosRequest $request): View
    {
        $institucion = $this->institucion($request);
        $filtros = $request->validated();
        $registros = $this->consulta->historial($institucion->id, $filtros);

        return view('gestion.usuarios.historial', compact('institucion', 'registros', 'filtros'));
    }

    private function institucion(Request $request): Institucion
    {
        return $request->attributes->get('institucion_autorizada');
    }

    private function usuario(Request $request, Institucion $institucion): User
    {
        $id = filter_var($request->route('usuario'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        abort_if($id === false, 404);

        return $this->consulta->detalle($institucion->id, $id);
    }

    private function puedeGestionar(Request $request, User $usuario): bool
    {
        return $this->administracion->puedeGestionarCuenta($request->user(), $usuario, $usuario->asignacionesInstitucionales->pluck('rol.clave')->all());
    }

    private function exigirAltaDisponible(): void
    {
        abort_unless($this->administracion->altaPersonalDisponible(), 403, 'El alta de personal requiere el flujo de invitación y verificación de correo.');
    }
}
