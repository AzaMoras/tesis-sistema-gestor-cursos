<?php

namespace Tests\Feature;

use App\Models\Actividad;
use App\Models\Curso;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Tests\TestCase;

class NormalizacionActividadesTest extends TestCase
{
    private const MIGRACION = 'database/migrations/2026_12_23_000002_normalizar_curso_actividades.php';

    public function test_coteja_normaliza_y_revierte_las_cuatro_formas_de_pertenencia(): void
    {
        $nombre = pathinfo(self::MIGRACION, PATHINFO_FILENAME);
        $anteriores = array_filter(glob(database_path('migrations/*.php')), fn (string $ruta) => basename($ruta, '.php') < $nombre);
        self::assertSame(0, Artisan::call('migrate', ['--path' => array_values($anteriores), '--realpath' => true]));

        $institucion = DB::table('instituciones')->insertGetId(['nombre' => 'Centro', 'slug' => 'centro']);
        $categoria = DB::table('categorias_curso')->insertGetId(['institucion_id' => $institucion, 'nombre' => 'Cursos', 'slug' => 'cursos']);
        $datosCurso = ['categoria_id' => $categoria, 'descripcion' => 'Curso de prueba'];
        $curso = DB::table('cursos')->insertGetId(['titulo' => 'Curso 1'] + $datosCurso);
        $otroCurso = DB::table('cursos')->insertGetId(['titulo' => 'Curso 2'] + $datosCurso);
        $datosEdicion = ['clave' => 'E01', 'fecha_inicio' => '2026-12-01', 'fecha_fin' => '2026-12-20'];
        $edicion = DB::table('ediciones')->insertGetId(['curso_id' => $curso] + $datosEdicion);
        $otraEdicion = DB::table('ediciones')->insertGetId(['curso_id' => $otroCurso] + $datosEdicion);
        $grupo = DB::table('grupos')->insertGetId(['edicion_id' => $edicion, 'codigo' => 'G01']);
        $baja = '2026-12-21 12:00:00';
        $modulo = DB::table('modulos_curso')->insertGetId(['curso_id' => $curso, 'titulo' => 'M1', 'orden' => 1, 'deleted_at' => $baja]);
        $otroModulo = DB::table('modulos_curso')->insertGetId(['curso_id' => $otroCurso, 'titulo' => 'M2', 'orden' => 1]);

        $datos = ['curso_id' => $curso, 'titulo' => 'Actividad de prueba', 'tipo' => 'tarea'];
        $directa = DB::table('actividades')->insertGetId($datos);
        $porModulo = DB::table('actividades')->insertGetId(['modulo_id' => $modulo] + $datos);
        $porGrupo = DB::table('actividades')->insertGetId(['grupo_id' => $grupo] + $datos);
        $historica = DB::table('actividades')->insertGetId(['modulo_id' => $otroModulo, 'grupo_id' => $grupo, 'deleted_at' => $baja] + $datos);

        $usuario = DB::table('users')->insertGetId(['name' => 'Participante', 'email' => 'actividad@example.test', 'password' => 'solo-fixture']);
        $participante = DB::table('participantes')->insertGetId(['user_id' => $usuario, 'fecha_alta' => $baja]);
        $inscripcion = DB::table('inscripciones')->insertGetId(['participante_id' => $participante, 'grupo_id' => $grupo]);
        $entrega = DB::table('entregas')->insertGetId(['actividad_id' => $historica, 'inscripcion_id' => $inscripcion, 'fecha_entrega' => $baja]);
        $evaluacion = DB::table('evaluaciones')->insertGetId(['entrega_id' => $entrega, 'calificacion' => 92, 'fecha_evaluacion' => $baja]);

        try {
            Artisan::call('migrate', ['--path' => self::MIGRACION]);
            self::fail('La migración debió detenerse ante el módulo ajeno de una actividad histórica.');
        } catch (RuntimeException $error) {
            self::assertStringContainsString('1 registros con pertenencia inconsistente', $error->getMessage());
        }
        $this->assertDatabaseHas('actividades', ['id' => $historica, 'curso_id' => $curso, 'modulo_id' => $otroModulo, 'deleted_at' => $baja]);

        DB::table('actividades')->where('id', $historica)->update(['modulo_id' => $modulo]);
        self::assertSame(0, Artisan::call('migrate', ['--path' => self::MIGRACION]));
        $this->assertDatabaseHas('actividades', ['id' => $directa, 'curso_id' => $curso]);
        self::assertSame(3, DB::table('actividades')->whereNull('curso_id')->count());
        self::assertSame([$directa, $porModulo, $porGrupo, $historica],
            Actividad::withTrashed()->deCurso($curso)->orderBy('id')->pluck('id')->all());
        self::assertSame([$directa, $porModulo, $porGrupo], Curso::with('actividades')->findOrFail($curso)->actividades->modelKeys());
        self::assertFalse(Actividad::query()->deCurso($otroCurso)->exists());
        self::assertSame([$curso], Curso::whereHas('actividades', fn ($consulta) => $consulta->whereNotNull('grupo_id'))->pluck('id')->all());
        self::assertSame([$curso => 3, $otroCurso => 0],
            Curso::withCount('actividades')->orderBy('id')->pluck('actividades_count', 'id')->all());

        $this->rechaza(fn () => DB::table('actividades')->insert(['titulo' => 'Sin pertenencia', 'tipo' => 'tarea']));
        $this->rechaza(fn () => DB::table('actividades')->where('id', $directa)->update(['modulo_id' => $modulo]));
        $this->rechaza(fn () => DB::table('actividades')->where('id', $porGrupo)->update(['modulo_id' => $otroModulo]));
        $this->rechaza(fn () => DB::table('modulos_curso')->where('id', $modulo)->update(['curso_id' => $otroCurso, 'orden' => 2]));
        $this->rechaza(fn () => DB::table('grupos')->where('id', $grupo)->update(['edicion_id' => $otraEdicion]));
        $this->rechaza(fn () => DB::table('ediciones')->where('id', $edicion)->update(['curso_id' => $otroCurso, 'clave' => 'E02']));
        $nueva = DB::table('actividades')->insertGetId(['curso_id' => null, 'modulo_id' => $modulo, 'grupo_id' => $grupo] + $datos);

        $lote = DB::table('migrations')->where('migration', $nombre)->value('batch');
        self::assertNotNull($lote);
        self::assertSame(0, Artisan::call('migrate:rollback', ['--path' => self::MIGRACION, '--batch' => $lote]));
        $this->assertDatabaseMissing('migrations', ['migration' => $nombre]);
        $this->assertDatabaseHas('migrations', ['migration' => '2026_12_23_000001_normalizar_institucion_cursos']);
        self::assertSame(5, DB::table('actividades')->where('curso_id', $curso)->count());
        $this->assertDatabaseHas('actividades', ['id' => $nueva, 'curso_id' => $curso, 'modulo_id' => $modulo, 'grupo_id' => $grupo]);
        $this->assertDatabaseHas('actividades', ['id' => $historica, 'deleted_at' => $baja]);
        $this->assertDatabaseHas('entregas', ['id' => $entrega, 'actividad_id' => $historica]);
        $this->assertDatabaseHas('evaluaciones', ['id' => $evaluacion, 'entrega_id' => $entrega, 'calificacion' => 92]);
        self::assertEmpty(DB::select('PRAGMA foreign_key_check'));
    }

    private function rechaza(callable $escritura): void
    {
        try {
            $escritura();
            self::fail('La base debe rechazar la pertenencia inconsistente.');
        } catch (QueryException $error) {
            self::assertStringContainsString('La pertenencia de la actividad o de su contexto es inconsistente.', $error->getMessage());
        }
    }
}
