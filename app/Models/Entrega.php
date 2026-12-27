<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Entrega extends Model
{
    protected $table = 'entregas';

    protected $fillable = [
        'respuestas_json',
    ];

    protected function casts(): array
    {
        return [
            'numero_intento' => 'integer',
            'respuestas_json' => 'array',
            'fecha_entrega' => 'datetime',
        ];
    }

    public function actividad(): BelongsTo
    {
        return $this->belongsTo(Actividad::class, 'actividad_id');
    }

    public function inscripcion(): BelongsTo
    {
        return $this->belongsTo(Inscripcion::class, 'inscripcion_id');
    }

    public function evaluacion(): HasOne
    {
        return $this->hasOne(Evaluacion::class, 'entrega_id');
    }

    public function versionActividad(): BelongsTo
    {
        return $this->belongsTo(ActividadVersion::class, 'actividad_version_id');
    }

    public function limiteIntento(): ?CarbonImmutable
    {
        $limite = $this->respuestas_json['limite'] ?? null;

        return $limite === null ? null : CarbonImmutable::parse($limite);
    }

    public function intentoAbierto(): bool
    {
        if ($this->estado !== 'en_curso' || now()->lt($this->fecha_entrega)) {
            return false;
        }

        $limite = $this->limiteIntento();

        return $limite ? now()->lt($limite) : $this->actividad_version_id !== null;
    }

}
