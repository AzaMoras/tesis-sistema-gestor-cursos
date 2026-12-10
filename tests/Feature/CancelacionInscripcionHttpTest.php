<?php

namespace Tests\Feature;

use App\Models\Actividad;
use App\Models\Bitacora;
use App\Models\Entrega;
use App\Models\Evaluacion;
use App\Models\Grupo;
use App\Models\Inscripcion;
use App\Models\Institucion;
use App\Models\Pago;
use App\Models\Permiso;
use App\Models\Rol;
use App\Models\RolPermiso;
use App\Models\User;
use App\Models\UsuarioRol;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Tests\Support\InscripcionPublicaTestCase;

class CancelacionInscripcionHttpTest extends InscripcionPublicaTestCase
{
    private const CONFIRMACION = ['confirmacion' => '1', 'motivo' => 'Cambio de horario.'];

    public function test_el_propietario_cancela_desde_mis_cursos_y_otra_persona_ocupa_el_lugar(): void
    {
        $this->grupo->forceFill(['cupo_maximo' => 1])->save();
        $inscripcion = $this->inscribir($this->usuario);
        $otro = $this->nuevoParticipante();
        $this->actingAs($otro)->post($this->destino(), ['confirmacion' => '1'])->assertSessionHasErrors('cupo');
        $url = route('inscripciones.cancelar', $inscripcion->id);

        $this->actingAs($this->usuario)->get('/mis-cursos')->assertOk()
            ->assertSee('href="'.$url.'"', false)->assertSee('Cancelar inscripción');
        $this->get($url)->assertOk()
            ->assertSee('La cancelación libera el cupo')
            ->assertSee('no está garantizada')->assertSee('name="confirmacion"', false)->assertSee('name="motivo"', false);
        self::assertSame('confirmada', $inscripcion->fresh()->estado);

        $this->post($url, self::CONFIRMACION)->assertRedirect('/mis-cursos')->assertSessionHas('status');
        $this->get('/mis-cursos')->assertOk()->assertSee('La inscripción fue cancelada')
            ->assertSee('Estado de inscripción: cancelada')->assertSee('Fecha de cancelación')
            ->assertDontSee('href="'.$url.'"', false)->assertDontSee('Entrar al aula');
        $this->get(route('aula.show', $inscripcion->id))->assertForbidden();

        $bitacora = $this->cancelaciones()->sole();
        self::assertSame($this->usuario->id, $bitacora->usuario_id);
        self::assertSame('Cambio de horario.', $bitacora->detalles_json['motivo']);
        $this->post($this->destino(), ['confirmacion' => '1'])->assertSessionHasErrors('inscripcion');
        $this->inscribir($otro);
        $this->assertDatabaseCount('inscripciones', 2);
        $this->assertDatabaseCount('pagos', 0);
    }

    public function test_la_confirmacion_es_explicita_y_los_errores_vuelven_al_formulario_correcto(): void
    {
        $url = route('inscripciones.cancelar', $this->inscribir($this->usuario)->id);
        $this->get($url)->assertOk();
        $this->withCookie(config('session.cookie'), session()->getId());
        $this->from('https://externo.test')->post($url, ['motivo' => 'Quiero retirarme.'])
            ->assertRedirect($url)->assertSessionHasErrors('confirmacion')->assertSessionHasInput('motivo', 'Quiero retirarme.');
        $formulario = $this->get($url)->assertOk()->assertSee('Quiero retirarme.');
        self::assertStringContainsString('Confirma que deseas cancelar la inscripción.', strip_tags($formulario->getContent()));

        $this->postJson($url, ['confirmacion' => '0', 'motivo' => 'Uno.'])->assertUnprocessable()->assertJsonValidationErrors('confirmacion');
        foreach (['  ', ['texto'], str_repeat('á', 4001)] as $motivo) {
            $this->postJson($url, ['confirmacion' => '1', 'motivo' => $motivo])->assertUnprocessable()->assertJsonValidationErrors('motivo');
        }
        $this->postJson($url, ['confirmacion' => '1'])->assertUnprocessable()->assertJsonValidationErrors('motivo');
        $this->assertDatabaseHas('inscripciones', ['estado' => 'confirmada', 'fecha_cancelacion' => null]);
        self::assertSame(0, $this->cancelaciones()->count());
    }

    public function test_rechaza_campos_fabricados_y_no_aplica_una_cancelacion_duplicada(): void
    {
        $inscripcion = $this->inscribir($this->usuario);
        $url = route('inscripciones.cancelar', $inscripcion->id);
        $this->postJson($url, self::CONFIRMACION + [
            'institucion_id' => $this->institucion->id, 'estado' => 'cancelada', 'usuario_id' => $this->usuario->id, 'permiso' => 'inscripciones.gestionar',
        ])->assertUnprocessable()->assertJsonValidationErrors('solicitud');
        self::assertSame('confirmada', $inscripcion->fresh()->estado);

        $this->post($url, self::CONFIRMACION)->assertRedirect('/mis-cursos');
        $fecha = $inscripcion->fresh()->fecha_cancelacion;
        $this->travel(1)->minute();
        $this->post($url, ['confirmacion' => '1', 'motivo' => 'Segundo motivo.'])
            ->assertRedirect($url)->assertSessionHasErrors('inscripcion');
        $this->get($url)->assertOk()->assertSee('La inscripción ya tiene una cancelación registrada.')->assertDontSee('Confirmar cancelación');
        self::assertTrue($fecha->eq($inscripcion->fresh()->fecha_cancelacion));
        self::assertSame('Cambio de horario.', $this->cancelaciones()->sole()->detalles_json['motivo']);
    }

    public function test_la_ruta_de_mis_cursos_exige_autenticacion_cuenta_activa_y_propiedad(): void
    {
        $inscripcion = $this->inscribir($this->usuario);
        $url = route('inscripciones.cancelar', $inscripcion->id);
        $otro = $this->nuevoParticipante();
        $this->inscribir($otro);
        $this->get($url)->assertNotFound();
        $this->post($url, self::CONFIRMACION)->assertNotFound();
        config(['auth.verification.enabled' => true]);
        $this->actingAs($this->usuario)->get($url)->assertRedirect(route('verification.notice'));
        $this->post($url, self::CONFIRMACION)->assertRedirect(route('verification.notice'));
        config(['auth.verification.enabled' => false]);
        $this->actingAs($this->usuario->forceFill(['estado_cuenta' => 'pendiente']));
        $this->usuario->save();
        $this->get($url)->assertForbidden();
        $this->post($url, self::CONFIRMACION)->assertForbidden();
        $this->app['auth']->guard('web')->logout();
        $this->get($url)->assertRedirect('/login');
        $this->post($url, self::CONFIRMACION)->assertRedirect('/login');
        self::assertSame('confirmada', $inscripcion->fresh()->estado);
        self::assertSame(0, $this->cancelaciones()->count());
    }

    public function test_csrf_se_aplica_en_las_dos_interfaces_de_cancelacion(): void
    {
        $inscripcionPersonal = $this->inscribir($this->usuario);
        $inscripcionGestion = $this->inscribir($this->nuevoParticipante());
        $personal = $this->personalConPermisos($this->institucion, 'cursos.gestionar', 'inscripciones.gestionar');
        $this->app->bind(PreventRequestForgery::class, static fn ($app) => new class($app, $app['encrypter']) extends PreventRequestForgery
        {
            protected function runningUnitTests()
            {
                return false;
            }
        });

        $urlPersonal = route('inscripciones.cancelar', $inscripcionPersonal->id);
        $this->actingAs($this->usuario)->get($urlPersonal)->assertOk()->assertSee('name="_token"', false);
        $this->post($urlPersonal, self::CONFIRMACION)->assertStatus(419);
        $this->post($urlPersonal, self::CONFIRMACION + ['_token' => 'incorrecto'])->assertStatus(419);
        self::assertSame('confirmada', $inscripcionPersonal->fresh()->estado);
        $this->post($urlPersonal, self::CONFIRMACION + ['_token' => session()->token()])->assertRedirect('/mis-cursos');

        $urlGestion = $this->urlGestion($inscripcionGestion);
        $this->actingAs($personal)->get($urlGestion)->assertOk()->assertSee('name="_token"', false);
        $this->post($urlGestion, self::CONFIRMACION)->assertStatus(419);
        self::assertSame('confirmada', $inscripcionGestion->fresh()->estado);
        $this->post($urlGestion, self::CONFIRMACION + ['_token' => session()->token()])->assertRedirect($this->urlGrupo().'#inscripciones-grupo');
        self::assertSame(2, $this->cancelaciones()->count());
    }

    public function test_gestion_restringe_la_accion_al_permiso_y_al_grupo_de_la_institucion(): void
    {
        $inscripcion = $this->inscribir($this->usuario);
        $url = $this->urlGestion($inscripcion);
        $personalSinPermiso = $this->personalConPermisos($this->institucion, 'cursos.gestionar');
        $this->actingAs($personalSinPermiso)->get($this->urlGrupo())->assertOk()->assertDontSee('Inscripciones del grupo');
        $this->get($url)->assertForbidden();
        $this->post($url, self::CONFIRMACION)->assertForbidden();

        $externa = $this->record(Institucion::class, ['nombre' => 'Otra institución', 'slug' => 'externa', 'estado' => 'activa']);
        $personalExterno = $this->personalConPermisos($externa, 'cursos.gestionar', 'inscripciones.gestionar');
        $this->actingAs($personalExterno)->post($url, self::CONFIRMACION)->assertForbidden();
        $this->post(route('gestion.grupos.inscripciones.cancelar', [$externa->id, $this->grupo->id, $inscripcion->id]), self::CONFIRMACION)->assertNotFound();

        $personal = $this->personalConPermisos($this->institucion, 'cursos.gestionar', 'inscripciones.gestionar');
        $otroGrupo = $this->record(Grupo::class, ['edicion_id' => $this->edicion->id, 'codigo' => 'OTRO', 'cupo_maximo' => 1, 'estado' => 'abierta']);
        $this->actingAs($personal)->post(
            route('gestion.grupos.inscripciones.cancelar', [$this->institucion->id, $otroGrupo->id, $inscripcion->id]), self::CONFIRMACION,
        )->assertNotFound();
        $this->get(route('inscripciones.cancelar', $inscripcion->id))->assertForbidden();
        $this->get($this->urlGrupo().'?q=Persona&estado=confirmada')->assertOk()->assertSee('Inscripciones del grupo')->assertSee($url, false);
        $this->get($this->urlGrupo().'?q=NoExiste')->assertOk()->assertSee('No hay inscripciones que coincidan')->assertDontSee($url, false);
        self::assertSame(0, $this->cancelaciones()->count());

        $this->get($url)->assertOk()->assertSee($this->usuario->name)->assertSee($this->curso->titulo);
        $this->post($url, self::CONFIRMACION)->assertRedirect($this->urlGrupo().'#inscripciones-grupo');
        $this->get($this->urlGrupo().'?estado=cancelada')->assertOk()->assertSee('Cancelada')->assertDontSee($url, false);
        self::assertSame($personal->id, $this->cancelaciones()->sole()->usuario_id);
    }

    public function test_historial_academico_y_pagos_revisados_protegen_la_inscripcion_en_ambas_interfaces(): void
    {
        $academica = $this->inscribir($this->usuario);
        $financiera = $this->inscribir($this->nuevoParticipante());
        $personal = $this->personalConPermisos($this->institucion, 'cursos.gestionar', 'inscripciones.gestionar');
        $actividad = $this->record(Actividad::class, ['curso_id' => $this->curso->id, 'grupo_id' => $this->grupo->id,
            'titulo' => 'Actividad de prueba', 'tipo' => 'tarea', 'estado' => 'publicada'])->fresh();
        $entrega = $this->record(Entrega::class, ['inscripcion_id' => $academica->id, 'actividad_id' => $actividad->id,
            'numero_intento' => 1, 'fecha_entrega' => now(), 'estado' => 'enviada'])->fresh();
        $evaluacion = $this->record(Evaluacion::class, ['entrega_id' => $entrega->id, 'calificado_por' => $personal->id,
            'calificacion' => '90.00', 'fecha_evaluacion' => now()])->fresh();
        $pago = $this->record(Pago::class, ['inscripcion_id' => $financiera->id, 'referencia_interna' => fake()->uuid(),
            'monto' => '100.00', 'moneda' => 'MXN', 'metodo' => 'transferencia', 'estado' => 'verificado',
            'verificado_por' => $personal->id, 'fecha_pago' => now()])->fresh();

        $this->actingAs($this->usuario)->get('/mis-cursos')->assertOk()->assertDontSee('Cancelar inscripción');
        $this->postJson(route('inscripciones.cancelar', $academica->id), self::CONFIRMACION)
            ->assertUnprocessable()->assertJsonValidationErrors('inscripcion');
        $this->actingAs($personal)->get($this->urlGrupo())->assertOk()->assertDontSee('Cancelar inscripción');
        foreach ([$academica, $financiera] as $inscripcion) {
            $this->get($this->urlGestion($inscripcion))->assertOk()->assertSee('historial académico o pagos revisados')->assertDontSee('Confirmar cancelación');
            $this->postJson($this->urlGestion($inscripcion), self::CONFIRMACION)->assertUnprocessable()->assertJsonValidationErrors('inscripcion');
            self::assertSame('confirmada', $inscripcion->fresh()->estado);
        }
        foreach ([$actividad, $entrega, $evaluacion, $pago] as $registro) {
            self::assertSame($registro->getAttributes(), $registro->fresh()->getAttributes());
        }
        self::assertSame(0, $this->cancelaciones()->count());
    }

    public function test_cancela_una_reserva_con_pago_pendiente_y_conserva_el_pago(): void
    {
        $inscripcion = $this->inscribir($this->usuario);
        $inscripcion->forceFill(['estado' => 'pendiente_pago', 'reserva_vence_at' => now()->addHour(), 'precio_acordado' => '100.00'])->save();
        $pago = $this->record(Pago::class, ['inscripcion_id' => $inscripcion->id, 'referencia_interna' => fake()->uuid(),
            'monto' => '100.00', 'moneda' => 'MXN', 'metodo' => 'transferencia', 'estado' => 'pendiente'])->fresh();
        $url = route('inscripciones.cancelar', $inscripcion->id);
        $this->get('/mis-cursos')->assertOk()->assertSee($url, false);
        $this->post($url, self::CONFIRMACION)->assertRedirect('/mis-cursos');

        self::assertSame('cancelada', $inscripcion->fresh()->estado);
        self::assertNull($inscripcion->fresh()->reserva_vence_at);
        self::assertSame($pago->getAttributes(), $pago->fresh()->getAttributes());
        $this->assertDatabaseCount('pagos', 1);
    }

    private function inscribir(User $usuario): Inscripcion
    {
        $this->actingAs($usuario)->post($this->destino(), ['confirmacion' => '1'])->assertRedirect('/mis-cursos')->assertSessionHasNoErrors();

        return $usuario->participante->inscripciones()->sole();
    }

    private function urlGrupo(): string
    {
        return route('gestion.grupos.show', [$this->institucion->id, $this->grupo->id]);
    }

    private function urlGestion(Inscripcion $inscripcion): string
    {
        return route('gestion.grupos.inscripciones.cancelar', [$this->institucion->id, $this->grupo->id, $inscripcion->id]);
    }

    private function personalConPermisos(Institucion $institucion, string ...$claves): User
    {
        $usuario = User::factory()->create(['estado_cuenta' => 'activa']);
        $claveRol = count($claves) > 1 ? 'coordinador' : 'administrador';
        $rol = Rol::query()->where('clave', $claveRol)->first()
            ?? $this->record(Rol::class, ['clave' => $claveRol, 'nombre' => ucfirst($claveRol)]);
        $this->record(UsuarioRol::class, ['user_id' => $usuario->id, 'rol_id' => $rol->id, 'institucion_id' => $institucion->id]);
        foreach ($claves as $clave) {
            $permiso = Permiso::query()->where('clave', $clave)->first() ?? $this->record(Permiso::class, ['clave' => $clave]);
            if (! RolPermiso::query()->where('rol_id', $rol->id)->where('permiso_id', $permiso->id)->exists()) {
                $this->record(RolPermiso::class, ['rol_id' => $rol->id, 'permiso_id' => $permiso->id]);
            }
        }

        return $usuario;
    }

    private function cancelaciones(): Builder
    {
        return Bitacora::query()->where('accion', 'inscripciones.cancelar');
    }
}
