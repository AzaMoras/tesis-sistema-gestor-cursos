<?php

namespace Tests\Feature;

use App\Models\Curso;
use App\Models\Edicion;
use App\Models\Grupo;
use App\Models\Inscripcion;
use App\Models\Institucion;
use App\Models\MaterialCurso;
use App\Models\ModuloCurso;
use App\Models\User;
use Database\Seeders\DemostracionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Tests\TestCase;

final class DemostracionPortalesTest extends TestCase
{
    use RefreshDatabase;

    public function test_seeder_es_idempotente_y_no_reescribe_historial_ni_credenciales(): void
    {
        $this->ejecutarSeeder();
        $this->assertDatabaseCount('instituciones', 2);
        $this->assertDatabaseCount('users', 9);
        $this->assertDatabaseCount('usuario_rol_global', 0);
        $this->assertDatabaseCount('cursos', 7);
        $this->assertDatabaseCount('ediciones', 7);
        $this->assertDatabaseCount('grupos', 7);
        $this->assertDatabaseCount('modulos_curso', 21);
        $this->assertDatabaseCount('materiales_curso', 21);
        $this->assertDatabaseCount('grupo_instructor', 3);
        $this->assertDatabaseCount('inscripciones', 3);
        $this->assertDatabaseCount('pagos', 0);
        $this->assertDatabaseHas('inscripciones', ['estado' => 'cancelada']);
        $this->assertDatabaseHas('instructores', ['estado_validacion' => 'validado', 'validado_por' => $this->cuenta('admin')->id]);

        $usuario = $this->cuenta('admin');
        $hash = $usuario->password;
        $curso = Curso::query()->orderBy('id')->firstOrFail();
        $curso->forceFill(['titulo' => 'Título editado tras la carga'])->saveOrFail();
        $eventos = DB::table('bitacora')->count();
        $this->ejecutarSeeder();

        $this->assertSame($hash, $usuario->fresh()->password);
        $this->assertSame('Título editado tras la carga', $curso->fresh()->titulo);
        $this->assertDatabaseCount('inscripciones', 3);
        $this->assertDatabaseCount('bitacora', $eventos);
        $this->assertSame([], DB::select('PRAGMA foreign_key_check'));
    }

    public function test_seeder_rechaza_una_base_con_una_cuenta_preexistente(): void
    {
        $usuario = User::factory()->create();

        try {
            $this->ejecutarSeeder();
            $this->fail('El Seeder debe rechazar bases ajenas.');
        } catch (RuntimeException $exception) {
            $this->assertStringContainsString('base aislada sin usuarios', $exception->getMessage());
        }

        $this->assertDatabaseCount('users', 1);
        $this->assertDatabaseCount('instituciones', 0);
        $this->assertSame($usuario->password, $usuario->fresh()->password);
    }

    public function test_publicacion_inscripcion_aula_y_cancelacion_comparten_registros_y_respetan_roles(): void
    {
        $this->ejecutarSeeder();
        $institucion = Institucion::where('slug', DemostracionSeeder::CENTRO)->sole();
        $gestion = '/gestion/'.$institucion->id;
        $admin = $this->cuenta('admin');
        $participante = $this->cuenta('participante4');
        $titulo = 'Curso publicado desde gestión';

        $this->actingAs($admin)->post($gestion.'/cursos', [
            'categoria_id' => $institucion->categorias()->firstOrFail()->id,
            'titulo' => $titulo,
            'descripcion' => 'Recorrido de prueba entre portales.',
            'objetivos' => 'Comprobar que todas las vistas usan la misma oferta.',
        ])->assertRedirect($gestion.'/cursos')->assertSessionHasNoErrors();
        $curso = Curso::where('titulo', $titulo)->sole();
        $this->get('/cursos/'.$curso->id)->assertNotFound();
        $this->get('/cursos?q=Curso+publicado+desde+gesti%C3%B3n')->assertSee('0 resultados');
        $this->post($gestion.'/ediciones', [
            'curso_id' => $curso->id, 'clave' => 'FLUJO-01', 'modalidad' => 'autogestionado',
            'fecha_inicio' => today()->toDateString(), 'fecha_fin' => today()->addMonth()->toDateString(),
            'precio' => '0.00', 'moneda' => 'MXN',
        ])->assertRedirect()->assertSessionHasNoErrors();
        $edicion = Edicion::where('curso_id', $curso->id)->sole();
        $this->post($gestion.'/grupos', [
            'edicion_id' => $edicion->id, 'codigo' => 'FLUJO-G01', 'cupo_maximo' => 1,
        ])->assertRedirect()->assertSessionHasNoErrors();
        $grupo = Grupo::where('edicion_id', $edicion->id)->sole();

        $contenido = $gestion.'/cursos/'.$curso->id.'/contenido';
        $this->post($contenido.'/modulos', [
            'titulo' => 'Módulo de trazabilidad', 'orden' => 1, 'obligatorio' => true,
        ])->assertRedirect()->assertSessionHasNoErrors();
        $modulo = ModuloCurso::where('curso_id', $curso->id)->sole();
        $baseMateriales = $contenido.'/modulos/'.$modulo->id.'/materiales';
        $this->post($baseMateriales, [
            'titulo' => 'Lectura privada del flujo', 'url_externa' => 'https://developer.mozilla.org/es/',
            'tipo' => 'enlace', 'orden' => 1,
        ])->assertRedirect()->assertSessionHasNoErrors();
        $material = MaterialCurso::where('modulo_id', $modulo->id)->sole();
        $this->post($baseMateriales.'/'.$material->id.'/publicar')->assertRedirect()->assertSessionHasNoErrors();
        foreach (['cursos' => $curso, 'ediciones' => $edicion, 'grupos' => $grupo] as $tipo => $modelo) {
            $this->post($gestion.'/'.$tipo.'/'.$modelo->id.'/publicar')->assertRedirect()->assertSessionHasNoErrors();
        }

        $this->actingAs($participante)->get('/cursos?q=Curso+publicado+desde+gesti%C3%B3n')->assertOk()
            ->assertSee('1 resultado')->assertSee('/cursos/'.$curso->id);
        $this->get('/cursos/'.$curso->id)->assertOk()->assertSee('FLUJO-G01')->assertDontSee($material->titulo);
        $this->post('/cursos/'.$curso->id.'/grupos/'.$grupo->id.'/inscripcion', ['confirmacion' => '1'])->assertRedirect('/mis-cursos');
        $inscripcion = Inscripcion::where('grupo_id', $grupo->id)->sole();
        $aula = '/mis-cursos/'.$inscripcion->id.'/aula';
        $this->assertSame($participante->participante->id, $inscripcion->participante_id);
        $this->get('/mis-cursos')->assertOk()->assertSee($titulo)->assertSee($aula);
        $this->get($aula)->assertOk()->assertSee($modulo->titulo)->assertSee($material->titulo);
        $this->get('/administracion-global')->assertForbidden();
        $this->actingAs($this->cuenta('participante1'))->get($aula)->assertNotFound();

        $rutaGrupo = $gestion.'/grupos/'.$grupo->id;
        $cancelar = $rutaGrupo.'/inscripciones/'.$inscripcion->id.'/cancelar';
        $this->actingAs($this->cuenta('admin-horizonte'))->get($rutaGrupo)->assertForbidden();
        $this->post($cancelar, ['confirmacion' => '1', 'motivo' => 'Intento de otra institución'])->assertForbidden();
        $this->actingAs($this->cuenta('coordinacion'))->get($gestion.'/cursos')->assertOk();
        $this->post($cancelar, ['confirmacion' => '1', 'motivo' => 'Intento sin permiso'])->assertForbidden();

        $instructor = $this->cuenta('instructor1');
        $this->assertSame('validado', $instructor->instructor->estado_validacion);
        $this->assertTrue($instructor->instructor->grupos()->exists());
        $this->actingAs($instructor)->get('/mi-cuenta')->assertOk();
        $this->get($gestion.'/panel')->assertForbidden();
        $this->post($gestion.'/cursos/'.$curso->id.'/publicar')->assertForbidden();
        $this->get($aula)->assertForbidden();

        $this->actingAs($admin)->get($rutaGrupo)->assertOk()->assertSee($participante->name)->assertSee('Confirmada');
        $this->get($cancelar)->assertOk();
        $this->post($cancelar, ['confirmacion' => '1', 'motivo' => 'Cancelación comprobada desde gestión'])->assertRedirect();
        $this->assertSame('cancelada', $inscripcion->fresh()->estado);
        $this->assertDatabaseHas('bitacora', [
            'accion' => 'inscripciones.cancelar', 'registro_id' => $inscripcion->id, 'institucion_id' => $institucion->id,
        ]);
        $this->get($rutaGrupo.'?estado=cancelada')->assertOk()->assertSee($participante->name);
        $this->actingAs($participante)->get('/mis-cursos')->assertOk()->assertSee($titulo)->assertSee('Estado de inscripción: cancelada');
        $this->get($aula)->assertForbidden()->assertDontSee($material->titulo);
    }

    private function ejecutarSeeder(): void
    {
        $anterior = getenv('AULA_VERDE_DEMO_SEED');
        putenv('AULA_VERDE_DEMO_SEED=1');
        try {
            $this->seed(DemostracionSeeder::class);
        } finally {
            putenv($anterior === false ? 'AULA_VERDE_DEMO_SEED' : 'AULA_VERDE_DEMO_SEED='.$anterior);
        }
    }

    private function cuenta(string $alias): User
    {
        return User::where('email', $alias.DemostracionSeeder::DOMINIO)->sole();
    }
}
