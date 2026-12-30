<?php

namespace Tests\Feature;

use App\Models\Actividad;
use App\Models\Asistencia;
use App\Models\Bitacora;
use App\Models\Constancia;
use App\Models\Inscripcion;
use App\Models\Instructor;
use App\Models\ModuloCurso;
use App\Models\Sesion;
use App\Notifications\AvisoAcademico;
use App\Services\ConstanciaService;
use App\Services\Soporte\ReglasOperacion;
use Illuminate\Support\Facades\Storage;
use Tests\Support\ServiceTestCase;

final class IntegracionAcademicaTest extends ServiceTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        // Usar la apertura del catálogo real en lugar de la convención de ServiceTestCase.
        $this->app->forgetInstance(ReglasOperacion::class);
        $this->grupo->forceFill(['estado' => 'abierta'])->save();
        $this->grupo->edicion->forceFill([
            'modalidad' => 'acompanada', 'tipo_vigencia' => 'con_vencimiento',
            'duracion_acceso_dias' => 30, 'prorroga_gratuita_dias' => 14,
            'calificacion_minima' => 70, 'asistencia_minima' => 50, 'fecha_fin' => today()->addDays(50),
        ])->save();
    }

    public function test_mis_cursos_muestra_historial_y_prorroga_segun_acceso_y_titularidad(): void
    {
        $i = $this->enrollment();
        $titular = $this->participante->usuario;
        $panel = route('mis-cursos');
        $historial = route('aula.actividades', $i->id);
        $prorroga = route('aula.prorrogar', $i->id);
        $aula = route('aula.show', $i->id);
        $this->actingAs($titular)->get($panel)->assertOk()->assertDontSee($historial)->assertDontSee($prorroga)
            ->assertDontSee('href="'.$aula.'"', false);
        $this->grant($this->admin, 'inscripciones.gestionar');
        $this->actingAs($this->admin)->post(route('gestion.inscripciones.activar-acceso',
            [$this->institucion->id, $this->grupo->id, $i->id]))->assertSessionHasNoErrors();
        $this->actingAs($titular)->get($panel)->assertOk()->assertSee($historial)->assertSee($prorroga)
            ->assertSee('href="'.$aula.'"', false);
        $this->travelTo($i->fresh()->acceso_vence_at);
        $this->get($panel)->assertOk()->assertSee($historial)->assertSee($prorroga)->assertDontSee('href="'.$aula.'"', false);
        $this->get($aula)->assertForbidden();
        $this->get($historial)->assertOk();
        $this->actingAs($this->participant()->usuario)->get($panel)->assertDontSee($historial)->assertDontSee($prorroga);
        $this->postJson($prorroga)->assertNotFound();
        $this->actingAs($titular)->post($prorroga)->assertRedirect($aula)->assertSessionHasNoErrors();
        $this->get($panel)->assertOk()->assertSee($historial)->assertDontSee($prorroga)->assertSee('href="'.$aula.'"', false);
        $this->postJson($prorroga)->assertUnprocessable();
        self::assertTrue($i->fresh()->acceso_vence_at->eq(now()->addDays(14)));
        self::assertSame(1, Bitacora::where('accion', 'vigencia.prorroga_gratuita')->count());
        $this->assertDatabaseCount('pagos', 0);
    }

    public function test_activacion_respeta_permisos_del_grupo_y_redirige_a_un_destino_accesible(): void
    {
        $i = $this->enrollment();
        $ambito = [$this->institucion->id, $this->grupo->id];
        $grupo = route('gestion.grupos.show', $ambito);
        $activar = route('gestion.inscripciones.activar-acceso', [...$ambito, $i->id]);
        $soloCursos = $this->userWithRole('coordinador');
        $this->grant($soloCursos, 'cursos.gestionar', role: 'coordinador');
        $this->actingAs($soloCursos)->get($grupo)->assertOk()->assertDontSee($activar);
        $this->post($activar)->assertForbidden();
        self::assertNull($i->fresh()->acceso_inicia_at);
        $this->grant($this->admin, 'inscripciones.gestionar');
        $this->actingAs($this->admin)->get($grupo)->assertForbidden();
        $this->post($activar)->assertRedirect(route('cuenta'))->assertSessionHasNoErrors();
        $this->get(route('cuenta'))->assertOk()->assertSee('Acceso académico activado.')->assertDontSee($activar);
        $this->get($grupo)->assertForbidden();
        $inicio = $i->fresh()->acceso_inicia_at;
        self::assertNotNull($inicio);
        $this->travel(1)->hours();
        $this->grant($this->admin, 'cursos.gestionar');
        $this->post($activar)->assertRedirect($grupo)->assertSessionHasNoErrors();
        $this->get($grupo)->assertOk()->assertDontSee($activar);
        self::assertTrue($i->fresh()->acceso_inicia_at->eq($inicio));
        self::assertSame(1, Bitacora::where('accion', 'vigencia.activar')->count());
    }

    private function publicar(int $modulo, string $tipo): Actividad
    {
        $ambito = [$this->institucion->id, $this->grupo->id];
        $datos = [
            'titulo' => 'Actividad '.$tipo, 'modulo_id' => $modulo, 'tipo' => $tipo,
            'formato' => $tipo === 'final' ? 'cuestionario' : 'texto', 'obligatoria' => 1,
            'instrucciones' => 'Responde la actividad.', 'intentos' => 3, 'minutos' => 30,
        ];
        if ($tipo === 'final') {
            $datos['preguntas'] = [['enunciado' => 'Dos más dos', 'a' => 'Tres', 'b' => 'Cuatro', 'c' => 'Cinco', 'correcta' => 2]];
        }
        $this->post(route('academico.actividades.crear', $ambito), $datos)->assertRedirect()->assertSessionHasNoErrors();
        $actividad = Actividad::where('modulo_id', $modulo)->where('tipo', $tipo)->sole();
        $this->post(route('academico.actividades.estado', [...$ambito, $actividad->id, 'publicar']))
            ->assertRedirect()->assertSessionHasNoErrors();
        self::assertSame(100, (int) $actividad->fresh()->versionPublicada->puntaje_maximo);

        return $actividad;
    }

    private function presentar(Inscripcion $i, Actividad $actividad, int|string $respuesta): int
    {
        $ruta = [$i->id, $actividad->id];
        $this->actingAs($this->participante->usuario)->post(route('aula.actividades.iniciar', $ruta))
            ->assertRedirect()->assertSessionHasNoErrors();
        $intento = $i->entregas()->where('actividad_id', $actividad->id)->where('estado', 'en_curso')->sole();
        $datos = is_int($respuesta)
            ? ['opciones' => [array_key_first($intento->versionActividad->preguntas()) => $respuesta]]
            : ['respuesta' => $respuesta];
        $this->post(route('aula.actividades.entregar', $ruta), ['intento_id' => $intento->id] + $datos)
            ->assertRedirect()->assertSessionHasNoErrors();
        self::assertSame('enviada', $intento->fresh()->estado);

        return $intento->id;
    }

    public function test_emisor_limitado_recibe_confirmacion_y_constancia_unica_en_autogestionado(): void
    {
        Storage::fake('local');
        $edicion = $this->grupo->edicion;
        $edicion->forceFill(['modalidad' => 'autogestionado', 'asistencia_minima' => 0])->save();
        $modulo = $this->record(ModuloCurso::class, [
            'curso_id' => $edicion->curso_id, 'titulo' => 'Unidad inicial', 'orden' => 1, 'obligatorio' => true,
        ]);
        foreach (['cursos.gestionar', 'inscripciones.gestionar', 'actividades.gestionar'] as $permiso) {
            $this->grant($this->admin, $permiso);
        }
        $emisor = $this->userWithRole('coordinador');
        $this->grant($emisor, 'constancias.emitir', role: 'coordinador');
        $titular = $this->participante->usuario;
        $ambito = [$this->institucion->id, $this->grupo->id];
        $this->actingAs($titular)->post(route('inscripciones.gratuitas.store', [$edicion->curso_id, $this->grupo->id]),
            ['confirmacion' => '1'])->assertRedirect(route('mis-cursos'))->assertSessionHasNoErrors();
        $i = Inscripcion::sole();
        $ruta = [...$ambito, $i->id];
        $this->actingAs($this->admin)->post(route('gestion.inscripciones.activar-acceso', $ruta))
            ->assertRedirect(route('gestion.grupos.show', $ambito))->assertSessionHasNoErrors();
        $final = $this->publicar($modulo->id, 'final');
        $this->presentar($i, $final, 2);
        $this->assertDatabaseCount('asistencias', 0);
        self::assertNull($this->app->make(ConstanciaService::class)->avance($i)['porcentaje_asistencia']);

        $emitir = route('gestion.inscripciones.constancia', $ruta);
        $grupo = route('gestion.grupos.show', $ambito);
        $this->actingAs($this->admin)->post($emitir)->assertForbidden();
        $this->assertDatabaseCount('constancias', 0);
        $this->actingAs($emisor)->get($grupo)->assertForbidden();
        for ($n = 0; $n < 2; $n++) {
            $this->post($emitir)->assertRedirect(route('cuenta'))->assertSessionHasNoErrors();
            $this->get(route('cuenta'))->assertOk()->assertSee('Constancia interna emitida.');
        }
        $this->get($grupo)->assertForbidden();
        $pdf = Constancia::sole();
        self::assertSame($i->id, $pdf->inscripcion_id);
        self::assertSame($emisor->id, Bitacora::where('accion', 'constancias.emitir')->sole()->usuario_id);
        $descarga = route('aula.constancia', $i->id);
        $this->actingAs($this->participant()->usuario)->get($descarga)->assertNotFound();
        $this->actingAs($titular)->get($descarga)->assertOk()->assertDownload($pdf->folio.'.pdf');
    }

    public function test_recorrido_integral_de_inscripcion_gratuita_a_descarga_de_constancia(): void
    {
        Storage::fake('local');
        // Datos iniciales: oferta, módulo, personal habilitado y cuentas de contraste.
        $curso = $this->grupo->edicion->curso_id;
        $modulo = $this->record(ModuloCurso::class, [
            'curso_id' => $curso, 'titulo' => 'Unidad inicial', 'orden' => 1, 'obligatorio' => true,
        ]);
        foreach (['cursos.gestionar', 'inscripciones.gestionar', 'constancias.emitir'] as $permiso) {
            $this->grant($this->admin, $permiso);
        }
        $mentor = $this->userWithRole('instructor');
        foreach (['sesiones.gestionar', 'asistencias.registrar', 'actividades.gestionar', 'evaluaciones.calificar'] as $permiso) {
            $this->grant($mentor, $permiso, role: 'instructor');
        }
        $perfil = $this->record(Instructor::class, [
            'user_id' => $mentor->id, 'estado_validacion' => 'validado', 'especialidad' => 'Mentoría',
        ]);
        $titular = $this->participante->usuario;
        $tercero = $this->participant()->usuario;
        $externo = $this->userWithRole('administrador', $this->otraInstitucion);
        $ambito = [$this->institucion->id, $this->grupo->id];

        // A partir de aquí solo se cambia el reloj. Los registros se generan mediante la aplicación.
        $this->actingAs($titular)->post(route('inscripciones.gratuitas.store', [$curso, $this->grupo->id]),
            ['confirmacion' => '1'])->assertRedirect(route('mis-cursos'))->assertSessionHasNoErrors();
        $i = Inscripcion::sole();
        self::assertSame($this->participante->id, $i->participante_id);
        self::assertSame('confirmada', $i->estado);
        self::assertNull($i->acceso_inicia_at);
        $activar = route('gestion.inscripciones.activar-acceso', [...$ambito, $i->id]);
        $grupo = route('gestion.grupos.show', $ambito);
        $this->actingAs($this->admin)->get($grupo)->assertOk()->assertSee($activar);
        $this->post($activar)->assertRedirect($grupo)->assertSessionHasNoErrors();
        $i->refresh();
        self::assertTrue($i->acceso_vence_at->eq(now()->addDays(30)));
        $this->post(route('gestion.grupos.instructores.store', $ambito), ['instructor_id' => $perfil->id])
            ->assertRedirect()->assertSessionHasNoErrors();
        $this->assertDatabaseHas('grupo_instructor', ['grupo_id' => $i->grupo_id, 'instructor_id' => $perfil->id]);

        $this->actingAs($mentor)->post(route('sesiones.programar', $ambito), [
            'titulo' => 'Tutoría inicial', 'inicio_at' => '2026-10-29T09:00', 'fin_at' => '2026-10-29T10:00',
            'enlace_virtual' => 'https://example.org/tutoria',
        ])->assertRedirect()->assertSessionHasNoErrors();
        $sesion = Sesion::sole();
        self::assertSame($perfil->id, $sesion->instructor_id);
        $this->actingAs($titular)->get(route('aula.show', $i->id))->assertOk()->assertSee('Tutoría inicial');
        $this->travelTo($sesion->fin_at->addMinute());
        $this->actingAs($mentor)->post(route('sesiones.realizar', [...$ambito, $sesion->id]))
            ->assertRedirect()->assertSessionHasNoErrors();
        $this->post(route('sesiones.asistencia', [...$ambito, $sesion->id]), ['inscripcion_id' => $i->id, 'estado' => 'presente'])
            ->assertRedirect()->assertSessionHasNoErrors();
        self::assertSame($i->id, Asistencia::sole()->inscripcion_id);

        $practica = $this->publicar($modulo->id, 'practica');
        $final = $this->publicar($modulo->id, 'final');
        $inicio = route('aula.actividades.iniciar', [$i->id, $final->id]);
        $historial = route('aula.actividades', $i->id);
        $emitir = route('gestion.inscripciones.constancia', [...$ambito, $i->id]);
        $calificar = function (int $entrega) use ($ambito, $practica, $mentor, $titular, $historial): void {
            $this->actingAs($mentor)->post(route('academico.entregas.calificar', [...$ambito, $practica->id, $entrega]), [
                'calificacion' => '85', 'retroalimentacion' => 'Buen razonamiento',
            ])->assertRedirect()->assertSessionHasNoErrors();
            $this->actingAs($titular)->get($historial)->assertOk()->assertSee('Buen razonamiento');
        };
        $calificar($this->presentar($i, $practica, 'Primera reflexión'));
        for ($n = 0; $n < 3; $n++) {
            $this->presentar($i, $final, 1);
        }
        $this->postJson($inicio)->assertUnprocessable()->assertJsonValidationErrors('actividad');
        $this->actingAs($this->admin)->postJson($emitir)->assertUnprocessable();
        $this->assertDatabaseCount('constancias', 0);
        $this->travelTo($i->acceso_vence_at->addDay());
        $this->actingAs($titular)->get($historial)->assertOk()->assertSee('0.00 de 100');
        $this->postJson(route('aula.actividades.iniciar', [$i->id, $practica->id]))->assertUnprocessable();
        $this->post(route('aula.prorrogar', $i->id))->assertRedirect(route('aula.show', $i->id))->assertSessionHasNoErrors();
        self::assertTrue($i->refresh()->acceso_vence_at->eq(now()->addDays(14)));
        $this->postJson($inicio)->assertUnprocessable();
        $refuerzo = $this->presentar($i, $practica, 'Reflexión posterior al cierre');
        $this->postJson($inicio)->assertUnprocessable();
        $calificar($refuerzo);
        $this->presentar($i, $final, 2);
        $finales = $i->entregas()->where('actividad_id', $final->id)->with('evaluacion')->orderBy('numero_intento')->get();
        self::assertSame([1, 2, 3, 4], $finales->pluck('numero_intento')->all());
        self::assertSame([1, 1, 1, 2], $finales->pluck('respuestas_json.ciclo')->all());
        self::assertSame(['0.00', '0.00', '0.00', '100.00'], $finales->pluck('evaluacion.calificacion')->all());
        self::assertSame(4, $finales->where('evaluacion.tipo_calificacion', 'automatica')->count());
        $this->assertDatabaseCount('pagos', 0);
        $avance = $this->app->make(ConstanciaService::class)->avance($i);
        self::assertTrue($avance['modulos'][0]['acreditado']);
        self::assertTrue($avance['elegible']);

        $this->actingAs($externo)->post($emitir)->assertForbidden();
        $this->get(route('academico.entregas', [$this->otraInstitucion->id, $i->grupo_id, $practica->id]))->assertNotFound();
        $this->actingAs($this->admin)->post($emitir)->assertRedirect($grupo)->assertSessionHasNoErrors();
        $pdf = Constancia::sole();
        self::assertSame($i->id, $pdf->inscripcion_id);
        self::assertSame('100.00', $pdf->porcentaje_asistencia);
        $descarga = route('aula.constancia', $i->id);
        $this->actingAs($tercero)->get($descarga)->assertNotFound();
        $this->get($historial)->assertNotFound();
        $respuesta = $this->actingAs($titular)->get($descarga)->assertOk()->assertDownload($pdf->folio.'.pdf');
        $contenido = $respuesta->streamedContent();
        self::assertStringStartsWith('%PDF-', $contenido);
        self::assertSame(Storage::disk('local')->get($pdf->ruta_pdf), $contenido);

        $avisos = $titular->notifications()->where('type', AvisoAcademico::class)->get();
        self::assertSame([$i->id], $avisos->pluck('data.inscripcion')->unique()->values()->all());
        self::assertSame(0, $tercero->notifications()->count());
        self::assertEquals([
            'Se programó una sesión virtual para tu grupo.' => 1,
            'Se publicó una actividad de tu grupo.' => 2,
            'Se publicó una calificación y puedes consultar el resultado de tu entrega.' => 2,
            'Ya está disponible el resultado de tu cuestionario.' => 4,
            'Tu constancia interna está disponible para descargar.' => 1,
        ], $avisos->countBy('data.mensaje')->all());
        $leer = route('avisos.leer', $avisos->first()->id);
        $this->actingAs($tercero)->post($leer)->assertNotFound();
        $this->actingAs($titular)->get(route('avisos.index'))->assertOk()->assertSee($leer);
        $this->post($leer)->assertRedirect(route('avisos.index'));
        self::assertNotNull($avisos->first()->fresh()->read_at);

        $eventos = Bitacora::where('institucion_id', $this->institucion->id)->get();
        foreach ([
            'inscripciones.crear' => [$titular, 1], 'vigencia.activar' => [$this->admin, 1],
            'instructores.asignar' => [$this->admin, 1], 'sesiones.programar' => [$mentor, 1],
            'sesiones.realizar' => [$mentor, 1], 'asistencias.registrar' => [$mentor, 1],
            'actividades.publicar' => [$mentor, 2], 'evaluaciones.iniciar' => [$titular, 6],
            'entregas.enviar' => [$titular, 6], 'evaluaciones.registrar' => [$mentor, 2],
            'evaluaciones.calificar_automatico' => [$titular, 4], 'vigencia.prorroga_gratuita' => [$titular, 1],
            'constancias.emitir' => [$this->admin, 1],
        ] as $accion => [$actor, $cantidad]) {
            $filas = $eventos->where('accion', $accion);
            self::assertCount($cantidad, $filas, $accion);
            self::assertTrue($filas->every('usuario_id', $actor->id), $accion);
        }
        $this->assertDatabaseCount('inscripciones', 1);
    }
}
