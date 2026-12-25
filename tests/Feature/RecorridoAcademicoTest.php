<?php

namespace Tests\Feature;

use App\Models\Actividad;
use App\Models\Asistencia;
use App\Models\Constancia;
use App\Models\Entrega;
use App\Models\Grupo;
use App\Models\ModuloCurso;
use App\Models\Sesion;
use App\Services\ConstanciaService;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Tests\Support\ServiceTestCase;

final class RecorridoAcademicoTest extends ServiceTestCase
{
    public function test_publica_presenta_califica_y_emite_pdf_del_titular(): void
    {
        Storage::fake('local');
        $id = $this->institucion->id;
        $grupo = $this->grupo->id;
        $this->grupo->edicion->forceFill(['modalidad' => 'acompanada', 'calificacion_minima' => 70, 'asistencia_minima' => 50])->save();
        foreach (['cursos.gestionar', 'inscripciones.gestionar', 'evaluaciones.calificar', 'constancias.emitir'] as $permiso) {
            $this->grant($this->admin, $permiso);
        }
        $inscripcion = $this->enrollment(['acceso_inicia_at' => now()->subHours(3), 'acceso_vence_at' => now()->addDay()]);
        $actividad = $this->publicarFinal('Conocimientos', 1);
        $otra = $this->publicarFinal('Aplicación', 2);
        $this->actingAs($this->participante->usuario)->get(route('aula.actividades', $inscripcion->id))
            ->assertOk()->assertDontSee('Pregunta reservada');

        $ruta = route('aula.actividades.entregar', [$inscripcion->id, $actividad->id]);
        $this->postJson($ruta, ['opciones' => [2]])->assertUnprocessable();
        $this->post(route('aula.actividades.iniciar', [$inscripcion->id, $actividad->id]))->assertRedirect();
        $this->get(route('aula.actividades', $inscripcion->id))->assertOk()->assertSee('Pregunta reservada')->assertDontSee('correcta');
        $this->post($ruta, $this->respuesta($actividad, $inscripcion->id, 1))->assertRedirect()->assertSessionHasNoErrors();
        $this->post(route('aula.actividades.iniciar', [$inscripcion->id, $actividad->id]))->assertRedirect();
        $this->post($ruta, $this->respuesta($actividad, $inscripcion->id, 2))->assertRedirect()->assertSessionHasNoErrors();
        $this->post(route('aula.actividades.iniciar', [$inscripcion->id, $otra->id]))->assertRedirect();
        $this->post(route('aula.actividades.entregar', [$inscripcion->id, $otra->id]), $this->respuesta($otra, $inscripcion->id, 2))
            ->assertRedirect()->assertSessionHasNoErrors();
        $this->assertDatabaseCount('evaluaciones', 3);
        $this->assertDatabaseHas('evaluaciones', ['tipo_calificacion' => 'automatica', 'calificacion' => 0]);
        $this->assertDatabaseHas('evaluaciones', ['tipo_calificacion' => 'automatica', 'calificacion' => 100]);

        $emision = route('gestion.inscripciones.constancia', [$id, $grupo, $inscripcion->id]);
        $this->post($emision)->assertForbidden();
        $this->actingAs($this->admin)->postJson($emision)->assertUnprocessable();
        $sesion = $this->record(Sesion::class, ['grupo_id' => $grupo, 'titulo' => 'Sesión en vigencia', 'estado' => 'realizada',
            'inicio_at' => now()->subHours(2), 'fin_at' => now()->subHour()]);
        $asistencia = $this->record(Asistencia::class, ['sesion_id' => $sesion->id, 'inscripcion_id' => $inscripcion->id,
            'estado' => 'justificada', 'fecha_registro' => now()->subMinutes(40), 'registrado_por' => $this->admin->id]);
        $this->record(Sesion::class, ['grupo_id' => $grupo, 'titulo' => 'Anterior al acceso', 'estado' => 'realizada',
            'inicio_at' => now()->subHours(4), 'fin_at' => now()->subHours(3)->subMinute()]);
        $this->postJson($emision)->assertUnprocessable();
        $asistencia->forceFill(['estado' => 'presente'])->save();
        $this->post($emision)->assertRedirect()->assertSessionHasNoErrors();
        $this->post($emision)->assertRedirect()->assertSessionHasNoErrors();
        $constancia = Constancia::sole();
        self::assertSame('100.00', $constancia->calificacion_final);
        self::assertSame('100.00', $constancia->porcentaje_asistencia);
        self::assertStringStartsWith('%PDF-1.4', Storage::disk('local')->get($constancia->ruta_pdf));
        $descarga = route('aula.constancia', $inscripcion->id);
        $this->actingAs($this->participant()->usuario)->get($descarga)->assertNotFound();
        $this->actingAs($this->participante->usuario)->get($descarga)->assertOk()->assertDownload($constancia->folio.'.pdf');
    }

    public function test_caducidad_y_reforzamiento_conservan_los_intentos(): void
    {
        $this->grupo->edicion->forceFill(['calificacion_minima' => 70])->save();
        $this->grant($this->admin, 'cursos.gestionar');
        $inscripcion = $this->enrollment(['acceso_inicia_at' => now()->subHour(), 'acceso_vence_at' => now()->addDay()]);
        $final = $this->publicarFinal('Evaluación', 1, 1);
        $practica = $this->activity(['modulo_id' => $final->modulo_id, 'tipo' => 'practica', 'titulo' => 'Refuerzo',
            'configuracion_json' => ['instrucciones' => 'Practica', 'formato' => 'cuestionario', 'obligatoria' => true,
                'preguntas' => [['enunciado' => 'Pregunta', 'a' => 'Uno', 'b' => 'Dos', 'c' => 'Tres', 'correcta' => 1]]]]);
        $this->actingAs($this->participante->usuario);
        $inicio = route('aula.actividades.iniciar', [$inscripcion->id, $final->id]);
        $entrega = route('aula.actividades.entregar', [$inscripcion->id, $final->id]);
        $this->post($inicio)->assertRedirect();
        $this->post($inicio)->assertRedirect();
        $this->assertDatabaseCount('entregas', 1);
        $this->travel(2)->minutes();
        $this->postJson($entrega, $this->respuesta($final, $inscripcion->id, 2))->assertUnprocessable()->assertJsonValidationErrors('actividad');
        $this->postJson($inicio)->assertUnprocessable();
        $this->post(route('aula.actividades.iniciar', [$inscripcion->id, $practica->id]))->assertRedirect()->assertSessionHasNoErrors();
        $this->post(route('aula.actividades.entregar', [$inscripcion->id, $practica->id]), $this->respuesta($practica, $inscripcion->id, 1))
            ->assertRedirect()->assertSessionHasNoErrors();
        $this->post($inicio)->assertRedirect()->assertSessionHasNoErrors();
        $intentos = Entrega::query()->where('actividad_id', $final->id)->orderBy('numero_intento')->get();
        self::assertSame(['vencida', 'en_curso'], $intentos->pluck('estado')->all());
        self::assertSame([1, 2], $intentos->pluck('respuestas_json.ciclo')->all());
        $this->post($entrega, $this->respuesta($final, $inscripcion->id, 2))->assertRedirect()->assertSessionHasNoErrors();
        $this->travel(2)->days();
        $this->postJson($inicio)->assertUnprocessable();
        $this->get(route('aula.actividades', $inscripcion->id))->assertOk()->assertSee('100.00 de 100');
    }

    public function test_el_intento_conserva_su_version_y_plazo_al_publicar_otra_revision(): void
    {
        Storage::fake('local');
        $this->grupo->edicion->forceFill(['calificacion_minima' => 70])->save();
        foreach (['cursos.gestionar', 'evaluaciones.calificar', 'constancias.emitir'] as $permiso) {
            $this->grant($this->admin, $permiso);
        }
        $acceso = ['acceso_inicia_at' => now()->subHour(), 'acceso_vence_at' => now()->addDay()];
        $inscripcion = $this->enrollment($acceso);
        $otra = $this->enrollment($acceso, $this->participant());
        $actividad = $this->publicarFinal('Versión A', 1);
        $versionA = $actividad->versionPublicada;
        $grupo = [$this->institucion->id, $this->grupo->id];
        $aula = route('aula.actividades', $inscripcion->id);
        $inicio = route('aula.actividades.iniciar', [$inscripcion->id, $actividad->id]);
        $enviar = route('aula.actividades.entregar', [$inscripcion->id, $actividad->id]);
        $editar = route('academico.actividades.editar', [...$grupo, $actividad->id]);
        $datosB = [
            'version_base' => $versionA->id, 'modulo_id' => $actividad->modulo_id, 'tipo' => 'final',
            'titulo' => 'Versión B', 'formato' => 'cuestionario', 'instrucciones' => 'Instrucciones B',
            'criterios' => 'Criterios B', 'intentos' => 1, 'minutos' => 60,
            'preguntas' => [['enunciado' => 'Pregunta B', 'a' => 'Azul', 'b' => 'Verde', 'c' => 'Naranja', 'correcta' => 3]],
        ];

        $this->actingAs($inscripcion->participante->usuario)->post($inicio)->assertRedirect()->assertSessionHasNoErrors();
        $intento = Entrega::sole();
        self::assertSame($versionA->id, $intento->actividad_version_id);
        self::assertTrue($intento->limiteIntento()->eq(now()->addMinute()));
        $this->postJson(route('inscripciones.cancelar.store', $inscripcion->id), ['confirmacion' => '1', 'motivo' => 'Cambio de horario'])
            ->assertUnprocessable()->assertJsonValidationErrors('inscripcion');
        self::assertSame('confirmada', $inscripcion->fresh()->estado);
        $this->putJson($editar, $datosB)->assertForbidden();
        $ajeno = $this->userWithRole('administrador', $this->otraInstitucion);
        $this->actingAs($ajeno)->putJson($editar, $datosB)->assertForbidden();
        $this->actingAs($this->admin)->putJson($editar, array_replace($datosB, ['obligatoria' => 1]))
            ->assertUnprocessable()->assertJsonValidationErrors('actividad');
        $this->get(route('academico.actividades', [...$grupo, 'editar' => $actividad->id]))
            ->assertOk()->assertSee('Publicar nueva versión');
        $this->put($editar, $datosB)->assertRedirect()->assertSessionHasNoErrors();
        $this->putJson($editar, $datosB)->assertUnprocessable()->assertJsonValidationErrors('actividad');

        $versionB = $actividad->fresh()->versionPublicada;
        self::assertNotSame($versionA->id, $versionB->id);
        $auditoria = DB::table('bitacora')->where('accion', 'actividades.publicar')->latest('id')->first();
        self::assertSame($versionB->id, json_decode($auditoria->detalles_json, true)['version_id']);
        $preguntaB = array_key_first($versionB->preguntas());
        $this->comprobarRechazoSql(fn () => DB::table('actividad_versiones')->where('id', $versionA->id)->update(['criterios' => 'alterados']));
        $this->comprobarRechazoSql(fn () => DB::table('actividad_opciones')->where('pregunta_id', array_key_first($versionA->preguntas()))
            ->update(['correcta' => false]));
        $this->comprobarRechazoSql(fn () => DB::table('entrega_respuestas')->insert([
            'entrega_id' => $intento->id, 'pregunta_id' => $preguntaB, 'opcion' => 1,
        ]));

        $this->actingAs($otra->participante->usuario)->postJson($enviar, ['intento_id' => $intento->id])->assertNotFound();
        $this->post(route('aula.actividades.iniciar', [$otra->id, $actividad->id]))->assertRedirect()->assertSessionHasNoErrors();
        $nuevo = Entrega::where('inscripcion_id', $otra->id)->sole();
        self::assertSame($versionB->id, $nuevo->actividad_version_id);
        self::assertTrue($nuevo->limiteIntento()->eq(now()->addHour()));
        $this->get(route('aula.actividades', $otra->id))->assertOk()->assertSee('Pregunta B')->assertSee('Criterios B')->assertDontSee('Pregunta reservada');

        $this->actingAs($inscripcion->participante->usuario);
        $this->get($aula)->assertOk()->assertSee('Pregunta reservada')->assertSee('Criterios originales')->assertDontSee('Pregunta B')->assertDontSee('Criterios B');
        $this->travel(30)->seconds();
        $this->postJson($enviar, ['intento_id' => $intento->id, 'opciones' => [$preguntaB => 3]])
            ->assertUnprocessable()->assertJsonValidationErrors('opciones');
        $intento->refresh();
        self::assertSame('en_curso', $intento->estado);
        self::assertTrue($intento->limiteIntento()->eq(now()->addSeconds(30)));
        $this->post($enviar, $this->respuesta($actividad, $inscripcion->id, 2))->assertRedirect()->assertSessionHasNoErrors();
        $intento->refresh();
        self::assertSame('100.00', $intento->evaluacion->calificacion);
        self::assertArrayNotHasKey('opciones', $intento->respuestas_json);
        $this->assertDatabaseHas('entrega_respuestas', [
            'entrega_id' => $intento->id, 'pregunta_id' => array_key_first($versionA->preguntas()), 'opcion' => 2,
        ]);
        $this->get($aula)->assertOk()->assertSee('Acreditado');
        $this->postJson($enviar, ['intento_id' => $intento->id])->assertUnprocessable()->assertJsonValidationErrors('actividad');
        $this->actingAs($this->admin)->get(route('academico.entregas', [...$grupo, $actividad->id]))
            ->assertOk()->assertSee('Criterios originales');
        $this->post(route('gestion.inscripciones.constancia', [...$grupo, $inscripcion->id]))->assertRedirect()->assertSessionHasNoErrors();
        self::assertSame('100.00', Constancia::sole()->calificacion_final);
        $migracion = require database_path('migrations/2026_12_24_000001_versionar_actividades_academicas.php');
        $this->expectExceptionMessage('La reversión perdería revisiones académicas');
        $migracion->down();
    }

    public function test_publicar_una_obligatoria_no_retira_acreditaciones_del_modulo_en_su_grupo(): void
    {
        $this->grant($this->admin, 'cursos.gestionar');
        $this->grupo->edicion->forceFill(['modalidad' => 'autogestionado', 'calificacion_minima' => 70])->save();
        $acceso = ['acceso_inicia_at' => now()->subHour(), 'acceso_vence_at' => now()->addDay()];
        $inscripcion = $this->enrollment($acceso);
        $this->enrollment($acceso, $this->participant());
        $final = $this->publicarFinal('Módulo acreditado', 1);
        $ruta = [$inscripcion->id, $final->id];
        $this->actingAs($inscripcion->participante->usuario)->post(route('aula.actividades.iniciar', $ruta))->assertRedirect();
        $this->post(route('aula.actividades.entregar', $ruta), $this->respuesta($final, $inscripcion->id, 2))
            ->assertRedirect()->assertSessionHasNoErrors();
        $constancias = $this->app->make(ConstanciaService::class);
        $antes = $constancias->avance($inscripcion);
        self::assertTrue($antes['modulos'][0]['acreditado']);
        self::assertTrue($antes['elegible']);

        $otroGrupo = $this->record(Grupo::class, ['edicion_id' => $this->grupo->edicion_id, 'codigo' => 'otro-grupo', 'estado' => 'abierto']);
        $datos = [
            'modulo_id' => $final->modulo_id, 'titulo' => 'Actividad nueva', 'tipo' => 'evaluable',
            'formato' => 'texto', 'instrucciones' => 'Describe lo que aprendiste.', 'obligatoria' => 1,
        ];
        foreach ([$this->grupo, $otroGrupo] as $grupo) {
            $ambito = [$this->institucion->id, $grupo->id];
            $this->actingAs($this->admin)->post(route('academico.actividades.crear', $ambito), $datos)->assertRedirect()->assertSessionHasNoErrors();
            $nueva = Actividad::where('grupo_id', $grupo->id)->where('titulo', $datos['titulo'])->sole();
            $publicacion = route('academico.actividades.estado', [...$ambito, $nueva->id, 'publicar']);
            if ($grupo->is($this->grupo)) {
                $this->postJson($publicacion)->assertUnprocessable()->assertJsonValidationErrors('actividad');
                self::assertSame('borrador_academico', $nueva->fresh()->estado);
                self::assertNull($nueva->versionPublicada);
            } else {
                $this->post($publicacion)->assertRedirect()->assertSessionHasNoErrors();
                self::assertSame('publicada', $nueva->fresh()->estado);
            }
        }
        self::assertSame($antes, $constancias->avance($inscripcion));
    }

    public function test_migracion_y_reversion_conservan_el_historial_sin_atribuirle_una_version(): void
    {
        $migracion = require database_path('migrations/2026_12_24_000001_versionar_actividades_academicas.php');
        // SQLite altera entregas recreando la tabla. Se usa una conexión sin la transacción de RefreshDatabase.
        config(['database.connections.reversion' => config('database.connections.sqlite')]);
        DB::setDefaultConnection('reversion');
        try {
            $this->artisan('migrate', ['--database' => 'reversion'])->assertExitCode(0);
            $migracion->down();
            self::assertFalse(Schema::hasColumn('entregas', 'actividad_version_id'));
            $institucion = $this->institution();
            $grupo = $this->group($institucion);
            $inscripcion = $this->enrollment([], $this->participant($institucion), $grupo);
            $actividad = $this->activity([], $grupo);
            $entrega = $this->record(Entrega::class, [
                'actividad_id' => $actividad->id, 'inscripcion_id' => $inscripcion->id,
                'fecha_entrega' => now(), 'respuestas_json' => ['opciones' => [2]],
            ]);
            $evaluacion = $entrega->evaluacion()->forceCreate([
                'calificacion' => 90, 'tipo_calificacion' => 'automatica', 'fecha_evaluacion' => now(),
            ]);
            $antes = (array) DB::table('entregas')->find($entrega->id);
            $migracion->up();
            self::assertNull($entrega->fresh()->actividad_version_id);
            self::assertSame(['opciones' => [2]], $entrega->fresh()->respuestas_json);
            $migracion->down();
            self::assertSame($antes, (array) DB::table('entregas')->find($entrega->id));
            self::assertSame('90.00', $evaluacion->fresh()->calificacion);
            self::assertEmpty(DB::select('PRAGMA foreign_key_check'));
        } finally {
            DB::setDefaultConnection('sqlite');
            DB::purge('reversion');
        }
    }

    private function comprobarRechazoSql(callable $operacion): void
    {
        try {
            $operacion();
            self::fail('La base aceptó una modificación académica inválida.');
        } catch (QueryException $error) {
            self::assertStringContainsString('La version academica', $error->getMessage());
        }
    }

    private function respuesta(Actividad $actividad, int $inscripcionId, int $opcion): array
    {
        $intento = $actividad->entregas()->where('inscripcion_id', $inscripcionId)->latest('numero_intento')->firstOrFail();

        return ['intento_id' => $intento->id, 'opciones' => [array_key_first($intento->versionActividad->preguntas()) => $opcion]];
    }

    private function publicarFinal(string $titulo, int $orden, int $intentos = 3): Actividad
    {
        $modulo = $this->record(ModuloCurso::class, ['curso_id' => $this->grupo->edicion->curso_id, 'titulo' => $titulo, 'orden' => $orden, 'obligatorio' => true]);
        $grupo = [$this->institucion->id, $this->grupo->id];
        $this->actingAs($this->admin)->post(route('academico.actividades.crear', $grupo), [
            'modulo_id' => $modulo->id, 'titulo' => 'Final '.$titulo, 'tipo' => 'final', 'formato' => 'cuestionario',
            'instrucciones' => 'Elige una respuesta.', 'criterios' => 'Criterios originales', 'minutos' => 1, 'intentos' => $intentos,
            'preguntas' => [['enunciado' => 'Pregunta reservada', 'a' => 'Uno', 'b' => 'Dos', 'c' => 'Tres', 'correcta' => 2]],
        ])->assertRedirect()->assertSessionHasNoErrors();
        $final = Actividad::where('modulo_id', $modulo->id)->sole();
        $this->post(route('academico.actividades.estado', [...$grupo, $final->id, 'publicar']))->assertRedirect()->assertSessionHasNoErrors();

        return $final->fresh();
    }
}
