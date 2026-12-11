<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Inactivo extends Model
{
    public const ACCESO_INSTITUCIONAL = 'acceso_institucional';

    public const ASIGNACION_DE_ROL = 'usuario_rol';

    protected $table = 'inactivos';

    // El historial de bajas y restauraciones se asigna explícitamente.
    protected $fillable = [];

    protected function casts(): array
    {
        return [
            'desactivado_en' => 'datetime',
            'restaurado_en' => 'datetime',
        ];
    }

    public function scopeVigentes(Builder $query, string $entidad): void
    {
        $query->where('inactivos.entidad', $entidad)->whereNull('inactivos.restaurado_en');
    }

    public static function suspensionesDeAcceso(int $institucionId, int $usuarioId): Builder
    {
        return self::query()->vigentes(self::ACCESO_INSTITUCIONAL)
            ->where('institucion_id', $institucionId)->where('registro_id', $usuarioId);
    }

    public function institucion(): BelongsTo
    {
        return $this->belongsTo(Institucion::class, 'institucion_id');
    }

    public function desactivador(): BelongsTo
    {
        return $this->belongsTo(User::class, 'desactivado_por');
    }

    public function restaurador(): BelongsTo
    {
        return $this->belongsTo(User::class, 'restaurado_por');
    }
}
