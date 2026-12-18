<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (DB::getDriverName() !== 'sqlite') {
            DB::statement(<<<'SQL'
                ALTER TABLE grupo_instructor
                    DROP PRIMARY KEY,
                    ADD id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
                    ADD finalizada_at TIMESTAMP NULL DEFAULT NULL,
                    ADD finalizada_por BIGINT UNSIGNED NULL,
                    ADD motivo_finalizacion VARCHAR(500) NULL,
                    ADD vigente_unico TINYINT GENERATED ALWAYS AS
                        (CASE WHEN finalizada_at IS NULL THEN 1 ELSE NULL END) STORED,
                    ADD INDEX gi_grupo_periodos_idx (grupo_id, fecha_asignacion),
                    ADD INDEX gi_instructor_periodos_idx (instructor_id, finalizada_at),
                    ADD UNIQUE INDEX gi_periodo_vigente_uq (grupo_id, instructor_id, vigente_unico),
                    ADD CONSTRAINT gi_finalizada_por_fk FOREIGN KEY (finalizada_por)
                        REFERENCES users (id) ON DELETE RESTRICT
                SQL);

            return;
        }

        DB::transaction(function (): void {
            // SQLite no permite sustituir la PK con ALTER. No hay FK entrantes al pivote.
            Schema::create('grupo_instructor_periodos_temporal', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('grupo_id')->constrained('grupos')->restrictOnDelete();
                $table->foreignId('instructor_id')->constrained('instructores')->restrictOnDelete();
                $table->string('funcion', 40)->default('principal');
                $table->timestamp('fecha_asignacion')->useCurrent();
                $table->timestamp('finalizada_at')->nullable();
                $table->foreignId('finalizada_por')->nullable()->constrained('users', indexName: 'gi_finalizada_por_fk')->restrictOnDelete();
                $table->string('motivo_finalizacion', 500)->nullable();
                $table->unsignedTinyInteger('vigente_unico')->nullable()
                    ->storedAs('CASE WHEN finalizada_at IS NULL THEN 1 ELSE NULL END');
                $table->index(['grupo_id', 'fecha_asignacion'], 'gi_grupo_periodos_idx');
                $table->index(['instructor_id', 'finalizada_at'], 'gi_instructor_periodos_idx');
                $table->unique(['grupo_id', 'instructor_id', 'vigente_unico'], 'gi_periodo_vigente_uq');
            });

            $columnas = ['grupo_id', 'instructor_id', 'funcion', 'fecha_asignacion'];
            DB::table('grupo_instructor_periodos_temporal')->insertUsing(
                $columnas,
                DB::table('grupo_instructor')->select($columnas)->orderBy('grupo_id')->orderBy('instructor_id'),
            );
            Schema::drop('grupo_instructor');
            Schema::rename('grupo_instructor_periodos_temporal', 'grupo_instructor');
        });
    }

    public function down(): void
    {
        throw new LogicException('Reversión detenida: el esquema antiguo no conserva períodos ni identificadores de auditoría.');
    }
};
