<?php

namespace Tests\Feature;

use App\Models\Actividad;
use App\Models\Entrega;
use App\Models\ModuloCurso;
use App\Services\ConstanciaService;
use Tests\Support\ServiceTestCase;

final class IntentosReforzamientoVigenciaTest extends ServiceTestCase
{
    public function test_practica_formativa_conserva_limite_tecnico(): void
    {
        $actividad = $this->publicarActividad('Practica formativa', 1, 'practica');

        self::assertSame(65535, (int) $actividad->versionPublicada->intentos_maximos);
    }

    public function test_practica_formativa_permite_mas_de_tres_intentos(): void
    {
        $actividad = $this->publicarActividad('Practica repetible', 1, 'practica');
        $inscripcion = $this->inscripcionVigente();

        $this->actingAs($this->participante->usuario);

        for ($numero = 1; $numero <= 4; $numero++) {
            $this->presentar($actividad, $inscripcion->id, 1);
        }

        $intentos = Entrega::where('actividad_id', $actividad->id)
            ->where('inscripcion_id', $inscripcion->id)
            ->orderBy('numero_intento')->get();

        self::assertSame([1, 2, 3, 4], $intentos->pluck('numero_intento')->all());
        self::assertSame(['enviada', 'enviada', 'enviada', 'enviada'], $intentos->pluck('estado')->all());
    }

    public function test_final_bloquea_cuarto_intento_sin_reforzamiento(): void
    {
        $actividad = $this->publicarActividad('Evaluacion final', 1);
        $inscripcion = $this->inscripcionVigente();

        $this->actingAs($this->participante->usuario);

        for ($numero = 1; $numero <= 3; $numero++) {
            $this->presentar($actividad, $inscripcion->id, 1);
        }

        $this->postJson(route('aula.actividades.iniciar', [
            $inscripcion->id, $actividad->id,
        ]))->assertUnprocessable();

        $intentos = Entrega::where('actividad_id', $actividad->id)
            ->where('inscripcion_id', $inscripcion->id)
            ->orderBy('numero_intento')->get();

        self::assertSame([1, 2, 3], $intentos->pluck('numero_intento')->all());
        self::assertSame([1, 1, 1], $intentos->pluck('respuestas_json.ciclo')->all());

        foreach ($intentos as $intento) {
            self::assertSame('0.00', $intento->evaluacion->calificacion);
        }
    }

    public function test_modulo_aprobado_se_conserva_al_agotar_otro_modulo(): void
    {
        $aprobado = $this->publicarActividad('Primer modulo', 1);
        $pendiente = $this->publicarActividad('Segundo modulo', 2);
        $inscripcion = $this->inscripcionVigente();

        $this->actingAs($this->participante->usuario);

        $this->presentar($aprobado, $inscripcion->id, 2);

        $constancias = $this->app->make(ConstanciaService::class);
        $antes = $constancias->avance($inscripcion);

        self::assertTrue($antes['modulos'][0]['acreditado']);

        for ($numero = 1; $numero <= 3; $numero++) {
            $this->presentar($pendiente, $inscripcion->id, 1);
        }

        $despues = $constancias->avance($inscripcion);

        self::assertSame($antes['modulos'][0], $despues['modulos'][0]);
        self::assertTrue($despues['modulos'][0]['acreditado']);
        self::assertFalse($despues['modulos'][1]['acreditado']);
        self::assertFalse($despues['elegible']);

        $this->postJson(route('aula.actividades.iniciar', [
            $inscripcion->id, $aprobado->id,
        ]))->assertUnprocessable();

        self::assertSame(1, Entrega::where('actividad_id', $aprobado->id)
            ->where('inscripcion_id', $inscripcion->id)->count());
    }

    public function test_reforzamiento_exige_todas_las_practicas_posteriores_al_cierre(): void
    {
        $final = $this->publicarActividad('Evaluacion con refuerzo', 1);

        $datos = [
            'modulo_id' => $final->modulo_id,
            'tipo' => 'practica',
            'intentos_maximos' => 65535,
            'configuracion_json' => [
                'instrucciones' => 'Completa el reforzamiento.',
                'formato' => 'cuestionario',
                'obligatoria' => true,
                'preguntas' => [[
                    'enunciado' => 'Pregunta de reforzamiento',
                    'a' => 'Incorrecta',
                    'b' => 'Correcta',
                    'c' => 'Incorrecta alternativa',
                    'correcta' => 2,
                ]],
            ],
        ];

        $primera = $this->activity(['titulo' => 'Primer refuerzo'] + $datos);
        $segunda = $this->activity(['titulo' => 'Segundo refuerzo'] + $datos);

        $inscripcion = $this->inscripcionVigente();

        $this->actingAs($this->participante->usuario);

        $this->presentar($primera, $inscripcion->id, 2);
        $this->presentar($segunda, $inscripcion->id, 2);

        $this->travel(1)->minutes();

        for ($numero = 1; $numero <= 3; $numero++) {
            $this->presentar($final, $inscripcion->id, 1);
        }

        $inicio = route('aula.actividades.iniciar', [
            $inscripcion->id, $final->id,
        ]);

        $historial = $final->entregas()
            ->where('inscripcion_id', $inscripcion->id)
            ->orderBy('numero_intento')
            ->with('evaluacion')->get()->toArray();

        $this->postJson($inicio)->assertUnprocessable();

        $this->travel(1)->minutes();

        $this->presentar($primera, $inscripcion->id, 1);

        $this->postJson($inicio)->assertUnprocessable();

        $this->presentar($primera, $inscripcion->id, 2);

        $this->postJson($inicio)->assertUnprocessable();

        $this->presentar($segunda, $inscripcion->id, 2);

        $this->post($inicio)->assertRedirect()->assertSessionHasNoErrors();

        $intentos = $final->entregas()
            ->where('inscripcion_id', $inscripcion->id)
            ->orderBy('numero_intento')
            ->with('evaluacion')->get();

        self::assertCount(4, $intentos);
        self::assertSame([1, 2, 3, 4], $intentos->pluck('numero_intento')->all());
        self::assertSame([1, 1, 1, 2], $intentos->pluck('respuestas_json.ciclo')->all());
        self::assertSame('en_curso', $intentos->last()->estado);
        self::assertSame($historial, $intentos->take(3)->toArray());
    }

    public function test_vencimiento_bloquea_intentos_y_conserva_historial(): void
    {
        $final = $this->publicarActividad('Evaluacion con vigencia', 1);
        $practica = $this->publicarActividad('Practica con vigencia', 2, 'practica');

        $inscripcion = $this->enrollment([
            'acceso_inicia_at' => now()->subHour(),
            'acceso_vence_at' => now()->addMinutes(5),
        ]);

        $this->actingAs($this->participante->usuario);

        $this->presentar($final, $inscripcion->id, 1);

        $ruta = [$inscripcion->id, $final->id];

        $this->post(route('aula.actividades.iniciar', $ruta))
            ->assertRedirect()->assertSessionHasNoErrors();

        $intento = $final->entregas()
            ->where('inscripcion_id', $inscripcion->id)
            ->latest('numero_intento')->firstOrFail();

        $historial = $inscripcion->entregas()
            ->orderBy('id')->with('evaluacion')->get()->toArray();

        $pagos = \Illuminate\Support\Facades\DB::table('pagos')->count();

        $this->travel(5)->minutes();

        self::assertTrue($intento->limiteIntento()->gt(now()));

        $this->postJson(route('aula.actividades.entregar', $ruta), [
            'intento_id' => $intento->id,
            'opciones' => [
                array_key_first($intento->versionActividad->preguntas()) => 2,
            ],
        ])->assertUnprocessable();

        $this->postJson(route('aula.actividades.iniciar', $ruta))
            ->assertUnprocessable();

        $this->postJson(route('aula.actividades.iniciar', [
            $inscripcion->id, $practica->id,
        ]))->assertUnprocessable();

        $this->get(route('aula.actividades', $inscripcion->id))
            ->assertOk()->assertSee('0.00 de 100');

        self::assertSame(
            $historial,
            $inscripcion->entregas()
                ->orderBy('id')->with('evaluacion')->get()->toArray()
        );

        self::assertSame(
            $pagos,
            \Illuminate\Support\Facades\DB::table('pagos')->count()
        );
    }

    public function test_prorroga_restablece_acceso_sin_reiniciar_intentos(): void
    {
        $final = $this->publicarActividad('Evaluacion con prorroga', 1);
        $conPlazo = $this->publicarActividad('Final con plazo propio', 2, plazo: 30);

        $this->grupo->edicion->forceFill([
            'tipo_vigencia' => 'con_vencimiento',
            'duracion_acceso_dias' => 30,
            'prorroga_gratuita_dias' => 14,
        ])->save();

        $this->grant($this->admin, 'inscripciones.gestionar');

        $inscripcion = $this->enrollment();

        $vigencia = $this->app->make(
            \App\Services\VigenciaAccesoService::class
        );

        $activa = $vigencia->activar(
            $this->admin,
            $this->institucion->id,
            $inscripcion->id
        );

        $this->actingAs($this->participante->usuario);

        $this->presentar($final, $inscripcion->id, 1);
        $this->presentar($final, $inscripcion->id, 1);

        $historial = $final->entregas()
            ->where('inscripcion_id', $inscripcion->id)
            ->orderBy('numero_intento')
            ->with('evaluacion')->get()->toArray();

        $inicio = route('aula.actividades.iniciar', [
            $inscripcion->id, $final->id,
        ]);

        $this->travelTo($activa->acceso_vence_at->addDay());

        $this->postJson($inicio)->assertUnprocessable();

        $extendida = $vigencia->aplicarProrrogaGratuita(
            $this->participante->usuario,
            $this->institucion->id,
            $inscripcion->id
        );

        self::assertTrue(
            $extendida->acceso_vence_at->eq(now()->addDays(14))
        );

        self::assertNotNull($extendida->prorroga_gratuita_aplicada_at);
        self::assertTrue($extendida->acceso_inicia_at->eq($activa->acceso_inicia_at));
        $this->postJson(route('aula.actividades.iniciar', [$inscripcion->id, $conPlazo->id]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['actividad' => 'El plazo de esta actividad terminó.']);
        self::assertSame(0, $conPlazo->entregas()->count());

        self::assertSame(
            $historial,
            $final->entregas()
                ->where('inscripcion_id', $inscripcion->id)
                ->orderBy('numero_intento')
                ->with('evaluacion')->get()->toArray()
        );

        $this->presentar($final, $inscripcion->id, 1);

        $this->postJson($inicio)->assertUnprocessable();

        $intentos = $final->entregas()
            ->where('inscripcion_id', $inscripcion->id)
            ->orderBy('numero_intento')
            ->with('evaluacion')->get();

        self::assertSame([1, 2, 3], $intentos->pluck('numero_intento')->all());
        self::assertSame([1, 1, 1], $intentos->pluck('respuestas_json.ciclo')->all());
        self::assertSame($historial, $intentos->take(2)->toArray());

        $this->assertDatabaseCount('pagos', 0);

        self::assertSame(
            1,
            \App\Models\Bitacora::where(
                'accion', 'vigencia.prorroga_gratuita'
            )->count()
        );
    }

    public function test_final_configurado_con_dos_intentos_exige_refuerzo_antes_del_tercero(): void
    {
        $final = $this->publicarActividad('Final de dos intentos', 1, intentos: 2);
        $inscripcion = $this->inscripcionVigente();
        $this->actingAs($this->participante->usuario);
        $this->presentar($final, $inscripcion->id, 1);
        $this->presentar($final, $inscripcion->id, 1);

        $this->postJson(route('aula.actividades.iniciar', [$inscripcion->id, $final->id]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['actividad' => 'Completa y acredita las actividades de reforzamiento']);
        self::assertSame(2, $final->entregas()->count());
    }

    public static function escalas(): array
    {
        return [
            '40 de 40' => [40, 2, 100, false, true],
            '100 de 200' => [200, 1, 50, true, false],
            '200 de 200' => [200, 2, 100, false, false],
        ];
    }

    // Caracterización de la discrepancia de #28. Revisar al aprobar una política de escala.
    #[\PHPUnit\Framework\Attributes\DataProvider('escalas')]
    public function test_discrepancia_entre_porcentaje_acreditacion_y_ciclo(
        int $maximo, int $segunda, int $porcentaje, bool $acreditado, bool $reintento
    ): void {
        $this->grupo->edicion->forceFill(['modalidad' => 'autogestionado', 'calificacion_minima' => 70])->save();
        $modulo = $this->record(ModuloCurso::class, [
            'curso_id' => $this->grupo->edicion->curso_id, 'titulo' => 'Escalas', 'orden' => 1, 'obligatorio' => true,
        ]);
        $pregunta = ['enunciado' => 'Pregunta', 'a' => 'Incorrecta', 'b' => 'Correcta', 'c' => 'Otra', 'correcta' => 2];
        $final = $this->activity([
            'modulo_id' => $modulo->id, 'tipo' => 'final', 'puntaje_maximo' => $maximo,
            'configuracion_json' => [
                'instrucciones' => 'Responde ambas preguntas.',
                'formato' => 'cuestionario', 'minutos' => 30, 'obligatoria' => true,
                'preguntas' => [$pregunta, ['enunciado' => 'Segunda'] + $pregunta],
            ],
        ]);
        $inscripcion = $this->inscripcionVigente();
        $this->actingAs($this->participante->usuario);
        $ruta = [$inscripcion->id, $final->id];
        $inicio = route('aula.actividades.iniciar', $ruta);
        $this->post($inicio)->assertRedirect()->assertSessionHasNoErrors();
        $intento = $final->entregas()->sole();
        $this->post(route('aula.actividades.entregar', $ruta), [
            'intento_id' => $intento->id,
            'opciones' => array_combine(array_keys($intento->versionActividad->preguntas()), [2, $segunda]),
        ])->assertRedirect()->assertSessionHasNoErrors();

        $detalle = $this->app->make(\App\Services\EvaluacionService::class)
            ->desglose($this->participante->usuario, $this->institucion->id, $inscripcion->id);
        $fraccion = $detalle['actividades'][0]['intentos'][0]['porcentaje_exacto'];
        self::assertSame($maximo * 100, $fraccion['denominador']);
        self::assertSame($porcentaje * $fraccion['denominador'], $fraccion['numerador']);
        $avance = $this->app->make(ConstanciaService::class)->avance($inscripcion);
        self::assertSame($acreditado, $avance['modulos'][0]['acreditado']);
        self::assertNotSame($porcentaje >= 70, $acreditado);
        if ($reintento) {
            $this->post($inicio)->assertRedirect()->assertSessionHasNoErrors();
        } else {
            $this->postJson($inicio)->assertUnprocessable()
                ->assertJsonValidationErrors(['actividad' => 'La evaluación no admite otro intento.']);
        }
        self::assertSame($reintento ? 2 : 1, $final->entregas()->count());
    }

    private function inscripcionVigente()
    {
        return $this->enrollment([
            'acceso_inicia_at' => now()->subHour(),
            'acceso_vence_at' => now()->addDay(),
        ]);
    }

    private function publicarActividad(
        string $titulo,
        int $orden,
        string $tipo = 'final',
        ?int $plazo = null,
        int $intentos = 3
    ): Actividad {
        $this->grant($this->admin, 'cursos.gestionar');

        $this->grupo->edicion->forceFill([
            'modalidad' => 'autogestionado',
            'calificacion_minima' => 70,
        ])->save();

        $modulo = $this->record(ModuloCurso::class, [
            'curso_id' => $this->grupo->edicion->curso_id,
            'titulo' => $titulo,
            'orden' => $orden,
            'obligatorio' => true,
        ]);

        $grupo = [$this->institucion->id, $this->grupo->id];

        $this->actingAs($this->admin)->post(
            route('academico.actividades.crear', $grupo),
            [
                'modulo_id' => $modulo->id,
                'titulo' => $titulo,
                'tipo' => $tipo,
                'formato' => 'cuestionario',
                'instrucciones' => 'Selecciona una respuesta.',
                'minutos' => 30,
                'intentos' => $intentos,
                'plazo_dias' => $plazo,
                'preguntas' => [[
                    'enunciado' => 'Pregunta de prueba',
                    'a' => 'Incorrecta',
                    'b' => 'Correcta',
                    'c' => 'Incorrecta alternativa',
                    'correcta' => 2,
                ]],
            ]
        )->assertRedirect()->assertSessionHasNoErrors();

        $actividad = Actividad::where('modulo_id', $modulo->id)->sole();

        $this->post(route('academico.actividades.estado', [
            ...$grupo, $actividad->id, 'publicar',
        ]))->assertRedirect()->assertSessionHasNoErrors();

        return $actividad->fresh();
    }

    private function presentar(
        Actividad $actividad,
        int $inscripcion,
        int $opcion
    ): void {
        $ruta = [$inscripcion, $actividad->id];

        $this->post(route('aula.actividades.iniciar', $ruta))
            ->assertRedirect()->assertSessionHasNoErrors();

        $intento = $actividad->entregas()
            ->where('inscripcion_id', $inscripcion)
            ->latest('numero_intento')->firstOrFail();

        $this->post(route('aula.actividades.entregar', $ruta), [
            'intento_id' => $intento->id,
            'opciones' => [
                array_key_first($intento->versionActividad->preguntas()) => $opcion,
            ],
        ])->assertRedirect()->assertSessionHasNoErrors();
    }
}
