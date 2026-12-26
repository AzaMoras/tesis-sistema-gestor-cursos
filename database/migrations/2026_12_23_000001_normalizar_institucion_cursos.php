<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $discrepancias = $this->pertenencia()->where(function ($query): void {
            $query->whereNull('instituciones.id')
                ->orWhereNull('cursos.institucion_id')
                ->orWhereColumn('cursos.institucion_id', '<>', 'categorias_curso.institucion_id');
        })->count();

        if ($discrepancias > 0) {
            throw new RuntimeException("Normalización de cursos detenida: {$discrepancias} registros sin correspondencia institucional.");
        }

        if (DB::getDriverName() !== 'sqlite') {
            DB::statement('ALTER TABLE cursos
                DROP FOREIGN KEY cursos_institucion_id_foreign,
                DROP INDEX cursos_institucion_id_estado_index,
                DROP COLUMN institucion_id');

            return;
        }

        Schema::withoutForeignKeyConstraints(fn () => DB::transaction(function (): void {
            Schema::table('cursos', function (Blueprint $table): void {
                $table->dropIndex(['institucion_id', 'estado']);
                $table->dropForeign(['institucion_id']);
                $table->dropColumn('institucion_id');
            });
        }));
    }

    public function down(): void
    {
        if ($this->pertenencia()->whereNull('instituciones.id')->exists()) {
            throw new RuntimeException('Reversión de cursos detenida: hay cursos sin institución derivable.');
        }

        if (DB::getDriverName() !== 'sqlite') {
            $this->reconstruirInstitucion();
            DB::statement('ALTER TABLE cursos
                MODIFY COLUMN institucion_id BIGINT UNSIGNED NOT NULL AFTER id,
                ADD CONSTRAINT cursos_institucion_id_foreign FOREIGN KEY (institucion_id) REFERENCES instituciones (id) ON DELETE RESTRICT,
                ADD INDEX cursos_institucion_id_estado_index (institucion_id, estado)');

            return;
        }

        Schema::withoutForeignKeyConstraints(fn () => DB::transaction(function (): void {
            $this->reconstruirInstitucion();
            Schema::table('cursos', function (Blueprint $table): void {
                $table->foreignId('institucion_id')->change();
                $table->foreign('institucion_id')->references('id')->on('instituciones')->restrictOnDelete();
                $table->index(['institucion_id', 'estado']);
            });
        }));
    }

    private function pertenencia(): Builder
    {
        return DB::table('cursos')
            ->leftJoin('categorias_curso', 'categorias_curso.id', '=', 'cursos.categoria_id')
            ->leftJoin('instituciones', 'instituciones.id', '=', 'categorias_curso.institucion_id');
    }

    private function reconstruirInstitucion(): void
    {
        // Permite reintentar la reversión de MariaDB si se interrumpió tras añadir la columna.
        if (! Schema::hasColumn('cursos', 'institucion_id')) {
            Schema::table('cursos', fn (Blueprint $table) => $table->foreignId('institucion_id')->nullable());
        }

        DB::table('cursos')->update([
            'institucion_id' => DB::table('categorias_curso')->select('institucion_id')->whereColumn('categorias_curso.id', 'cursos.categoria_id'),
        ]);
    }
};
