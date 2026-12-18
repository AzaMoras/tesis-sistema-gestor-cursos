<?php

namespace Tests\Feature;

use App\Models\Asistencia;
use App\Models\Bitacora;
use App\Models\Grupo;
use App\Models\GrupoInstructor;
use App\Models\Instructor;
use App\Models\Sesion;
use App\Models\User;
use App\Services\Soporte\AutorizacionInstitucional;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\UniqueConstraintViolationException;
use Tests\Support\ServiceTestCase;

class ConsultaInstructoresGrupoTest extends ServiceTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->grupo->edicion->forceFill(['modalidad' => 'acompanada'])->save();
    }

    public function test_filtra_elegibles_por_cuenta_perfil_rol_e_institucion(): void
    {
        $this->grant($this->admin, 'cursos.gestionar');
        $this->perfil($this->userWithRole('instructor'), 'Elena elegible');
        $this->perfil($this->userWithRole('instructor'), 'Rafael elegible');
        $this->perfil($this->userWithRole('instructor'), 'Elena pendiente', 'pendiente');
        $this->perfil($this->userWithRole('coordinador'), 'Elena sin rol');
        $ajeno = $this->perfil($this->userWithRole('instructor', $this->otraInstitucion), 'Elena ajena');
        $inactivo = $this->userWithRole('instructor');
        $inactivo->forceFill(['estado_cuenta' => 'inactiva'])->save();
        $this->perfil($inactivo, 'Elena inactiva');
        $asignado = $this->perfil($this->userWithRole('instructor'), 'Elena asignada');
        $this->grupo->instructores()->attach($asignado->id);
        $this->grupo->instructores()->attach($ajeno->id);

        $this->actingAs($this->admin)->get($this->url().'?nombre_instructor=Elena')
            ->assertOk()->assertSee('Elena elegible')
            ->assertDontSee('Rafael elegible')->assertDontSee('Elena pendiente')
            ->assertDontSee('Elena sin rol')->assertDontSee('Elena ajena')
            ->assertDontSee('Elena inactiva')->assertDontSee('Elena asignada');

        $this->get($this->url().'?instructores=asignados')->assertOk()
            ->assertSee('Elena asignada')->assertDontSee('Elena elegible')->assertDontSee('Elena ajena');
        $this->get($this->url().'?nombre_instructor=SinCoincidencias')->assertOk()
            ->assertSee('No hay instructores que coincidan con los filtros.');
        $this->assertDatabaseCount('grupo_instructor', 2);
        $this->assertDatabaseCount('bitacora', 0);
    }

    public function test_rechaza_acceso_sin_permiso_rol_o_ambito_institucional(): void
    {
        $sinPermiso = $this->userWithRole('administrador');
        $this->actingAs($sinPermiso)->get($this->url())->assertForbidden();

        $instructor = $this->userWithRole('instructor');
        $this->grant($instructor, 'cursos.gestionar', role: 'instructor');
        $this->actingAs($instructor)->get($this->url())->assertForbidden();
        $this->post($this->urlAsignacion(), ['instructor_id' => $instructor->id])->assertForbidden();
        $this->assertDatabaseCount('grupo_instructor', 0);

        $this->grant($this->admin, 'cursos.gestionar');
        $ajeno = $this->group($this->otraInstitucion);
        $this->actingAs($this->admin)->get($this->url($ajeno))->assertNotFound();
        $this->get($this->url().'?institucion_id='.$this->otraInstitucion->id.'&grupo_id='.$ajeno->id)
            ->assertOk()->assertSee('Instructores del grupo');
    }

    public function test_oculta_la_consulta_en_grupos_autogestionados(): void
    {
        $this->grant($this->admin, 'cursos.gestionar');
        $this->grupo->edicion->forceFill(['modalidad' => 'autogestionado'])->save();

        $this->actingAs($this->admin)->get($this->url())->assertOk()->assertDontSee('Instructores del grupo');
    }

    public function test_administrador_y_coordinador_pueden_asignar_y_la_bitacora_identifica_el_pivote(): void
    {
        $coordinador = $this->userWithRole('coordinador');
        $this->grant($this->admin, 'cursos.gestionar');
        $this->grant($coordinador, 'cursos.gestionar', role: 'coordinador');

        foreach ([$this->admin, $coordinador] as $actor) {
            $instructor = $this->perfil($this->userWithRole('instructor'), 'Mentor '.$actor->id);
            $this->actingAs($actor)->get($this->url())->assertOk()->assertSee('Asignar a '.$instructor->usuario->name);

            $this->followingRedirects()->post($this->urlAsignacion(), [
                'instructor_id' => $instructor->id,
                'grupo_id' => $this->group($this->otraInstitucion)->id,
                'institucion_id' => $this->otraInstitucion->id,
                'funcion' => 'manipulada',
            ])->assertOk()->assertSee('Instructor asignado correctamente.')->assertSee($instructor->usuario->name);

            $this->assertDatabaseHas('grupo_instructor', [
                'grupo_id' => $this->grupo->id, 'instructor_id' => $instructor->id, 'funcion' => 'principal',
            ]);
            $evento = Bitacora::query()->where('usuario_id', $actor->id)->sole();
            self::assertSame('instructores.asignar', $evento->accion);
            self::assertSame('grupo_instructor', $evento->entidad);
            self::assertSame($this->institucion->id, (int) $evento->institucion_id);
            self::assertSame(['grupo_id' => $this->grupo->id, 'instructor_id' => $instructor->id], $evento->detalles_json);
            self::assertSame($this->grupo->periodosInstructor()->where('instructor_id', $instructor->id)->sole()->id, $evento->registro_id);
        }
        $this->assertDatabaseCount('grupo_instructor', 2);
    }

    public function test_solicitud_revalida_el_ambito_la_elegibilidad_y_la_modalidad(): void
    {
        $cuenta = $this->userWithRole('instructor');
        $instructor = $this->perfil($cuenta, 'Mentor inicialmente elegible');
        $datos = ['instructor_id' => $instructor->id];
        $this->actingAs($this->admin)->post($this->urlAsignacion(), $datos)->assertForbidden();
        $this->grant($this->admin, 'cursos.gestionar');
        $this->get($this->url())->assertOk()->assertSee('Mentor inicialmente elegible');

        $ajeno = $this->group($this->otraInstitucion);
        $this->post($this->urlAsignacion($ajeno), $datos)->assertNotFound();
        $this->postJson($this->urlAsignacion(), ['instructor_id' => ['alterado']])
            ->assertUnprocessable()->assertJsonValidationErrors('instructor_id');

        $cuenta->forceFill(['estado_cuenta' => 'inactiva'])->save();
        $this->postJson($this->urlAsignacion(), $datos)->assertUnprocessable()->assertJsonValidationErrors('instructor_id');
        $cuenta->forceFill(['estado_cuenta' => 'activa'])->save();
        $instructor->forceFill(['estado_validacion' => 'pendiente'])->save();
        $this->postJson($this->urlAsignacion(), $datos)->assertUnprocessable()->assertJsonValidationErrors('instructor_id');
        $instructor->forceFill(['estado_validacion' => 'validado'])->save();
        $cuenta->rolesEnInstitucion($this->institucion->id)->detach();
        $this->assign($cuenta, 'instructor', $this->otraInstitucion);
        $this->postJson($this->urlAsignacion(), $datos)->assertUnprocessable()->assertJsonValidationErrors('instructor_id');
        $this->assign($cuenta, 'instructor');
        $this->grupo->edicion->forceFill(['modalidad' => 'autogestionado'])->save();
        $this->postJson($this->urlAsignacion(), $datos)->assertUnprocessable()->assertJsonValidationErrors('instructor_id');
        $this->assertDatabaseCount('grupo_instructor', 0);
        $this->assertDatabaseCount('bitacora', 0);
    }

    public function test_impide_autoasignacion_con_doble_rol_y_rechaza_duplicados(): void
    {
        $this->grant($this->admin, 'cursos.gestionar');
        $this->assign($this->admin, 'instructor');
        $propio = $this->perfil($this->admin, 'Administrador instructor');
        $instructor = $this->perfil($this->userWithRole('instructor'), 'Otro mentor');
        $this->actingAs($this->admin)->postJson($this->urlAsignacion(), ['instructor_id' => $propio->id])
            ->assertUnprocessable()->assertJsonPath('errors.instructor_id.0', 'No puedes asignarte a un grupo.');
        $this->post($this->urlAsignacion(), ['instructor_id' => $instructor->id])->assertRedirect();
        $this->postJson($this->urlAsignacion(), ['instructor_id' => $instructor->id])
            ->assertUnprocessable()->assertJsonPath('errors.instructor_id.0', 'El instructor ya está asignado a este grupo.');
        $this->assertDatabaseCount('grupo_instructor', 1);
        $this->assertDatabaseCount('bitacora', 1);
    }

    public function test_rechaza_cruces_del_grupo_o_del_instructor_y_admite_horarios_consecutivos(): void
    {
        $this->grant($this->admin, 'cursos.gestionar');
        $instructor = $this->perfil($this->userWithRole('instructor'), 'Mentor con agenda');
        $otroGrupo = $this->group($this->otraInstitucion);
        $otroGrupo->instructores()->attach($instructor->id);
        $inicio = now()->addDay()->startOfHour();
        $this->record(Sesion::class, [
            'grupo_id' => $otroGrupo->id, 'titulo' => 'Sesión externa', 'inicio_at' => $inicio, 'fin_at' => $inicio->copy()->addHour(),
        ]);
        $sesion = $this->record(Sesion::class, [
            'grupo_id' => $this->grupo->id, 'titulo' => 'Sesión del grupo',
            'inicio_at' => $inicio->copy()->addMinutes(30), 'fin_at' => $inicio->copy()->addHours(2),
        ]);
        $datos = ['instructor_id' => $instructor->id];
        $this->actingAs($this->admin)->postJson($this->urlAsignacion(), $datos)->assertUnprocessable()
            ->assertJsonPath('errors.instructor_id.0', 'La asignación presenta un cruce con sesiones programadas.');
        $this->assertDatabaseCount('bitacora', 0);

        $sesion->update(['inicio_at' => $inicio->copy()->addHour()]);
        $solapada = $this->record(Sesion::class, [
            'grupo_id' => $this->grupo->id, 'titulo' => 'Otra sesión del grupo',
            'inicio_at' => $inicio->copy()->addMinutes(90), 'fin_at' => $inicio->copy()->addHours(3),
        ]);
        $this->postJson($this->urlAsignacion(), $datos)->assertUnprocessable()->assertJsonValidationErrors('instructor_id');
        $solapada->forceFill(['estado' => 'cancelada'])->save();
        $this->post($this->urlAsignacion(), $datos)->assertRedirect()->assertSessionHas('status', 'Instructor asignado correctamente.');
        $this->assertDatabaseCount('grupo_instructor', 2);
    }

    public function test_finaliza_revoca_el_acceso_y_reasigna_con_un_nuevo_periodo(): void
    {
        $this->grant($this->admin, 'cursos.gestionar');
        $cuenta = $this->userWithRole('instructor');
        $instructor = $this->perfil($cuenta, 'Mentor reasignable');
        $this->actingAs($this->admin)->post($this->urlAsignacion(), ['instructor_id' => $instructor->id])->assertRedirect();
        $periodo = $this->grupo->periodosInstructor()->sole();
        $acceso = app(AutorizacionInstitucional::class);
        $acceso->exigirGrupoInstructor($cuenta, $this->institucion->id, $this->grupo);
        $this->get($this->url().'?instructores=asignados')->assertOk()->assertSee('Finalizar asignación')->assertSee('Elegir sustituto');
        $url = $this->urlPeriodo($periodo->id);
        $this->postJson($url, ['motivo_finalizacion' => '  '])->assertUnprocessable()->assertJsonValidationErrors('motivo_finalizacion');

        $this->travel(1)->hours();
        $this->post($url, ['motivo_finalizacion' => 'Cambio de disponibilidad'])->assertRedirect();
        $periodo->refresh();
        self::assertSame($this->admin->id, $periodo->finalizada_por);
        self::assertTrue($periodo->finalizada_at->eq(now()));
        self::assertSame('Cambio de disponibilidad', $periodo->motivo_finalizacion);
        self::assertFalse($this->grupo->instructores()->whereKey($instructor->id)->exists());
        $this->get($this->url().'?instructores=historial')->assertOk()->assertSee('Cambio de disponibilidad');
        try {
            $acceso->exigirGrupoInstructor($cuenta, $this->institucion->id, $this->grupo);
            self::fail('El período finalizado no debe conceder acceso.');
        } catch (AuthorizationException) {
            $this->assertDatabaseHas('bitacora', ['accion' => 'instructores.finalizar', 'registro_id' => $periodo->id]);
        }

        $this->post($this->urlAsignacion(), ['instructor_id' => $instructor->id])->assertRedirect();
        $nuevo = $this->grupo->periodosInstructor()->whereNull('finalizada_at')->sole();
        self::assertNotSame($periodo->id, $nuevo->id);
        self::assertTrue($periodo->finalizada_at->eq($nuevo->fecha_asignacion));
        $this->assertDatabaseCount('grupo_instructor', 2);
        $acceso->exigirGrupoInstructor($cuenta, $this->institucion->id, $this->grupo);
    }

    public function test_sustituye_atomicamente_y_conserva_sesion_realizada_y_asistencia(): void
    {
        $coordinador = $this->userWithRole('coordinador');
        $this->grant($coordinador, 'cursos.gestionar', role: 'coordinador');
        $saliente = $this->perfil($this->userWithRole('instructor'), 'Mentor saliente');
        $sustituto = $this->perfil($this->userWithRole('instructor'), 'Mentor sustituto', 'pendiente');
        $periodo = $this->periodoPrevio($saliente);
        $sesion = $this->record(Sesion::class, [
            'grupo_id' => $this->grupo->id, 'instructor_id' => $saliente->id, 'titulo' => 'Sesión realizada',
            'inicio_at' => now()->subHours(2), 'fin_at' => now()->subHour(), 'estado' => 'realizada',
        ]);
        $asistencia = $this->record(Asistencia::class, [
            'sesion_id' => $sesion->id, 'inscripcion_id' => $this->enrollment()->id,
            'estado' => 'presente', 'registrado_por' => $saliente->user_id, 'fecha_registro' => now()->subHour(),
        ])->fresh()->getAttributes();
        $datos = ['instructor_id' => $sustituto->id, 'motivo_finalizacion' => 'Cambio de mentor'];
        $url = $this->urlPeriodo($periodo->id, 'sustituir');
        $this->actingAs($coordinador)->postJson($url, $datos)->assertUnprocessable()->assertJsonValidationErrors('instructor_id');
        self::assertNull($periodo->fresh()->finalizada_at);
        $this->assertDatabaseCount('grupo_instructor', 1);
        $this->assertDatabaseCount('bitacora', 0);

        $sustituto->forceFill(['estado_validacion' => 'validado'])->save();
        $this->get($this->url().'?sustituir='.$periodo->id)->assertOk()->assertSee('Sustituir por Mentor sustituto');
        $this->post($url, $datos)->assertRedirect()->assertSessionHas('status', 'Instructor sustituido correctamente.');
        $nuevo = $this->grupo->periodosInstructor()->whereNull('finalizada_at')->sole();
        self::assertSame($sustituto->id, $nuevo->instructor_id);
        $evento = Bitacora::query()->where('accion', 'instructores.sustituir')->sole();
        self::assertSame($periodo->id, $evento->registro_id);
        self::assertSame($nuevo->id, $evento->detalles_json['periodo_sustituto_id']);
        self::assertSame($saliente->id, $sesion->fresh()->instructor->id);
        $this->assertDatabaseHas('asistencias', $asistencia);
    }

    public function test_bloquea_finalizacion_por_sesiones_pendientes_y_respeta_el_ambito(): void
    {
        $this->grant($this->admin, 'cursos.gestionar');
        $cuenta = $this->userWithRole('instructor');
        $instructor = $this->perfil($cuenta, 'Mentor con próxima sesión');
        $periodo = $this->periodoPrevio($instructor);
        $datos = ['motivo_finalizacion' => 'Cambio de disponibilidad'];
        $this->grant($cuenta, 'cursos.gestionar', role: 'instructor');
        $this->actingAs($cuenta)->post($this->urlPeriodo($periodo->id), $datos)->assertForbidden();
        $this->actingAs($this->admin)->post($this->urlPeriodo($periodo->id, grupo: $this->group($this->otraInstitucion)), $datos)->assertNotFound();
        $otro = $this->group();
        $otro->edicion->forceFill(['modalidad' => 'acompanada'])->save();
        $this->post($this->urlPeriodo($periodo->id, grupo: $otro), $datos)->assertNotFound();

        $sesion = $this->record(Sesion::class, [
            'grupo_id' => $this->grupo->id, 'titulo' => 'Sesión futura',
            'inicio_at' => now()->addHour(), 'fin_at' => now()->addHours(2),
        ]);
        $this->postJson($this->urlPeriodo($periodo->id), $datos)->assertUnprocessable()->assertJsonValidationErrors('motivo_finalizacion');
        $sesion->forceFill(['instructor_id' => $instructor->id])->save();
        $this->postJson($this->urlPeriodo($periodo->id), $datos)->assertUnprocessable()->assertJsonValidationErrors('motivo_finalizacion');
        self::assertNull($periodo->fresh()->finalizada_at);
        $this->assertDatabaseCount('bitacora', 0);
    }

    public function test_rechaza_cruce_de_periodos_y_la_base_impide_dos_periodos_abiertos(): void
    {
        $this->grant($this->admin, 'cursos.gestionar');
        $instructor = $this->perfil($this->userWithRole('instructor'), 'Mentor con período previo');
        $periodo = $this->periodoPrevio($instructor);
        try {
            $this->grupo->instructores()->attach($instructor->id);
            self::fail('La base debe rechazar dos períodos abiertos.');
        } catch (UniqueConstraintViolationException) {
            $this->assertDatabaseCount('grupo_instructor', 1);
        }
        $periodo->forceFill(['finalizada_at' => now()->addHour()])->save();
        $this->actingAs($this->admin)->postJson($this->urlAsignacion(), ['instructor_id' => $instructor->id])
            ->assertUnprocessable()->assertJsonPath('errors.instructor_id.0', 'La nueva asignación se superpone con un período anterior.');
        $this->assertDatabaseCount('grupo_instructor', 1);
        $this->assertDatabaseCount('bitacora', 0);
    }

    private function perfil(User $user, string $nombre, string $estado = 'validado'): Instructor
    {
        $user->update(['name' => $nombre]);

        return $this->record(Instructor::class, [
            'user_id' => $user->id, 'especialidad' => 'Formación virtual', 'estado_validacion' => $estado,
        ]);
    }

    private function periodoPrevio(Instructor $instructor): GrupoInstructor
    {
        return $this->record(GrupoInstructor::class, [
            'grupo_id' => $this->grupo->id, 'instructor_id' => $instructor->id, 'fecha_asignacion' => now()->subDay(),
        ]);
    }

    private function url(?Grupo $grupo = null): string
    {
        return route('gestion.grupos.show', [$this->institucion->id, ($grupo ?? $this->grupo)->id]);
    }

    private function urlAsignacion(?Grupo $grupo = null): string
    {
        return route('gestion.grupos.instructores.store', [$this->institucion->id, ($grupo ?? $this->grupo)->id]);
    }

    private function urlPeriodo(int $periodo, string $accion = 'finalizar', ?Grupo $grupo = null): string
    {
        return route('gestion.grupos.instructores.'.$accion, [$this->institucion->id, ($grupo ?? $this->grupo)->id, $periodo]);
    }
}
