<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\Pivot;

class UsuarioRol extends Pivot
{
    protected $table = 'usuario_rol';

    public $incrementing = true;

    // Las asignaciones de roles requieren atributos explícitos y autorización.
    protected $fillable = [];

    protected $guarded = ['*'];

    public static function filtrarVigentes(Builder $query): void
    {
        $query->whereNotExists(Inactivo::query()->vigentes(Inactivo::ACCESO_INSTITUCIONAL)->selectRaw('1')
            ->whereColumn('inactivos.institucion_id', 'usuario_rol.institucion_id')
            ->whereColumn('inactivos.registro_id', 'usuario_rol.user_id')->toBase());
        $query->whereNotExists(Inactivo::query()->vigentes(Inactivo::ASIGNACION_DE_ROL)->selectRaw('1')
            ->whereColumn('inactivos.institucion_id', 'usuario_rol.institucion_id')
            ->whereColumn('inactivos.registro_id', 'usuario_rol.id')->toBase());
    }

    public function revocacionesVigentes(): Builder
    {
        return Inactivo::query()->vigentes(Inactivo::ASIGNACION_DE_ROL)
            ->where('institucion_id', $this->institucion_id)->where('registro_id', $this->id);
    }

    public function revocaciones(): HasMany
    {
        return $this->hasMany(Inactivo::class, 'registro_id')->where('entidad', Inactivo::ASIGNACION_DE_ROL);
    }

    public function usuario(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function rol(): BelongsTo
    {
        return $this->belongsTo(Rol::class, 'rol_id');
    }

    public function institucion(): BelongsTo
    {
        return $this->belongsTo(Institucion::class, 'institucion_id');
    }

    public function asignador(): BelongsTo
    {
        return $this->belongsTo(User::class, 'asignado_por');
    }
}
