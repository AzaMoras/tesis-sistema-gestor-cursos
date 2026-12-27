<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('actividad_versiones', function (Blueprint $table) {
            $table->id();
            $table->foreignId('actividad_id')->constrained('actividades')->restrictOnDelete();
            $table->string('titulo', 180);
            $table->text('instrucciones');
            $table->text('criterios')->nullable();
            $table->string('formato', 15);
            $table->boolean('obligatoria');
            $table->decimal('puntaje_maximo', 8, 2);
            $table->decimal('ponderacion', 5, 2);
            $table->unsignedSmallInteger('intentos_maximos');
            $table->unsignedSmallInteger('plazo_dias')->nullable();
            $table->unsignedSmallInteger('minutos');
            $table->timestamp('publicada_at')->nullable();
            $table->unique(['actividad_id', 'id'], 'av_actividad_version_uq');
        });

        Schema::create('actividad_preguntas', function (Blueprint $table) {
            $table->id();
            $table->foreignId('version_id')->constrained('actividad_versiones')->restrictOnDelete();
            $table->unsignedSmallInteger('posicion');
            $table->string('enunciado', 500);
            $table->unique(['version_id', 'posicion']);
        });

        Schema::create('actividad_opciones', function (Blueprint $table) {
            $table->foreignId('pregunta_id')->constrained('actividad_preguntas')->restrictOnDelete();
            $table->unsignedSmallInteger('posicion');
            $table->string('texto', 250);
            $table->boolean('correcta');
            $table->primary(['pregunta_id', 'posicion']);
        });

        Schema::table('entregas', function (Blueprint $table) {
            $table->foreignId('actividad_version_id')->nullable();
            $table->index(['actividad_id', 'actividad_version_id'], 'entrega_actividad_version_idx');
            $table->foreign(['actividad_id', 'actividad_version_id'], 'entrega_actividad_version_fk')
                ->references(['actividad_id', 'id'])->on('actividad_versiones')->restrictOnDelete();
        });

        Schema::create('entrega_respuestas', function (Blueprint $table) {
            $table->foreignId('entrega_id')->constrained('entregas')->restrictOnDelete();
            $table->unsignedBigInteger('pregunta_id');
            $table->unsignedSmallInteger('opcion');
            $table->primary(['entrega_id', 'pregunta_id']);
            $table->foreign(['pregunta_id', 'opcion'])->references(['pregunta_id', 'posicion'])
                ->on('actividad_opciones')->restrictOnDelete();
        });

        foreach (['UPDATE' => 'u', 'DELETE' => 'd'] as $evento => $sigla) {
            $this->proteger('av_inmutable_'.$sigla, $evento, 'actividad_versiones', 'OLD.publicada_at IS NOT NULL');
        }
        foreach (['INSERT' => 'i', 'UPDATE' => 'u', 'DELETE' => 'd'] as $evento => $sigla) {
            foreach (['actividad_preguntas' => 'ap', 'actividad_opciones' => 'ao'] as $tabla => $prefijo) {
                $filas = match ($evento) {
                    'INSERT' => ['NEW'], 'DELETE' => ['OLD'], default => ['OLD', 'NEW'],
                };
                $publicadas = array_map(fn ($fila) => $tabla === 'actividad_preguntas'
                    ? "v.id = {$fila}.version_id"
                    : "v.id = (SELECT p.version_id FROM actividad_preguntas p WHERE p.id = {$fila}.pregunta_id)", $filas);
                $this->proteger($prefijo.'_inmutable_'.$sigla, $evento, $tabla,
                    'EXISTS (SELECT 1 FROM actividad_versiones v WHERE v.publicada_at IS NOT NULL AND ('.implode(' OR ', $publicadas).'))');
            }
        }

        // Los disparadores deben leer el estado actual incluso si la transacción ya abrió una instantánea.
        $lecturaActual = DB::getDriverName() === 'mariadb' ? ' LOCK IN SHARE MODE' : '';
        $borrador = "NEW.actividad_version_id IS NOT NULL AND NOT EXISTS (SELECT 1 FROM actividad_versiones v
            WHERE v.id = NEW.actividad_version_id AND v.publicada_at IS NOT NULL$lecturaActual)";
        $this->proteger('entrega_version_i', 'INSERT', 'entregas', $borrador);
        $this->proteger('entrega_version_u', 'UPDATE', 'entregas', "($borrador) OR
            (OLD.actividad_version_id IS NOT NULL AND (NEW.actividad_version_id IS NULL OR NEW.actividad_version_id <> OLD.actividad_version_id))");

        $fueraDeVersion = "NOT EXISTS (SELECT 1 FROM entregas e JOIN actividad_preguntas p ON p.version_id = e.actividad_version_id
            WHERE e.id = NEW.entrega_id AND p.id = NEW.pregunta_id$lecturaActual)";
        $this->proteger('respuesta_version_i', 'INSERT', 'entrega_respuestas', $fueraDeVersion);
        $this->proteger('respuesta_version_u', 'UPDATE', 'entrega_respuestas', $fueraDeVersion);
    }

    private function proteger(string $nombre, string $evento, string $tabla, string $condicion): void
    {
        $mensaje = "'La version academica es inmutable o no corresponde al intento.'";
        DB::unprepared(DB::getDriverName() === 'sqlite'
            ? "CREATE TRIGGER $nombre BEFORE $evento ON $tabla WHEN $condicion BEGIN SELECT RAISE(ABORT, $mensaje); END"
            : "CREATE TRIGGER $nombre BEFORE $evento ON $tabla FOR EACH ROW BEGIN IF $condicion THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = $mensaje; END IF; END");
    }

    public function down(): void
    {
        if (DB::table('actividad_versiones')->exists()) {
            throw new RuntimeException('La reversión perdería revisiones académicas. Restaure una copia previa en aislamiento antes de revertir.');
        }

        DB::unprepared('DROP TRIGGER IF EXISTS entrega_version_i');
        DB::unprepared('DROP TRIGGER IF EXISTS entrega_version_u');
        Schema::dropIfExists('entrega_respuestas');
        Schema::table('entregas', fn (Blueprint $table) => $table->dropForeign(DB::getDriverName() === 'sqlite'
            ? ['actividad_id', 'actividad_version_id'] : 'entrega_actividad_version_fk'));
        Schema::table('entregas', fn (Blueprint $table) => $table->dropIndex('entrega_actividad_version_idx'));
        Schema::table('entregas', fn (Blueprint $table) => $table->dropColumn('actividad_version_id'));
        Schema::dropIfExists('actividad_opciones');
        Schema::dropIfExists('actividad_preguntas');
        Schema::dropIfExists('actividad_versiones');
    }
};
