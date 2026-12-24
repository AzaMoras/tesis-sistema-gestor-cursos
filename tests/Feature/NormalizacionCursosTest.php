<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;
use Tests\TestCase;

class NormalizacionCursosTest extends TestCase
{
    private const MIGRACION = 'database/migrations/2026_12_23_000001_normalizar_institucion_cursos.php';

    public function test_la_migracion_detecta_discrepancias_y_revierte_cursos_con_historial(): void
    {
        $nombre = pathinfo(self::MIGRACION, PATHINFO_FILENAME);
        $anteriores = array_filter(glob(database_path('migrations/*.php')), fn (string $ruta) => basename($ruta, '.php') < $nombre);
        self::assertSame(0, Artisan::call('migrate', ['--path' => array_values($anteriores), '--realpath' => true]));

        $institucion = DB::table('instituciones')->insertGetId(['nombre' => 'Centro', 'slug' => 'centro']);
        $ajena = DB::table('instituciones')->insertGetId(['nombre' => 'Otro centro', 'slug' => 'otro-centro']);
        $baja = '2026-12-20 12:00:00';
        $categoria = DB::table('categorias_curso')->insertGetId([
            'institucion_id' => $institucion, 'nombre' => 'Categoría histórica', 'slug' => 'historica', 'deleted_at' => $baja,
        ]);
        $datos = ['categoria_id' => $categoria, 'titulo' => 'Curso histórico', 'descripcion' => 'Descripción', 'deleted_at' => $baja];
        $curso = DB::table('cursos')->insertGetId($datos + ['institucion_id' => $ajena]);
        $edicion = DB::table('ediciones')->insertGetId([
            'curso_id' => $curso, 'clave' => 'HIST', 'fecha_inicio' => '2026-12-01', 'fecha_fin' => '2026-12-20',
        ]);

        try {
            Artisan::call('migrate', ['--path' => self::MIGRACION]);
            self::fail('La migración debe rechazar la pertenencia incongruente, incluso en un curso dado de baja.');
        } catch (RuntimeException $error) {
            self::assertStringContainsString('1 registros sin correspondencia institucional', $error->getMessage());
        }
        self::assertTrue(Schema::hasColumn('cursos', 'institucion_id'));
        $this->assertDatabaseHas('cursos', ['id' => $curso, 'institucion_id' => $ajena] + $datos);

        DB::table('cursos')->where('id', $curso)->update(['institucion_id' => $institucion]);
        self::assertSame(0, Artisan::call('migrate', ['--path' => self::MIGRACION]));
        self::assertFalse(Schema::hasColumn('cursos', 'institucion_id'));
        $this->assertDatabaseHas('cursos', ['id' => $curso] + $datos);
        $this->assertDatabaseHas('ediciones', ['id' => $edicion, 'curso_id' => $curso]);
        $nuevo = DB::table('cursos')->insertGetId(['titulo' => 'Posterior a la migración'] + $datos);

        $lote = DB::table('migrations')->where('migration', $nombre)->value('batch');
        self::assertNotNull($lote);
        $posterior = ['migration' => '2026_12_24_000001_migracion_posterior_de_prueba', 'batch' => $lote + 1];
        DB::table('migrations')->insert($posterior);
        self::assertSame(0, Artisan::call('migrate:rollback', ['--path' => self::MIGRACION, '--batch' => $lote]));
        $this->assertDatabaseMissing('migrations', ['migration' => $nombre]);
        $this->assertDatabaseHas('migrations', $posterior);
        $this->assertDatabaseHas('cursos', ['id' => $curso, 'institucion_id' => $institucion] + $datos);
        $this->assertDatabaseHas('cursos', ['id' => $nuevo, 'institucion_id' => $institucion]);
        $this->assertDatabaseHas('ediciones', ['id' => $edicion, 'curso_id' => $curso]);
        self::assertTrue(Schema::hasIndex('cursos', ['institucion_id', 'estado']));
        self::assertTrue(Schema::hasForeignKey('cursos', ['institucion_id']));
        self::assertEmpty(DB::select('PRAGMA foreign_key_check'));
    }
}
