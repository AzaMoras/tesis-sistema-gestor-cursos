<?php

namespace App\Models;

use App\Services\Soporte\UrlMaterial;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Sesion extends Model
{
    public const ZONA_HORARIA = 'America/Mexico_City';

    public const ESTADOS = [
        'programada' => 'Programada',
        'realizada' => 'Realizada',
        'cancelada' => 'Cancelada',
    ];

    protected $table = 'sesiones';

    protected $hidden = ['enlace_virtual'];

    protected $fillable = [
        'titulo',
        'inicio_at',
        'fin_at',
        'enlace_virtual',
    ];

    protected function casts(): array
    {
        return [
            'inicio_at' => 'datetime',
            'fin_at' => 'datetime',
        ];
    }

    public function grupo(): BelongsTo
    {
        return $this->belongsTo(Grupo::class, 'grupo_id');
    }

    public function scopeEnAgenda(Builder $consulta): Builder
    {
        return $consulta->whereIn('estado', array_keys(self::ESTADOS))
            ->whereColumn('fin_at', '>', 'inicio_at');
    }

    /** El llamador debe resolver el acceso a la sesión antes de mostrar el enlace. */
    public function enlaceDeReunion(): ?string
    {
        $enlace = $this->enlace_virtual;

        return $this->estado === 'programada' && $this->fin_at->gt(now()->utc())
            && is_string($enlace) && mb_strlen($enlace) <= 500 && UrlMaterial::segura($enlace)
            ? $enlace : null;
    }

    public function instructor(): BelongsTo
    {
        return $this->belongsTo(Instructor::class)->withTrashed();
    }

    public function asistencias(): HasMany
    {
        return $this->hasMany(Asistencia::class, 'sesion_id');
    }

}
