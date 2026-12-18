<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

final class EvidenciaRequisito extends Model
{
    protected $table = 'evidencias_requisito';

    protected $hidden = ['ruta'];

    public function curso(): BelongsTo
    {
        return $this->belongsTo(Curso::class);
    }

    public function requisito(): BelongsTo
    {
        return $this->belongsTo(Requisito::class);
    }
}
