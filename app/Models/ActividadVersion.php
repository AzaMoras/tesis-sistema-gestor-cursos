<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\DB;

class ActividadVersion extends Model
{
    protected $table = 'actividad_versiones';

    public $timestamps = false;

    protected function casts(): array
    {
        return [
            'obligatoria' => 'boolean', 'puntaje_maximo' => 'decimal:2', 'ponderacion' => 'decimal:2',
            'intentos_maximos' => 'integer', 'plazo_dias' => 'integer', 'minutos' => 'integer', 'publicada_at' => 'datetime',
        ];
    }

    public function actividad(): BelongsTo
    {
        return $this->belongsTo(Actividad::class)->withTrashed();
    }

    /** Las claves son IDs de preguntas; las opciones se numeran dentro de cada pregunta. */
    public function preguntas(bool $bloquear = false): array
    {
        $filas = DB::table('actividad_preguntas as p')->join('actividad_opciones as o', 'o.pregunta_id', '=', 'p.id')
            ->where('p.version_id', $this->id)->orderBy('p.posicion')->orderBy('o.posicion')
            ->when($bloquear, fn ($consulta) => $consulta->sharedLock())
            ->get(['p.id', 'p.enunciado', 'o.posicion', 'o.texto', 'o.correcta']);
        $preguntas = [];
        foreach ($filas as $fila) {
            $preguntas[$fila->id]['enunciado'] = $fila->enunciado;
            $preguntas[$fila->id]['opciones'][$fila->posicion] = $fila->texto;
            if ($fila->correcta) {
                $preguntas[$fila->id]['correcta'] = $fila->posicion;
            }
        }

        return $preguntas;
    }

    public function datosFormulario(): array
    {
        $datos = $this->only(['instrucciones', 'criterios', 'formato', 'obligatoria', 'minutos']);
        $datos['preguntas'] = array_values(array_map(fn ($pregunta) => [
            'enunciado' => $pregunta['enunciado'], 'correcta' => $pregunta['correcta'],
            'a' => $pregunta['opciones'][1], 'b' => $pregunta['opciones'][2], 'c' => $pregunta['opciones'][3],
        ], $this->preguntas()));

        return $datos;
    }
}
