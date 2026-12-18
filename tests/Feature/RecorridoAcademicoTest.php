<?php

namespace Tests\Feature;

use App\Models\Actividad;
use App\Models\Asistencia;
use App\Models\Constancia;
use App\Models\Entrega;
use App\Models\ModuloCurso;
use App\Models\Sesion;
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
        $this->post($ruta, ['opciones' => [1]])->assertRedirect()->assertSessionHasNoErrors();
        $this->post(route('aula.actividades.iniciar', [$inscripcion->id, $actividad->id]))->assertRedirect();
        $this->post($ruta, ['opciones' => [2]])->assertRedirect()->assertSessionHasNoErrors();
        $this->post(route('aula.actividades.iniciar', [$inscripcion->id, $otra->id]))->assertRedirect();
        $this->post(route('aula.actividades.entregar', [$inscripcion->id, $otra->id]), ['opciones' => [2]])->assertRedirect()->assertSessionHasNoErrors();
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
        $this->postJson($entrega, ['opciones' => [2]])->assertUnprocessable();
        $this->postJson($inicio)->assertUnprocessable();
        $this->post(route('aula.actividades.entregar', [$inscripcion->id, $practica->id]), ['opciones' => [1]])
            ->assertRedirect()->assertSessionHasNoErrors();
        $this->post($inicio)->assertRedirect()->assertSessionHasNoErrors();
        $intentos = Entrega::query()->where('actividad_id', $final->id)->orderBy('numero_intento')->get();
        self::assertSame(['vencida', 'en_curso'], $intentos->pluck('estado')->all());
        self::assertSame([1, 2], $intentos->pluck('respuestas_json.ciclo')->all());
        $this->post($entrega, ['opciones' => [2]])->assertRedirect()->assertSessionHasNoErrors();
        $this->travel(2)->days();
        $this->postJson($inicio)->assertUnprocessable();
        $this->get(route('aula.actividades', $inscripcion->id))->assertOk()->assertSee('100.00 de 100');
    }

    private function publicarFinal(string $titulo, int $orden, int $intentos = 3): Actividad
    {
        $modulo = $this->record(ModuloCurso::class, ['curso_id' => $this->grupo->edicion->curso_id, 'titulo' => $titulo, 'orden' => $orden, 'obligatorio' => true]);
        $grupo = [$this->institucion->id, $this->grupo->id];
        $this->actingAs($this->admin)->post(route('academico.actividades.crear', $grupo), [
            'modulo_id' => $modulo->id, 'titulo' => 'Final '.$titulo, 'tipo' => 'final', 'formato' => 'cuestionario',
            'instrucciones' => 'Elige una respuesta.', 'minutos' => 1, 'intentos' => $intentos,
            'preguntas' => [['enunciado' => 'Pregunta reservada', 'a' => 'Uno', 'b' => 'Dos', 'c' => 'Tres', 'correcta' => 2]],
        ])->assertRedirect()->assertSessionHasNoErrors();
        $final = Actividad::where('modulo_id', $modulo->id)->sole();
        $this->post(route('academico.actividades.estado', [...$grupo, $final->id, 'publicar']))->assertRedirect()->assertSessionHasNoErrors();

        return $final->fresh();
    }
}
