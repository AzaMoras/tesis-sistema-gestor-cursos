<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Query\Builder as Consulta;

class Actividad extends Model
{
    use SoftDeletes;

    private const CURSO_RESUELTO = 'COALESCE(actividades.curso_id, modulo_actividad.curso_id, edicion_actividad.curso_id)';

    protected $table = 'actividades';

    protected $fillable = [
        'titulo',
        'tipo',
        'puntaje_maximo',
        'ponderacion',
        'intentos_maximos',
        'plazo_dias',
    ];

    protected function casts(): array
    {
        return [
            'puntaje_maximo' => 'decimal:2',
            'ponderacion' => 'decimal:2',
            'intentos_maximos' => 'integer',
            'plazo_dias' => 'integer',
            'configuracion_json' => 'array',
        ];
    }

    public function cursoDirecto(): BelongsTo
    {
        return $this->belongsTo(Curso::class, 'curso_id');
    }

    public static function consultaConCurso(): Consulta
    {
        // La baja lógica de un padre no borra la pertenencia histórica.
        return (new self)->newModelQuery()->getQuery()
            ->leftJoin('modulos_curso as modulo_actividad', 'modulo_actividad.id', '=', 'actividades.modulo_id')
            ->leftJoin('grupos as grupo_actividad', 'grupo_actividad.id', '=', 'actividades.grupo_id')
            ->leftJoin('ediciones as edicion_actividad', 'edicion_actividad.id', '=', 'grupo_actividad.edicion_id')
            ->select('actividades.*')->selectRaw(self::CURSO_RESUELTO.' as curso_resuelto_id');
    }

    public function scopeDeCurso(Builder $consulta, int $curso): Builder
    {
        return $consulta->whereIn('actividades.id', self::consultaConCurso()
            ->select('actividades.id')->whereRaw(self::CURSO_RESUELTO.' = ?', [$curso]));
    }

    public function modulo(): BelongsTo
    {
        return $this->belongsTo(ModuloCurso::class, 'modulo_id');
    }

    public function grupo(): BelongsTo
    {
        return $this->belongsTo(Grupo::class, 'grupo_id');
    }

    public function entregas(): HasMany
    {
        return $this->hasMany(Entrega::class, 'actividad_id');
    }

    public function versiones(): HasMany
    {
        return $this->hasMany(ActividadVersion::class, 'actividad_id');
    }

    public function versionPublicada(): HasOne
    {
        return $this->hasOne(ActividadVersion::class, 'actividad_id')
            ->ofMany(['id' => 'max'], fn ($consulta) => $consulta->whereNotNull('publicada_at'));
    }

    public function versionBorrador(): HasOne
    {
        return $this->hasOne(ActividadVersion::class, 'actividad_id')->whereNull('publicada_at');
    }

    public function esObligatoria(): bool
    {
        return $this->versionPublicada?->obligatoria ?? (bool) ($this->configuracion_json['obligatoria'] ?? false);
    }

}
