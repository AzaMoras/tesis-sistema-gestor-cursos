<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        if (DB::getDriverName() === 'sqlite') {
            DB::transaction(function (): void {
                DB::statement('ALTER TABLE sesiones ADD COLUMN instructor_id INTEGER NULL REFERENCES instructores(id) ON DELETE RESTRICT');
                DB::statement('CREATE INDEX sesiones_instructor_inicio_idx ON sesiones (instructor_id, inicio_at)');
            });

            return;
        }

        DB::statement(<<<'SQL'
            ALTER TABLE sesiones
                ADD instructor_id BIGINT UNSIGNED NULL,
                ADD INDEX sesiones_instructor_inicio_idx (instructor_id, inicio_at),
                ADD CONSTRAINT sesiones_instructor_fk FOREIGN KEY (instructor_id)
                    REFERENCES instructores (id) ON DELETE RESTRICT
            SQL);
    }

    public function down(): void
    {
        throw new LogicException('Reversión detenida: retirar instructor_id podría perder responsables históricos.');
    }
};
