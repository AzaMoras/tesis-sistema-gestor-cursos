<?php

namespace Tests\Feature;

use App\Models\Instructor;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use LogicException;
use Tests\Support\ServiceTestCase;

class PeriodosInstructorMigrationTest extends ServiceTestCase
{
    public function test_migra_asignaciones_y_sesiones_preexistentes_sin_inventar_datos(): void
    {
        // Las tablas están vacías y la suite usa exclusivamente SQLite :memory:.
        Schema::drop('grupo_instructor');
        Schema::drop('sesiones');
        (require database_path('migrations/2026_10_26_100018_create_grupo_instructor_table.php'))->up();
        (require database_path('migrations/2026_10_26_100019_create_sesiones_table.php'))->up();

        $instructor = $this->record(Instructor::class, [
            'user_id' => $this->userWithRole('instructor')->id, 'especialidad' => 'Mentoría',
        ]);
        $original = [
            'grupo_id' => $this->grupo->id, 'instructor_id' => $instructor->id,
            'funcion' => 'apoyo', 'fecha_asignacion' => '2026-10-26 10:11:12',
        ];
        DB::table('grupo_instructor')->insert($original);
        $sesion = DB::table('sesiones')->insertGetId([
            'grupo_id' => $this->grupo->id, 'titulo' => 'Sesión previa',
            'inicio_at' => '2026-10-26 12:00:00', 'fin_at' => '2026-10-26 13:00:00',
        ]);
        $asistencia = DB::table('asistencias')->insertGetId([
            'sesion_id' => $sesion, 'inscripcion_id' => $this->enrollment()->id, 'estado' => 'presente',
        ]);

        $periodos = require database_path('migrations/2026_12_06_000001_add_periodos_to_grupo_instructor.php');
        $sesiones = require database_path('migrations/2026_12_06_000002_add_instructor_to_sesiones.php');
        $periodos->up();
        $sesiones->up();

        $despues = (array) DB::table('grupo_instructor')->sole();
        self::assertSame($original, array_replace($original, array_intersect_key($despues, $original)));
        self::assertGreaterThan(0, $despues['id']);
        self::assertNull($despues['finalizada_at']);
        self::assertNull($despues['finalizada_por']);
        self::assertNull($despues['motivo_finalizacion']);
        self::assertSame(1, $despues['vigente_unico']);
        $this->assertDatabaseHas('sesiones', ['id' => $sesion, 'instructor_id' => null, 'titulo' => 'Sesión previa']);
        $this->assertDatabaseHas('asistencias', ['id' => $asistencia, 'sesion_id' => $sesion]);
        self::assertSame([], DB::select('PRAGMA foreign_key_check'));

        foreach ([$periodos, $sesiones] as $migracion) {
            try {
                $migracion->down();
                self::fail('La migración debe impedir una reversión que descarte historial.');
            } catch (LogicException $error) {
                self::assertStringStartsWith('Reversión detenida', $error->getMessage());
            }
        }
    }
}
