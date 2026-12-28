<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class RequisitoInterno extends Model
{
    protected $table = 'requisitos_internos';

    public $timestamps = false;

    public function grupo(): BelongsTo
    {
        return $this->belongsTo(Grupo::class, 'grupo_origen_id')->withTrashed();
    }

    public function modulo(): BelongsTo
    {
        return $this->belongsTo(ModuloCurso::class, 'modulo_origen_id')->withTrashed();
    }

    public function versiones(): BelongsToMany
    {
        return $this->belongsToMany(ActividadVersion::class, 'requisito_interno_versiones', 'requisito_interno_id', 'actividad_version_id');
    }
}
