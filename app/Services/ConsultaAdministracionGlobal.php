<?php

namespace App\Services;

use App\Models\Bitacora;
use App\Models\Institucion;
use App\Models\InvitacionCuenta;
use App\Models\Rol;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

final class ConsultaAdministracionGlobal
{
    public const ROLES = ConsultaAdministracionInstitucional::ROLES + [Rol::SUPERADMINISTRADOR => 'Superadministrador'];

    public const ESTADOS = ['activa' => 'Activa', 'pendiente' => 'Pendiente', 'pendiente_activacion' => 'Pendiente de activación', 'inactiva' => 'No activa', 'eliminada' => 'Baja histórica'];

    public const OPERACIONES = ConsultaAdministracionInstitucional::OPERACIONES + [
        'superadministracion.inicializar' => 'Alta inicial de Superadministrador',
        'superadministracion.cuenta_crear' => 'Creación de cuenta',
        'superadministracion.cuenta_editar' => 'Edición de cuenta',
        'superadministracion.cuenta_activar' => 'Activación global de cuenta',
        'superadministracion.cuenta_desactivar' => 'Desactivación global de cuenta',
        'superadministracion.rol_global_asignar' => 'Asignación de Superadministrador',
        'superadministracion.rol_global_revocar' => 'Revocación de Superadministrador',
        'superadministracion.rol_institucional_asignar' => 'Asignación institucional desde el panel global',
        'superadministracion.rol_institucional_revocar' => 'Revocación institucional desde el panel global',
        'superadministracion.institucion_crear' => 'Creación de institución',
        'superadministracion.institucion_editar' => 'Edición de institución',
    ];

    public function indicadores(): array
    {
        return [
            ['Cuentas registradas', User::count(), 'users'],
            ['Cuentas activas', User::where('estado_cuenta', 'activa')->count(), 'check'],
            ['Instituciones activas', Institucion::where('estado', 'activa')->count(), 'institution'],
            ['Superadministradores activos', User::where('estado_cuenta', 'activa')
                ->whereHas('asignacionesGlobales', $this->asignacionGlobal(...))->count(), 'shield'],
        ];
    }

    public function institucionesDisponibles(): Collection
    {
        return Institucion::query()->where('estado', 'activa')->orderBy('nombre')->orderBy('id')->get(['id', 'nombre']);
    }

    public function cuentas(array $filtros): LengthAwarePaginator
    {
        $consulta = User::withTrashed()->select(['users.id', 'users.name', 'users.email', 'users.estado_cuenta', 'users.deleted_at', 'users.activacion_pendiente'])
            ->with('ultimaInvitacion', fn ($q) => $q->select(InvitacionCuenta::CAMPOS_PANEL))
            ->withAggregate('instituciones as instituciones_count', DB::raw('DISTINCT instituciones.id'), 'count')
            ->withExists(['asignacionesGlobales as tiene_rol_global' => $this->asignacionGlobal(...)]);
        if (isset($filtros['q'])) {
            $patron = $this->patron($filtros['q']);
            $consulta->where(fn (Builder $q) => $q->whereRaw("LOWER(users.name) LIKE ? ESCAPE '!'", [$patron])
                ->orWhereRaw("LOWER(users.email) LIKE ? ESCAPE '!'", [$patron]));
        }
        match ($filtros['estado'] ?? null) {
            'eliminada' => $consulta->onlyTrashed(),
            'inactiva' => $consulta->withoutTrashed()->whereNotIn('users.estado_cuenta', ['activa', 'pendiente']),
            'pendiente_activacion' => $consulta->withoutTrashed()->where('users.activacion_pendiente', true),
            'activa', 'pendiente' => $consulta->withoutTrashed()->where('users.estado_cuenta', $filtros['estado']),
            default => null,
        };

        $rol = $filtros['rol'] ?? null;
        $institucion = $filtros['institucion'] ?? null;
        if ($rol === Rol::SUPERADMINISTRADOR) {
            $consulta->whereHas('asignacionesGlobales', $this->asignacionGlobal(...));
        }
        if ($institucion !== null || ($rol !== null && $rol !== Rol::SUPERADMINISTRADOR)) {
            $consulta->whereHas('roles', fn (Builder $q) => $q
                ->when($institucion !== null, fn (Builder $q) => $q->where('usuario_rol.institucion_id', $institucion))
                ->when($rol !== null && $rol !== Rol::SUPERADMINISTRADOR, fn (Builder $q) => $q->where('roles.clave', $rol)));
        }

        return $consulta->orderBy('users.name')->orderBy('users.id')->paginate(12)->appends($filtros);
    }

    public function cuenta(int $id): User
    {
        return User::withTrashed()->with([
            'ultimaInvitacion' => fn ($q) => $q->select(InvitacionCuenta::CAMPOS_PANEL),
            'asignacionesInstitucionales' => fn ($q) => $q->with([
                'rol', 'institucion' => fn ($q) => $q->withTrashed(),
            ])->withExists(['revocaciones as revocada' => fn ($q) => $q->whereNull('restaurado_en')
                ->whereColumn('inactivos.institucion_id', 'usuario_rol.institucion_id')])->orderBy('institucion_id')->orderBy('id'),
            'asignacionesGlobales' => fn ($q) => $q->whereHas('rol', fn ($q) => $q->where('clave', Rol::SUPERADMINISTRADOR)),
        ])->withExists(['instructor', 'participante'])->findOrFail($id);
    }

    public function instituciones(array $filtros): LengthAwarePaginator
    {
        $consulta = Institucion::query()->withCount(['usuarios as administradores_count' => $this->rolAdministrador(...)]);
        if (isset($filtros['q'])) {
            $patron = $this->patron($filtros['q']);
            $consulta->where(fn (Builder $q) => $q->whereRaw("LOWER(nombre) LIKE ? ESCAPE '!'", [$patron])
                ->orWhereRaw("LOWER(slug) LIKE ? ESCAPE '!'", [$patron]));
        }
        if (isset($filtros['estado'])) {
            $consulta->where('estado', $filtros['estado']);
        }

        return $consulta->orderBy('nombre')->orderBy('id')->paginate(12)->appends($filtros);
    }

    public function administradores(Institucion $institucion): LengthAwarePaginator
    {
        return $institucion->usuarios()
            ->tap($this->rolAdministrador(...))
            ->select(['users.id', 'users.name', 'users.email', 'users.estado_cuenta', 'users.deleted_at', 'users.activacion_pendiente'])
            ->orderBy('users.name')->orderBy('users.id')->paginate(12);
    }

    public function historial(array $filtros): LengthAwarePaginator
    {
        $ambito = $filtros['ambito'] ?? null;
        $zona = ConsultaAdministracionInstitucional::ZONA_HISTORIAL;

        return $this->bitacora()
            ->when($ambito === 'global', fn ($q) => $q->whereNull('institucion_id'))
            ->when($ambito !== null && $ambito !== 'global', fn ($q) => $q->where('institucion_id', $ambito))
            ->when(isset($filtros['accion']), fn ($q) => $q->where('accion', $filtros['accion']))
            ->when(isset($filtros['desde']), fn ($q) => $q->where('fecha_accion', '>=', CarbonImmutable::parse($filtros['desde'], $zona)->startOfDay()->utc()))
            ->when(isset($filtros['hasta']), fn ($q) => $q->where('fecha_accion', '<', CarbonImmutable::parse($filtros['hasta'], $zona)->startOfDay()->addDay()->utc()))
            ->paginate(15)->appends($filtros);
    }

    public function actividadReciente(): Collection
    {
        return $this->bitacora()->where('accion', 'like', 'superadministracion.%')->limit(5)->get();
    }

    private function bitacora(): Builder
    {
        return Bitacora::with([
            'usuario' => fn ($q) => $q->withTrashed()->select('id', 'name'),
            'institucion' => fn ($q) => $q->withTrashed()->select('id', 'nombre'),
        ])->latest('fecha_accion')->latest('id');
    }

    private function rolAdministrador($consulta): void
    {
        $consulta->whereIn('usuario_rol.rol_id', Rol::query()->select('id')->where('clave', 'administrador'));
    }

    private function asignacionGlobal(Builder $consulta): void
    {
        $consulta->whereNull('revocado_at')->whereHas('rol', fn ($q) => $q
            ->where('clave', Rol::SUPERADMINISTRADOR)->whereNotNull('inicializado_global_at'));
    }

    private function patron(string $texto): string
    {
        return '%'.strtr(mb_strtolower(trim($texto)), ['!' => '!!', '%' => '!%', '_' => '!_']).'%';
    }
}
