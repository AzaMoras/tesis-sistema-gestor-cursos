<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOneThrough;

class Curso extends Model
{
    use SoftDeletes;

    protected $table = 'cursos';

    protected $fillable = [
        'titulo',
        'descripcion',
        'objetivos',
    ];

    public function institucion(): HasOneThrough
    {
        return $this->hasOneThrough(Institucion::class, CategoriaCurso::class, 'id', 'id', 'categoria_id', 'institucion_id')
            ->withTrashedParents();
    }

    public function getInstitucionIdAttribute(): ?int
    {
        return $this->categoria?->institucion_id ?? $this->categoria()->withTrashed()->value('institucion_id');
    }

    public function scopeDeInstitucion(Builder $query, int $institucion, bool $incluirCategoriasEliminadas = true): Builder
    {
        // Los reportes y el historial conservan la pertenencia de las categorías dadas de baja.
        return $query->whereHas('categoria', fn (Builder $categoria) => $categoria->withTrashed($incluirCategoriasEliminadas)
            ->where('categorias_curso.institucion_id', $institucion));
    }

    public function categoria(): BelongsTo
    {
        return $this->belongsTo(CategoriaCurso::class, 'categoria_id');
    }

    public function ediciones(): HasMany
    {
        return $this->hasMany(Edicion::class, 'curso_id');
    }

    public function modulos(): HasMany
    {
        return $this->hasMany(ModuloCurso::class, 'curso_id');
    }

    /** Relación de consulta con la pertenencia resuelta por curso, módulo o grupo. */
    public function actividades(): HasMany
    {
        $actividad = $this->newRelatedInstance(Actividad::class);

        return new class(
            $actividad->newQuery()->fromSub(Actividad::consultaConCurso(), 'actividades'),
            $this,
            $actividad->qualifyColumn('curso_resuelto_id'),
            $this->getKeyName(),
        ) extends HasMany
        {
            public function getRelationExistenceQuery(Builder $query, Builder $parentQuery, $columns = ['*'])
            {
                // Eloquent construye una consulta nueva para las comprobaciones de existencia y los conteos.
                $query->fromSub(Actividad::consultaConCurso(), 'actividades');

                return parent::getRelationExistenceQuery($query, $parentQuery, $columns);
            }
        };
    }

    public function requisitos(): BelongsToMany
    {
        return $this->belongsToMany(Requisito::class, 'curso_requisito', 'curso_id', 'requisito_id')
            ->using(CursoRequisito::class)
            ->withPivot('obligatorio');
    }

}
