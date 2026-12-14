<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class Rol extends Model
{
    public const RECEPCION_RETIRADA = 'recepcion';

    public const SUPERADMINISTRADOR = 'superadministrador';

    public const EXCLUIDOS_DEL_AMBITO_INSTITUCIONAL = [self::RECEPCION_RETIRADA, self::SUPERADMINISTRADOR];

    protected $table = 'roles';

    protected $fillable = [
        'nombre',
        'descripcion',
    ];

    protected function casts(): array
    {
        return ['inicializado_global_at' => 'datetime'];
    }

    public function usuarios(): BelongsToMany
    {
        $usuarios = $this->belongsToMany(User::class, 'usuario_rol', 'rol_id', 'user_id')
            ->using(UsuarioRol::class)
            ->withPivot('id', 'institucion_id', 'asignado_por')
            ->withTimestamps();
        UsuarioRol::filtrarVigentes($usuarios->getQuery());

        return $usuarios;
    }

    public function usuariosEnInstitucion(int $institucionId): BelongsToMany
    {
        return $this->usuarios()->withPivotValue('institucion_id', $institucionId);
    }

    public function permisos(): BelongsToMany
    {
        return $this->belongsToMany(Permiso::class, 'rol_permiso', 'rol_id', 'permiso_id')
            ->using(RolPermiso::class);
    }

    public function tieneAsignacionesConPrivilegioGlobal(): bool
    {
        return UsuarioRol::query()->where('rol_id', $this->getKey())
            ->whereHas('usuario.asignacionesGlobales', fn ($asignaciones) => $asignaciones->whereNull('revocado_at'))
            ->exists();
    }
}
