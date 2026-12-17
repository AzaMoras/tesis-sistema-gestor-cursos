<?php

namespace Tests\Feature;

use App\Models\Asistencia;
use App\Models\Bitacora;
use App\Models\GrupoInstructor;
use App\Models\Inscripcion;
use App\Models\Instructor;
use App\Models\Sesion;
use App\Models\User;
use App\Services\SesionVirtualService;
use App\Services\VigenciaAccesoService;
use Tests\Support\ServiceTestCase;

class AsistenciaVirtualTest extends ServiceTestCase
{
    private User $mentor;

    private Sesion $sesion;

    protected function setUp(): void
    {
        parent::setUp();
        $this->grupo->edicion->forceFill(['modalidad' => 'acompanada', 'tipo_vigencia' => 'con_vencimiento', 'duracion_acceso_dias' => 30])->save();
        $this->mentor = $this->userWithRole('instructor');
        $perfil = $this->record(Instructor::class, [
            'user_id' => $this->mentor->id, 'estado_validacion' => 'validado', 'especialidad' => 'Mentoría',
        ]);
        $this->record(GrupoInstructor::class, [
            'grupo_id' => $this->grupo->id, 'instructor_id' => $perfil->id, 'fecha_asignacion' => now()->subDays(2),
        ]);
        $this->sesion = $this->record(Sesion::class, [
            'grupo_id' => $this->grupo->id, 'instructor_id' => $perfil->id, 'titulo' => 'Sesión con asistencia',
            'inicio_at' => now()->subHours(3), 'fin_at' => now()->subHours(2), 'estado' => 'realizada',
        ]);
    }

    public function test_registro_unico_y_correccion_con_auditoria_y_autorizacion_especifica(): void
    {
        $inscripcion = $this->vigenteDuranteSesion();
        $datos = ['inscripcion_id' => $inscripcion->id, 'estado' => 'presente'];
        $this->actingAs($this->mentor)->postJson($this->url(), $datos)->assertForbidden();
        $this->grant($this->mentor, SesionVirtualService::ASISTENCIA, role: 'instructor');
        $this->post($this->url(), $datos)->assertRedirect();
        $asistencia = Asistencia::query()->sole();
        $this->postJson($this->url(), $datos)->assertUnprocessable()->assertJsonValidationErrors('inscripcion_id');
        $cambio = ['estado' => 'justificada'] + $datos;
        $this->postJson($this->url(true), $cambio)->assertUnprocessable()->assertJsonValidationErrors('motivo');

        $this->grant($this->admin, 'cursos.gestionar');
        $this->actingAs($this->admin)->postJson($this->url(true), $cambio + ['motivo' => 'Corrección documentada'])->assertForbidden();
        $this->grant($this->admin, SesionVirtualService::ASISTENCIA);
        $this->get(route('sesiones.detalle', [$this->institucion->id, $this->grupo->id, $this->sesion->id]))
            ->assertOk()->assertSee('Corregir asistencia');
        $registroOriginal = $asistencia->fecha_registro->toDateTimeString();
        $this->travel(1)->hours();
        $this->post($this->url(true), $cambio + ['motivo' => 'Corrección documentada'])->assertRedirect();
        $asistencia->refresh();
        self::assertSame($this->mentor->id, $asistencia->registrado_por);
        self::assertSame($registroOriginal, $asistencia->fecha_registro->toDateTimeString());
        self::assertSame('justificada', $asistencia->estado);
        $evento = Bitacora::query()->where('accion', 'asistencias.corregir')->sole();
        self::assertSame($this->admin->id, $evento->usuario_id);
        self::assertTrue($evento->fecha_accion->eq(now()));
        self::assertSame($asistencia->id, $evento->registro_id);
        self::assertSame([
            'sesion_id' => $this->sesion->id, 'inscripcion_id' => $inscripcion->id,
            'anterior' => 'presente', 'nuevo' => 'justificada', 'motivo' => 'Corrección documentada',
        ], $evento->detalles_json);
    }

    public function test_elegibilidad_en_la_sesion_admite_vencimiento_y_cancelacion_posteriores(): void
    {
        $this->grant($this->mentor, SesionVirtualService::ASISTENCIA, role: 'instructor');
        $this->actingAs($this->mentor);
        $vencida = $this->vigenteDuranteSesion();
        $cancelada = $this->vigenteDuranteSesion([
            'estado' => 'cancelada', 'fecha_cancelacion' => now()->subHour(),
        ]);
        foreach ([$vencida, $cancelada] as $inscripcion) {
            $this->post($this->url(), ['inscripcion_id' => $inscripcion->id, 'estado' => 'presente'])->assertRedirect();
        }
        foreach ([
            ['acceso_vence_at' => $this->sesion->inicio_at],
            ['acceso_inicia_at' => now()->subHour()],
            ['acceso_inicia_at' => null, 'acceso_vence_at' => null],
            ['estado' => 'cancelada', 'fecha_cancelacion' => null],
            ['estado' => 'cancelada', 'fecha_cancelacion' => now()->subHours(4)],
            ['prorroga_gratuita_aplicada_at' => now()->subHour(), 'acceso_vence_at' => now()->addDay()],
        ] as $cambios) {
            $inelegible = $this->vigenteDuranteSesion($cambios);
            $this->postJson($this->url(), ['inscripcion_id' => $inelegible->id, 'estado' => 'presente'])
                ->assertUnprocessable()->assertJsonValidationErrors('inscripcion_id');
        }
        $this->assertDatabaseCount('asistencias', 2);
    }

    public function test_prorroga_posterior_requiere_y_respeta_el_vencimiento_auditado(): void
    {
        $this->grant($this->mentor, SesionVirtualService::ASISTENCIA, role: 'instructor');
        $this->actingAs($this->mentor);
        foreach ([true, false] as $cubriaLaSesion) {
            $prorroga = now()->subHour();
            $inscripcion = $this->vigenteDuranteSesion(['prorroga_gratuita_aplicada_at' => $prorroga, 'acceso_vence_at' => now()->addDays(14)]);
            $this->record(Bitacora::class, [
                'institucion_id' => $this->institucion->id, 'usuario_id' => $this->admin->id,
                'accion' => 'vigencia.prorroga_gratuita', 'entidad' => 'inscripciones', 'registro_id' => $inscripcion->id, 'fecha_accion' => $prorroga,
                'detalles_json' => [
                    'vencimiento_anterior' => now()->subHours($cubriaLaSesion ? 2 : 4)->toIso8601String(),
                    'vencimiento_nuevo' => $inscripcion->acceso_vence_at->toIso8601String(),
                ],
            ]);
            $respuesta = $this->postJson($this->url(), ['inscripcion_id' => $inscripcion->id, 'estado' => 'presente']);
            $cubriaLaSesion ? $respuesta->assertRedirect() : $respuesta->assertUnprocessable();
        }
        $this->assertDatabaseCount('asistencias', 1);
    }

    public function test_conserva_la_politica_activada_en_ambos_sentidos_de_cambio(): void
    {
        $this->grant($this->admin, 'inscripciones.gestionar');
        $this->grant($this->mentor, SesionVirtualService::ASISTENCIA, role: 'instructor');
        $this->actingAs($this->mentor);
        $edicion = $this->grupo->edicion;
        foreach (['sin_vencimiento', 'con_vencimiento'] as $tipo) {
            $limitada = $tipo === 'con_vencimiento';
            $this->travel(-3)->days();
            $edicion->forceFill(['tipo_vigencia' => $tipo, 'duracion_acceso_dias' => $limitada ? 1 : null])->save();
            $inscripcion = $this->enrollment(participant: $this->participant());
            app(VigenciaAccesoService::class)->activar($this->admin, $this->institucion->id, $inscripcion->id);
            $this->travel(3)->days();
            $edicion->forceFill([
                'tipo_vigencia' => $limitada ? 'sin_vencimiento' : 'con_vencimiento',
                'duracion_acceso_dias' => $limitada ? null : 30,
            ])->save();
            $respuesta = $this->postJson($this->url(), ['inscripcion_id' => $inscripcion->id, 'estado' => 'presente']);
            $limitada ? $respuesta->assertUnprocessable() : $respuesta->assertRedirect();
        }
        $this->assertDatabaseCount('asistencias', 1);
    }

    public function test_identifica_la_fila_legada_sin_vigencia_demostrable(): void
    {
        $this->grupo->edicion->forceFill(['tipo_vigencia' => 'sin_vencimiento', 'duracion_acceso_dias' => null])->save();
        $this->grant($this->mentor, SesionVirtualService::ASISTENCIA, role: 'instructor');
        for ($i = 0; $i < 15; $i++) {
            $this->vigenteDuranteSesion();
        }
        $inscripcion = $this->vigenteDuranteSesion(['acceso_vence_at' => null]);
        $detalle = route('sesiones.detalle', [$this->institucion->id, $this->grupo->id, $this->sesion->id, 'pagina_asistencia' => 2]);
        $this->actingAs($this->mentor)->post($this->url().'?pagina_asistencia=2', [
            'inscripcion_id' => $inscripcion->id, 'estado' => 'presente',
        ])->assertRedirect($detalle.'#asistencia-'.$inscripcion->id);
        $this->get($detalle)->assertOk()->assertSee('Inscripción '.$inscripcion->id)
            ->assertSee('aria-describedby="error-asistencia-'.$inscripcion->id.'"', false)
            ->assertSee('faltan datos históricos');
        $this->assertDatabaseCount('asistencias', 0);
    }

    public function test_prorroga_real_tardia_solo_restaura_el_acceso_desde_su_aplicacion(): void
    {
        $this->grant($this->admin, 'inscripciones.gestionar');
        $this->grant($this->mentor, SesionVirtualService::ASISTENCIA, role: 'instructor');
        $this->actingAs($this->mentor);
        $this->grupo->edicion->forceFill(['duracion_acceso_dias' => 1, 'prorroga_gratuita_dias' => 14])->save();
        $this->travel(-3)->days();
        $inscripcion = $this->enrollment();
        $vigencia = app(VigenciaAccesoService::class);
        $vigencia->activar($this->admin, $this->institucion->id, $inscripcion->id);
        $this->travel(3)->days();
        $this->travel(-1)->hours();
        $vigencia->aplicarProrrogaGratuita($this->admin, $this->institucion->id, $inscripcion->id);
        $this->travel(1)->hours();

        $datos = ['inscripcion_id' => $inscripcion->id, 'estado' => 'presente'];
        $this->postJson($this->url(), $datos)->assertUnprocessable()->assertJsonValidationErrors('inscripcion_id');
        $this->sesion->forceFill(['inicio_at' => now()->subMinutes(30), 'fin_at' => now()->subMinutes(10)])->save();
        $this->post($this->url(), $datos)->assertRedirect();
        $this->assertDatabaseCount('asistencias', 1);

        $inscripcion->refresh()->forceFill(['acceso_vence_at' => now()->addDays(20)])->save();
        $this->postJson($this->url(true), ['estado' => 'justificada', 'motivo' => 'Revisión'] + $datos)
            ->assertUnprocessable()->assertJsonValidationErrors('inscripcion_id');
        $this->assertDatabaseHas('asistencias', ['inscripcion_id' => $inscripcion->id, 'estado' => 'presente']);
    }

    public function test_rechaza_grupo_ajeno_sesion_futura_y_cancelada(): void
    {
        $this->grant($this->mentor, SesionVirtualService::ASISTENCIA, role: 'instructor');
        $this->actingAs($this->mentor);
        $otra = $this->enrollment(group: $this->group());
        $this->postJson($this->url(), ['inscripcion_id' => $otra->id, 'estado' => 'presente'])->assertNotFound();
        $inscripcion = $this->vigenteDuranteSesion();
        $datos = ['inscripcion_id' => $inscripcion->id, 'estado' => 'presente'];
        $this->sesion->forceFill(['estado' => 'cancelada'])->save();
        $this->postJson($this->url(), $datos)->assertUnprocessable();
        $this->sesion->forceFill(['estado' => 'programada', 'inicio_at' => now()->addHour(), 'fin_at' => now()->addHours(2)])->save();
        $this->postJson($this->url(), $datos)->assertUnprocessable();
        $this->assertDatabaseCount('asistencias', 0);
    }

    public function test_personal_con_permiso_de_asistencia_encuentra_sus_grupos_desde_mi_cuenta(): void
    {
        $url = route('asistencia.institucional');
        $this->actingAs($this->admin)->get($url)->assertForbidden();
        $this->grant($this->admin, SesionVirtualService::ASISTENCIA);
        $this->get('/mi-cuenta')->assertOk()->assertSee('Asistencia institucional')->assertDontSee('Panel de gestión');
        $this->get($url)->assertOk()->assertSee($this->grupo->codigo)->assertHeader('Cache-Control', 'no-store, private');
        $this->get($url.'?institucion='.$this->otraInstitucion->id)->assertForbidden();
        $this->get(route('sesiones.detalle', [$this->institucion->id, $this->grupo->id, $this->sesion->id]))
            ->assertOk()->assertSee('Asistencia')->assertDontSee('Marcar como realizada');
    }

    private function vigenteDuranteSesion(array $cambios = []): Inscripcion
    {
        return $this->enrollment($cambios + [
            'acceso_inicia_at' => now()->subHours(12), 'acceso_vence_at' => now()->subHours(2),
        ], participant: $this->participant());
    }

    private function url(bool $corregir = false): string
    {
        return route($corregir ? 'sesiones.asistencia.corregir' : 'sesiones.asistencia', [$this->institucion->id, $this->grupo->id, $this->sesion->id]);
    }
}
