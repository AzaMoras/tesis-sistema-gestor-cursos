<?php

namespace Tests\Feature;

use App\Models\Bitacora;
use App\Models\Grupo;
use App\Models\GrupoInstructor;
use App\Models\Instructor;
use App\Models\Permiso;
use App\Models\Sesion;
use App\Models\User;
use App\Services\SesionVirtualService;
use Tests\Support\ServiceTestCase;

class GestionSesionesVirtualesTest extends ServiceTestCase
{
    private User $mentor;

    private Instructor $perfil;

    protected function setUp(): void
    {
        parent::setUp();
        $this->grant($this->admin, 'cursos.gestionar');
        $this->mentor = $this->userWithRole('instructor');
        $this->perfil = $this->record(Instructor::class, [
            'user_id' => $this->mentor->id, 'estado_validacion' => 'validado', 'especialidad' => 'Mentoría',
        ]);
        $this->prepararGrupo($this->grupo, $this->perfil);
    }

    public function test_rechaza_anios_extensos_en_ambas_fechas(): void
    {
        $this->actingAs($this->admin)->postJson($this->url('programar'), [
            'inicio_at' => '12026-10-28T09:00', 'fin_at' => '12026-10-28T10:00',
        ] + $this->datos())->assertUnprocessable()->assertJsonValidationErrors(['inicio_at', 'fin_at'])
            ->assertJsonPath('errors.inicio_at.0', 'Indica un inicio válido con hora y año de cuatro dígitos.');
        self::assertFalse(Sesion::query()->exists());
    }

    public function test_programa_convierte_a_utc_y_evade_traslapes_de_grupo_e_instructor(): void
    {
        $this->actingAs($this->admin);
        $this->get($this->url('index'))->assertOk()->assertSee('Programar sesión');
        $this->post($this->url('programar'), $this->datos())->assertRedirect();
        $sesion = Sesion::query()->sole();
        self::assertSame('2026-10-28 15:00:00', $sesion->inicio_at->format('Y-m-d H:i:s'));
        $this->get($this->url('detalle', $sesion->id))->assertOk()->assertHeader('Cache-Control', 'no-store, private')
            ->assertSee('28/10/2026 09:00')->assertSee('https://meet.google.com/reunion');
        $this->postJson($this->url('programar'), $this->datos())->assertUnprocessable()->assertJsonValidationErrors('inicio_at');
        $otroGrupo = $this->group();
        $this->prepararGrupo($otroGrupo, $this->perfil);
        $this->postJson($this->url('programar', grupo: $otroGrupo), $this->datos())->assertUnprocessable()->assertJsonValidationErrors('inicio_at');
        $this->post($this->url('programar', grupo: $otroGrupo), $this->datos('10:00', '11:00'))->assertRedirect();
        $this->postJson($this->url('programar'), $this->datos('08:00', '07:00'))->assertUnprocessable();
        $this->postJson($this->url('programar'), ['inicio_at' => '2026-11-30T09:00', 'fin_at' => '2026-11-30T10:00'] + $this->datos())->assertUnprocessable();
        $this->postJson($this->url('programar'), ['enlace_virtual' => 'http://meet.google.com/insegura'] + $this->datos())
            ->assertUnprocessable()->assertJsonValidationErrors('enlace_virtual');
        $this->from($this->url('index'))->post($this->url('programar'), ['enlace_virtual' => 'https://meet.google.com/privado', 'titulo' => ''] + $this->datos())
            ->assertSessionHasErrors('titulo')->assertSessionMissing('_old_input.enlace_virtual');
        $this->assertDatabaseCount('sesiones', 2);
        foreach (Bitacora::query()->where('entidad', 'sesiones')->get() as $evento) {
            self::assertArrayNotHasKey('enlace_virtual', $evento->detalles_json);
        }
    }

    public function test_catalogo_incorpora_permisos_academicos_sin_concesiones_automaticas(): void
    {
        $permisos = Permiso::query()->whereIn('clave', [SesionVirtualService::GESTION, SesionVirtualService::ASISTENCIA])->get();
        self::assertCount(2, $permisos);
        self::assertFalse(Permiso::query()->whereKey($permisos->modelKeys())->whereHas('roles')->exists());
    }

    public function test_instructor_necesita_permiso_perfil_asignacion_y_propiedad(): void
    {
        $this->actingAs($this->mentor)->postJson($this->url('programar'), $this->datos())->assertForbidden();
        $this->grant($this->mentor, SesionVirtualService::GESTION, role: 'instructor');
        $grupoAjeno = $this->group($this->otraInstitucion);
        $this->postJson($this->url('programar', grupo: $grupoAjeno), $this->datos())->assertNotFound();
        $sinAsignar = $this->group();
        $sinAsignar->edicion->forceFill(['modalidad' => 'acompanada'])->save();
        $this->postJson($this->url('programar', grupo: $sinAsignar), $this->datos())->assertForbidden();
        $this->perfil->forceFill(['estado_validacion' => 'pendiente'])->save();
        $this->postJson($this->url('programar'), $this->datos())->assertForbidden();
        $this->perfil->forceFill(['estado_validacion' => 'validado'])->save();
        $this->mentor->forceFill(['estado_cuenta' => 'inactiva'])->save();
        $this->postJson($this->url('programar'), $this->datos())->assertForbidden();
        $this->mentor->forceFill(['estado_cuenta' => 'activa'])->save();
        $this->post($this->url('programar'), ['instructor_id' => 9999] + $this->datos())->assertRedirect();
        $sesion = Sesion::query()->sole();
        self::assertSame($this->perfil->id, $sesion->instructor_id);
        $this->post($this->url('editar', $sesion->id), ['titulo' => 'Título corregido'] + array_diff_key($this->datos(), ['instructor_id' => true]))->assertRedirect();
        $otro = $this->otroInstructor();
        $this->actingAs($otro->usuario)->postJson($this->url('editar', $sesion->id), array_diff_key($this->datos(), ['instructor_id' => true]))->assertForbidden();
        $this->get($this->url('detalle', $sesion->id))->assertForbidden()->assertDontSee('https://meet.google.com/reunion');
        $this->grupo->edicion->forceFill(['modalidad' => 'autogestionado'])->save();
        $this->actingAs($this->admin)->postJson($this->url('programar'), $this->datos())->assertNotFound();
    }

    public function test_respeta_agenda_legacy_y_condiciones_del_grupo(): void
    {
        $otroGrupo = $this->group();
        $this->prepararGrupo($otroGrupo, $this->perfil);
        $this->record(Sesion::class, [
            'grupo_id' => $otroGrupo->id, 'titulo' => 'Sesión anterior sin responsable',
            'inicio_at' => '2026-10-28 15:00:00', 'fin_at' => '2026-10-28 16:00:00',
        ]);
        $this->actingAs($this->admin)->postJson($this->url('programar'), $this->datos())
            ->assertUnprocessable()->assertJsonValidationErrors('inicio_at');
        $this->grupo->forceFill(['estado' => 'borrador'])->save();
        $this->postJson($this->url('programar'), $this->datos('10:00', '11:00'))
            ->assertUnprocessable()->assertJsonValidationErrors('sesion');
        $this->assertDatabaseCount('sesiones', 1);
    }

    public function test_transfiere_solo_programadas_vigila_cruces_y_preserva_responsables_historicos(): void
    {
        $receptor = $this->otroInstructor();
        $this->actingAs($this->admin)->post($this->url('programar'), $this->datos())->assertRedirect();
        $sesion = Sesion::query()->sole();
        $datos = ['motivo' => 'Ajuste docente', 'instructor_id' => $receptor->id];
        $this->grant($this->mentor, SesionVirtualService::GESTION, role: 'instructor');
        $this->actingAs($this->mentor)->postJson($this->url('transferir', $sesion->id), $datos)->assertForbidden();
        $this->actingAs($this->admin);
        $receptor->forceFill(['estado_validacion' => 'pendiente'])->save();
        $this->postJson($this->url('transferir', $sesion->id), $datos)->assertUnprocessable();
        $receptor->forceFill(['estado_validacion' => 'validado'])->save();
        $otro = $this->group();
        $this->prepararGrupo($otro, $receptor);
        $this->post($this->url('programar', grupo: $otro), ['instructor_id' => $receptor->id] + $this->datos())->assertRedirect();
        $conflicto = Sesion::query()->where('grupo_id', $otro->id)->sole();
        $this->postJson($this->url('transferir', $sesion->id), $datos)->assertUnprocessable()->assertJsonValidationErrors('inicio_at');
        $this->post($this->url('cancelar', $conflicto->id, $otro), ['motivo' => 'Horario liberado'])->assertRedirect();
        $this->post($this->url('transferir', $sesion->id), $datos)->assertRedirect();
        $evento = Bitacora::query()->where('accion', 'sesiones.transferir')->sole();
        self::assertSame($this->admin->id, $evento->usuario_id);
        self::assertSame($this->perfil->id, $evento->detalles_json['instructor_anterior_id']);
        self::assertSame($receptor->id, $evento->detalles_json['instructor_nuevo_id']);
        self::assertSame('Ajuste docente', $evento->detalles_json['motivo']);
        $periodo = $this->grupo->periodosInstructor()->where('instructor_id', $this->perfil->id)->sole();
        $this->post(route('gestion.grupos.instructores.finalizar', [$this->institucion->id, $this->grupo->id, $periodo->id]),
            ['motivo_finalizacion' => 'Sesión transferida'])->assertRedirect();
        $this->postJson($this->url('transferir', $conflicto->id, $otro), $datos)->assertUnprocessable();
        $this->grant($this->mentor, SesionVirtualService::GESTION, role: 'instructor');
        $this->actingAs($this->mentor)->get($this->url('detalle', $sesion->id))->assertForbidden()
            ->assertDontSee('https://meet.google.com/reunion');
        $this->actingAs($this->admin);
        $sesion->forceFill(['estado' => 'realizada'])->save();
        $this->postJson($this->url('transferir', $sesion->id), $datos)->assertUnprocessable();
        self::assertSame($receptor->id, $sesion->fresh()->instructor_id);
    }

    public function test_realizacion_es_explicita_y_cancelacion_conserva_motivo_fechas_y_responsable(): void
    {
        $this->actingAs($this->admin)->post($this->url('programar'), $this->datos())->assertRedirect();
        $sesion = Sesion::query()->sole();
        $this->postJson($this->url('realizar', $sesion->id))->assertUnprocessable();
        $this->postJson($this->url('cancelar', $sesion->id))->assertUnprocessable()->assertJsonValidationErrors('motivo');
        $this->post($this->url('programar'), $this->datos('10:00', '11:00'))->assertRedirect();
        $cancelada = Sesion::query()->latest('id')->firstOrFail();
        $this->post($this->url('cancelar', $cancelada->id), ['motivo' => 'Cierre de plataforma'])->assertRedirect();
        $this->get($this->url('detalle', $cancelada->id))->assertOk()->assertSee('Cierre de plataforma')->assertDontSee('https://meet.google.com/reunion');
        self::assertTrue($cancelada->inicio_at->eq($cancelada->fresh()->inicio_at));
        self::assertSame($this->perfil->id, $cancelada->fresh()->instructor_id);
        $this->travelTo($sesion->fin_at);
        self::assertSame('programada', $sesion->fresh()->estado);
        $this->post($this->url('realizar', $sesion->id))->assertRedirect();
        $this->get($this->url('detalle', $sesion->id))->assertOk()->assertSee('Sesión marcada como realizada.')
            ->assertSee('Realizada')->assertDontSee('Marcar como realizada')->assertDontSee('Cancelar sesión');
        self::assertSame('realizada', $sesion->fresh()->estado);
        $this->postJson($this->url('realizar', $sesion->id))->assertUnprocessable()
            ->assertJsonPath('errors.sesion.0', 'Esta sesión ya está marcada como realizada.');
        $this->postJson($this->url('cancelar', $sesion->id), ['motivo' => 'No permitido'])->assertUnprocessable();
    }

    private function prepararGrupo(Grupo $grupo, Instructor $perfil): void
    {
        $grupo->forceFill(['estado' => 'abierta'])->save();
        $grupo->edicion->forceFill(['modalidad' => 'acompanada'])->save();
        $this->record(GrupoInstructor::class, ['grupo_id' => $grupo->id, 'instructor_id' => $perfil->id, 'fecha_asignacion' => now()->subDay()]);
    }

    private function otroInstructor(): Instructor
    {
        $usuario = $this->userWithRole('instructor');
        $this->grant($usuario, SesionVirtualService::GESTION, role: 'instructor');
        $perfil = $this->record(Instructor::class, ['user_id' => $usuario->id, 'estado_validacion' => 'validado', 'especialidad' => 'Mentoría']);
        $this->prepararGrupo($this->grupo, $perfil);

        return $perfil;
    }

    private function datos(string $inicio = '09:00', string $fin = '10:00'): array
    {
        return [
            'titulo' => 'Reunión de prueba', 'inicio_at' => '2026-10-28T'.$inicio, 'fin_at' => '2026-10-28T'.$fin,
            'enlace_virtual' => 'https://meet.google.com/reunion', 'instructor_id' => $this->perfil->id,
        ];
    }

    private function url(string $accion, ?int $sesion = null, ?Grupo $grupo = null): string
    {
        return route('sesiones.'.$accion, array_filter([$this->institucion->id, ($grupo ?? $this->grupo)->id, $sesion]));
    }
}
