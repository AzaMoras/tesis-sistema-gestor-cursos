<?php

namespace App\Services;

use App\Models\Bitacora;
use App\Models\Inactivo;
use App\Models\InvitacionCuenta;
use App\Models\Rol;
use App\Models\User;
use App\Models\UsuarioRol;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

final class ConsultaAdministracionInstitucional
{
    public const ZONA_HISTORIAL = 'America/Mexico_City';

    public const ROLES = [
        'coordinador' => 'Coordinador académico', 'instructor' => 'Instructor', 'participante' => 'Participante',
        'administrador' => 'Administrador institucional', Rol::RECEPCION_RETIRADA => 'Recepción',
    ];

    public const ACCESOS = ['vigente' => 'Vigente', 'suspendido' => 'Suspendido', 'sin_roles_vigentes' => 'Sin roles vigentes'];

    public const OPERACIONES = [
        'usuarios.crear_personal' => 'Alta de personal',
        'usuarios.rol_asignar' => 'Asignación de rol',
        'usuarios.rol_revocar' => 'Revocación de rol',
        'usuarios.acceso_suspender' => 'Suspensión de acceso',
        'usuarios.acceso_reactivar' => 'Reactivación de acceso',
        AdministracionUsuariosService::VALIDACION_INSTRUCTOR => 'Validación de instructor',
        'invitaciones.emitir' => 'Emisión de invitación',
        'invitaciones.enviar' => 'Envío de invitación',
        'invitaciones.aceptar' => 'Activación por invitación',
        'invitaciones.revocar' => 'Invalidación de invitación',
    ];

    public function listado(int $institucionId, array $filtros): LengthAwarePaginator
    {
        $consulta = $this->conAccesos($institucionId);
        if (isset($filtros['q'])) {
            $valor = '%'.strtr(Str::lower($filtros['q']), ['!' => '!!', '%' => '!%', '_' => '!_']).'%';
            $consulta->where(fn (Builder $q) => $q->whereRaw("LOWER(users.name) LIKE ? ESCAPE '!'", [$valor])
                ->orWhereRaw("LOWER(users.email) LIKE ? ESCAPE '!'", [$valor]));
        }
        if (isset($filtros['rol'])) {
            $consulta->whereHas('asignacionesInstitucionales', fn (Builder $q) => $q->where('institucion_id', $institucionId)
                ->whereHas('rol', fn (Builder $rol) => $rol->where('clave', $filtros['rol'])));
        }
        $suspension = fn (Builder $q) => $q->where('institucion_id', $institucionId)->whereNull('restaurado_en');
        $vigentes = $this->rolesVigentes($institucionId);
        match ($filtros['acceso'] ?? null) {
            'vigente' => $consulta->withoutTrashed()->where('users.estado_cuenta', 'activa')->whereHas('asignacionesInstitucionales', $vigentes),
            'suspendido' => $consulta->whereHas('bajasInstitucionales', $suspension),
            'sin_roles_vigentes' => $consulta->whereDoesntHave('asignacionesInstitucionales', $vigentes)
                ->whereDoesntHave('bajasInstitucionales', $suspension),
            default => null,
        };

        return $consulta->orderBy('name')->orderBy('id')->paginate(12)->appends($filtros);
    }

    public function detalle(int $institucionId, int $usuarioId): User
    {
        return $this->conAccesos($institucionId, [
            'revocaciones' => fn ($q) => $q->where('institucion_id', $institucionId)->latest('desactivado_en')->with('desactivador:id,name'),
        ])->with([
            'bajasInstitucionales' => fn ($q) => $q->where('institucion_id', $institucionId)->latest('desactivado_en')->with('desactivador:id,name'),
        ])->findOrFail($usuarioId);
    }

    public function acceso(User $usuario): array
    {
        return match (true) {
            $usuario->acceso_suspendido => ['suspendido', self::ACCESOS['suspendido']],
            ! $usuario->tiene_roles_vigentes => ['sin_roles_vigentes', self::ACCESOS['sin_roles_vigentes']],
            $usuario->activacion_pendiente && $usuario->estado_cuenta === 'pendiente' => ['pendiente', 'Pendiente de activación'],
            $usuario->trashed() || $usuario->estado_cuenta !== 'activa' => ['cuenta_no_activa', 'Bloqueado por estado global'],
            default => ['activa', self::ACCESOS['vigente']],
        };
    }

    public function rolesParaAsignar(User $usuario): Collection
    {
        $roles = $usuario->asignacionesInstitucionales->reject(fn ($asignacion) => $asignacion->revocada)->pluck('rol.clave');
        $disponibles = Rol::query()->whereIn('clave', AdministracionUsuariosService::ROLES_GESTIONABLES)
            ->whereNotIn('clave', $roles)->pluck('clave');

        return $disponibles->filter(fn ($rol) => match ($rol) {
            'instructor' => $usuario->instructor()->exists(),
            'participante' => $usuario->participante()->exists(),
            default => true,
        });
    }

    public function rolesParaRevocar(User $usuario): Collection
    {
        return $usuario->asignacionesInstitucionales->reject(fn ($asignacion) => $asignacion->revocada)
            ->pluck('rol.clave')->intersect(AdministracionUsuariosService::ROLES_GESTIONABLES);
    }

    public function historial(int $institucionId, array $filtros): LengthAwarePaginator
    {
        $consulta = $this->operaciones($institucionId)
            ->when(isset($filtros['accion']), fn ($q) => $q->where('accion', $filtros['accion']))
            ->when(isset($filtros['desde']), fn ($q) => $q->where('fecha_accion', '>=', CarbonImmutable::parse($filtros['desde'], self::ZONA_HISTORIAL)->startOfDay()->utc()))
            ->when(isset($filtros['hasta']), fn ($q) => $q->where('fecha_accion', '<', CarbonImmutable::parse($filtros['hasta'], self::ZONA_HISTORIAL)->startOfDay()->addDay()->utc()));
        $pagina = $consulta->paginate(12)->appends($filtros);

        return $pagina->setCollection($this->filasHistorial($institucionId, $pagina->getCollection()));
    }

    public function resumen(int $institucionId): array
    {
        $usuarios = $this->cuentas($institucionId);

        return [
            'cuentas' => (clone $usuarios)->count(),
            'vigentes' => (clone $usuarios)->withoutTrashed()->where('users.estado_cuenta', 'activa')
                ->whereHas('asignacionesInstitucionales', $this->rolesVigentes($institucionId))->count(),
            'suspendidas' => $usuarios->whereHas('bajasInstitucionales', fn (Builder $q) => $q->where('institucion_id', $institucionId)->whereNull('restaurado_en'))->count(),
            'operaciones' => $this->filasHistorial($institucionId, $this->operaciones($institucionId)->limit(4)->get()),
        ];
    }

    private function cuentas(int $institucionId): Builder
    {
        return User::withTrashed()->select(['users.id', 'users.name', 'users.email', 'users.estado_cuenta', 'users.deleted_at', 'users.activacion_pendiente'])
            ->whereHas('asignacionesInstitucionales', fn (Builder $q) => $q->where('institucion_id', $institucionId));
    }

    private function conAccesos(int $institucionId, array $historialRoles = []): Builder
    {
        return $this->cuentas($institucionId)->with([
            'ultimaInvitacion' => fn ($q) => $q->select(InvitacionCuenta::CAMPOS_PANEL)
                ->whereHas('asignacion', fn ($asignacion) => $asignacion->where('institucion_id', $institucionId)),
            'asignacionesInstitucionales' => fn ($q) => $q->where('institucion_id', $institucionId)->with('rol:id,clave')
                ->with($historialRoles)
                ->withExists(['revocaciones as revocada' => fn (Builder $revocacion) => $revocacion->where('institucion_id', $institucionId)->whereNull('restaurado_en')]),
        ])->withExists([
            'asignacionesInstitucionales as tiene_roles_vigentes' => $this->rolesVigentes($institucionId),
            'bajasInstitucionales as acceso_suspendido' => fn (Builder $q) => $q->where('institucion_id', $institucionId)->whereNull('restaurado_en'),
        ]);
    }

    private function rolesVigentes(int $institucionId): \Closure
    {
        return fn (Builder $q) => $q->where('usuario_rol.institucion_id', $institucionId)->tap(UsuarioRol::filtrarVigentes(...));
    }

    private function operaciones(int $institucionId): Builder
    {
        return Bitacora::query()->where('institucion_id', $institucionId)->whereIn('accion', array_keys(self::OPERACIONES))
            ->latest('fecha_accion')->orderByDesc('id');
    }

    private function filasHistorial(int $institucionId, Collection $registros): Collection
    {
        $usuarios = $this->cuentas($institucionId)->whereIn('users.id', $registros->flatMap(fn (Bitacora $registro) => [
            $registro->usuario_id, $registro->entidad === 'users' ? $registro->registro_id : ($registro->detalles_json['usuario_id'] ?? null),
        ])->filter()->unique())->pluck('users.name', 'users.id');
        $bajas = Inactivo::query()->where('institucion_id', $institucionId)
            ->whereIn('id', $registros->map(fn (Bitacora $registro) => $registro->detalles_json['baja_id'] ?? null)->filter()->unique())
            ->get()->keyBy('id');

        return $registros->map(function (Bitacora $registro) use ($usuarios, $bajas): array {
            $datos = $registro->detalles_json ?? [];
            $destino = $registro->entidad === 'users' ? $registro->registro_id : ($datos['usuario_id'] ?? null);
            $baja = $bajas->get($datos['baja_id'] ?? null);
            $entidadBaja = $registro->entidad === 'users' ? Inactivo::ACCESO_INSTITUCIONAL : Inactivo::ASIGNACION_DE_ROL;

            return [
                'fecha' => $registro->fecha_accion->toImmutable()->setTimezone(self::ZONA_HISTORIAL),
                'actor' => $registro->usuario_id ? $usuarios->get($registro->usuario_id, 'Cuenta no disponible')
                    : ($registro->entidad === 'invitaciones_cuenta' ? 'Cola de correo' : 'Operación de consola'),
                'usuario' => $usuarios->get($destino, 'Cuenta no disponible'),
                'accion' => self::OPERACIONES[$registro->accion],
                'rol' => self::ROLES[$datos['rol'] ?? ''] ?? null,
                'motivo' => $baja && $baja->entidad === $entidadBaja && (int) $baja->registro_id === (int) $registro->registro_id ? $baja->motivo : null,
            ];
        });
    }
}
