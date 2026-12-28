<?php

namespace Tests\Feature;

use App\Models\Actividad;
use App\Models\ActividadVersion;
use App\Models\Asistencia;
use App\Models\Bitacora;
use App\Models\CategoriaCurso;
use App\Models\Curso;
use App\Models\Edicion;
use App\Models\Entrega;
use App\Models\Evaluacion;
use App\Models\Grupo;
use App\Models\Inscripcion;
use App\Models\Institucion;
use App\Models\ModuloCurso;
use App\Models\Pago;
use App\Models\Permiso;
use App\Models\Requisito;
use App\Models\Rol;
use App\Models\Sesion;
use App\Models\User;
use App\Models\UsuarioRol;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Support\InscripcionPublicaTestCase;

final class AcreditacionInternaInscripcionTest extends InscripcionPublicaTestCase
{
    private User $gestor;

    protected function setUp(): void
    {
        parent::setUp();
        config(['operacion.requisitos_documentales' => false]);
        $this->gestor = $this->personal('coordinador', true);
    }

    public function test_ta06_curso_completo_reconoce_versiones_fijadas_y_su_titular_sin_constancia(): void
    {
        $origen = $this->origen($this->institucion, 'Excel básico');
        $final = $this->version($origen, 1);
        $otraUnidad = $this->version($origen, 2);
        $inscripcion = $this->inscripcionPrevia($this->usuario, $origen);
        $this->aprobar($inscripcion, $final);
        $this->aprobar($this->inscripcionPrevia($this->nuevoParticipante(), $origen), $otraUnidad);

        $this->actingAs($this->gestor)->get($this->gestion($this->curso))->assertOk()->assertSee('Excel básico');
        $this->configurar($this->curso, $origen)->assertRedirect()->assertSessionHasNoErrors();
        $requisito = Requisito::sole();
        $this->assertEqualsCanonicalizing([$final->id, $otraUnidad->id], $requisito->internos()->sole()->versiones()->get()->modelKeys());
        $this->actingAs($this->usuario)->get('/cursos/'.$this->curso->id)->assertOk()
            ->assertSee('Acreditación interna de Excel básico')->assertSee('Todavía no cumples este requisito.');
        $this->post($this->destino(), ['confirmacion' => '1'])->assertRedirect()->assertSessionHasErrors('requisitos');

        $revisionNueva = $this->nuevaRevision($otraUnidad->actividad);
        $this->aprobar($inscripcion, $revisionNueva);
        $this->post($this->destino(), ['confirmacion' => '1'])->assertRedirect()->assertSessionHasErrors('requisitos');
        $this->aprobar($inscripcion, $otraUnidad);
        $this->get('/cursos/'.$this->curso->id)->assertOk()->assertSee('Cumples este requisito.')->assertDontSee('Instrucciones privadas');
        $this->post($this->destino(), ['confirmacion' => '1'])->assertRedirect('/mis-cursos');
        $this->assertDatabaseCount('constancias', 0);
        $this->assertDatabaseCount('participante_requisito', 0);
        $evento = Bitacora::where('accion', 'inscripciones.crear')->sole();
        $this->assertSame($inscripcion->id, $evento->detalles_json['acreditaciones_internas'][0]['inscripcion_origen_id']);
        $this->assertEqualsCanonicalizing([$final->id, $otraUnidad->id], $evento->detalles_json['acreditaciones_internas'][0]['actividad_version_ids']);
    }

    public function test_un_modulo_cuenta_solo_con_final_y_actividades_obligatorias_versionadas(): void
    {
        $origen = $this->origen($this->institucion, 'Fundamentos');
        $origen->edicion->forceFill(['modalidad' => 'acompanada', 'asistencia_minima' => 80])->save();
        $final = $this->version($origen, 1);
        $practica = $this->version($origen, 1, 'practica');
        $this->version($origen, 2);
        $inscripcion = $this->inscripcionPrevia($this->usuario, $origen);
        $this->aprobar($inscripcion, $final);
        $historica = $this->aprobar($inscripcion, $practica, false);

        $this->configurar($this->curso, $origen, $final->actividad->modulo_id)->assertRedirect()->assertSessionHasNoErrors();
        $this->actingAs($this->usuario)->post($this->destino(), ['confirmacion' => '1'])
            ->assertRedirect()->assertSessionHasErrors('requisitos');
        $this->assertNull($historica->fresh()->actividad_version_id);
        $this->aprobar($inscripcion, $practica);
        $this->post($this->destino(), ['confirmacion' => '1'])->assertRedirect('/mis-cursos');
    }

    public function test_un_curso_acompanado_exige_la_asistencia_de_su_edicion(): void
    {
        $origen = $this->origen($this->institucion, 'Curso acompañado previo');
        $origen->edicion->forceFill(['modalidad' => 'acompanada', 'asistencia_minima' => 80])->save();
        $inscripcion = $this->inscripcionPrevia($this->usuario, $origen);
        $this->aprobar($inscripcion, $this->version($origen, 1));
        $this->configurar($this->curso, $origen)->assertRedirect()->assertSessionHasNoErrors();
        $sesion = $this->record(Sesion::class, ['grupo_id' => $origen->id, 'titulo' => 'Sesión realizada',
            'inicio_at' => now()->subDays(3), 'fin_at' => now()->subDays(3)->addHour(), 'estado' => 'realizada']);

        $this->actingAs($this->usuario)->post($this->destino(), ['confirmacion' => '1'])
            ->assertRedirect()->assertSessionHasErrors('requisitos');
        $this->record(Asistencia::class, ['sesion_id' => $sesion->id, 'inscripcion_id' => $inscripcion->id,
            'estado' => 'presente', 'fecha_registro' => now()->subDays(3)->addHour(), 'registrado_por' => $this->gestor->id]);
        $this->post($this->destino(), ['confirmacion' => '1'])->assertRedirect('/mis-cursos');
    }

    public function test_configuracion_rechaza_ciclos_referencias_ajenas_y_revisiones_no_publicadas(): void
    {
        $origen = $this->origen($this->institucion, 'Curso previo');
        $tercero = $this->origen($this->institucion, 'Otro curso previo');
        $ajena = $this->record(Institucion::class, ['nombre' => 'Otra institución', 'slug' => 'ajena', 'estado' => 'activa']);
        $grupoAjeno = $this->origen($ajena, 'Curso ajeno');
        $moduloAjeno = $this->version($grupoAjeno, 1)->actividad->modulo_id;
        $this->version($this->grupo, 1);
        $this->version($tercero, 1);
        $this->configurar($this->curso, $grupoAjeno)->assertUnprocessable()->assertJsonValidationErrors('grupo_origen_id');
        $this->configurar($this->curso, $this->grupo)->assertUnprocessable()->assertJsonValidationErrors('grupo_origen_id');
        $this->configurar($this->curso, $origen, $moduloAjeno)->assertUnprocessable()->assertJsonValidationErrors('modulo_origen_id');
        $this->version($origen, 1, publicada: false);
        $this->configurar($this->curso, $origen)->assertUnprocessable()->assertJsonValidationErrors('grupo_origen_id');
        $this->assertDatabaseCount('requisitos', 0);

        $this->nuevaRevision(Actividad::where('grupo_id', $origen->id)->sole());
        $this->configurar($this->curso, $origen)->assertRedirect();
        $this->configurar($origen->edicion->curso, $tercero)->assertRedirect();
        $this->configurar($tercero->edicion->curso, $this->grupo)->assertUnprocessable()->assertJsonValidationErrors('grupo_origen_id');
        $this->assertDatabaseCount('requisitos_internos', 2);
        $this->assertDatabaseCount('requisito_interno_versiones', 2);
    }

    public function test_la_confirmacion_por_pago_vuelve_a_comprobar_la_acreditacion(): void
    {
        config(['operacion.pagos_simulados' => true]);
        $this->edicion->forceFill(['precio' => '180.00'])->save();
        $origen = $this->origen($this->institucion, 'Curso con asistencia');
        $origen->edicion->forceFill(['modalidad' => 'acompanada', 'asistencia_minima' => 80])->save();
        $inscripcion = $this->inscripcionPrevia($this->usuario, $origen);
        $this->aprobar($inscripcion, $this->version($origen, 1));
        $sesion = $this->record(Sesion::class, ['grupo_id' => $origen->id, 'titulo' => 'Sesión realizada',
            'inicio_at' => now()->subDays(3), 'fin_at' => now()->subDays(3)->addHour(), 'estado' => 'realizada']);
        $asistencia = $this->record(Asistencia::class, ['sesion_id' => $sesion->id, 'inscripcion_id' => $inscripcion->id,
            'estado' => 'presente', 'fecha_registro' => now()->subDays(3)->addHour(), 'registrado_por' => $this->gestor->id]);
        DB::table('rol_permiso')->insert([
            'rol_id' => Rol::where('clave', 'coordinador')->sole()->id,
            'permiso_id' => Permiso::where('clave', 'pagos.verificar')->sole()->id,
        ]);
        $this->configurar($this->curso, $origen)->assertRedirect()->assertSessionHasNoErrors();
        $this->actingAs($this->usuario)->post(str_replace('/inscripcion', '/reserva-pago', $this->destino()), ['confirmacion' => '1'])
            ->assertRedirect()->assertSessionHasNoErrors();
        $reserva = $this->grupo->inscripciones()->sole();
        $this->post(route('pagos.simulados.registrar', $reserva), ['referencia' => Str::uuid()->toString(), 'confirmacion' => '1'])
            ->assertRedirect()->assertSessionHasNoErrors();
        $pago = Pago::sole();
        $ruta = route('gestion.pagos-simulados.revisar', [$this->institucion, $pago]);
        $decision = ['decision' => 'aprobar', 'motivo' => 'Comprobación del pago', 'confirmacion' => '1'];

        $asistencia->forceFill(['estado' => 'ausente'])->save();
        $this->actingAs($this->gestor)->post($ruta, $decision)->assertSessionHasErrors('requisitos');
        $this->assertSame('pendiente', $pago->fresh()->estado);
        $this->assertSame('pendiente_pago', $reserva->fresh()->estado);
        $asistencia->forceFill(['estado' => 'presente'])->save();
        $this->post($ruta, $decision)->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame('confirmada', $reserva->fresh()->estado);
        $this->assertSame($inscripcion->id, Bitacora::where('accion', 'inscripciones.confirmar')->sole()
            ->detalles_json['acreditaciones_internas'][0]['inscripcion_origen_id']);
    }

    public function test_protege_requisitos_compartidos_cursos_con_historial_y_permisos(): void
    {
        $origen = $this->origen($this->institucion, 'Curso previo');
        $otro = $this->origen($this->institucion, 'Curso con requisito compartido');
        $version = $this->version($origen, 1);
        $this->actingAs($this->usuario)->postJson($this->gestion($this->curso), $this->datos($origen))->assertForbidden();
        $this->actingAs($this->personal('administrador', false))->postJson($this->gestion($this->curso), $this->datos($origen))->assertForbidden();
        $this->configurar($this->curso, $origen)->assertRedirect();
        $requisito = Requisito::sole();
        DB::table('curso_requisito')->insert(['requisito_id' => $requisito->id, 'curso_id' => $otro->edicion->curso_id, 'obligatorio' => true]);
        $this->inscripcionPrevia($this->usuario, $otro);
        $this->configurar($otro->edicion->curso, $origen)->assertUnprocessable()->assertJsonValidationErrors('requisito');
        $this->actingAs($this->gestor)->postJson($this->gestion($this->curso), $this->datos($origen) + ['requisito_id' => $requisito->id])
            ->assertUnprocessable()->assertJsonValidationErrors('requisito_id');
        $this->assertDatabaseCount('requisitos_internos', 1);
        $this->assertDatabaseHas('requisito_interno_versiones', ['requisito_interno_id' => $requisito->internos()->sole()->id, 'actividad_version_id' => $version->id]);
        $this->assertDatabaseCount('curso_requisito', 2);
        $this->actingAs($this->gestor)->postJson($this->rutaAlternativas($requisito), [
            'grupo_origen_id' => $origen->id, 'motivo' => 'Comprobar que un criterio compartido permanece protegido.',
        ])->assertUnprocessable()->assertJsonValidationErrors('requisito');
    }

    public function test_ampliar_tras_la_primera_inscripcion_acepta_cualquier_grupo_sin_combinar_entregas(): void
    {
        $grupoA = $this->origen($this->institucion, 'Excel básico');
        $grupoB = $this->record(Grupo::class, ['edicion_id' => $grupoA->edicion_id, 'codigo' => 'GRUPO-B', 'estado' => 'inactiva']);
        $finalA1 = $this->version($grupoA, 1);
        $finalA2 = $this->version($grupoA, 2);
        $finalB1 = $this->version($grupoB, 1);
        $finalB2 = $this->version($grupoB, 2);
        $inscripcionA = $this->inscripcionPrevia($this->usuario, $grupoA);
        $inscripcionB = $this->inscripcionPrevia($this->usuario, $grupoB);
        $this->aprobar($inscripcionA, $finalA1);
        $this->aprobar($inscripcionB, $finalB2);
        $titularPrimero = $this->nuevoParticipante();
        $previa = $this->inscripcionPrevia($titularPrimero, $grupoA);
        $this->aprobar($previa, $finalA1);
        $this->aprobar($previa, $finalA2);
        $this->configurar($this->curso, $grupoA)->assertRedirect()->assertSessionHasNoErrors();
        $requisito = Requisito::sole();
        $primera = $requisito->internos()->sole();
        $this->actingAs($titularPrimero)->post($this->destino(), ['confirmacion' => '1'])->assertRedirect('/mis-cursos');

        $datos = ['grupo_origen_id' => $grupoB->id, 'motivo' => 'Mismo programa cursado en el grupo B'];
        $this->postJson($this->rutaAlternativas($requisito), $datos)->assertForbidden();
        $this->actingAs($this->gestor)->postJson($this->rutaAlternativas($requisito), $datos)->assertRedirect()->assertSessionHasNoErrors();
        $this->postJson($this->rutaAlternativas($requisito), $datos)->assertUnprocessable()->assertJsonValidationErrors('grupo_origen_id');
        $alternativa = $requisito->internos()->where('grupo_origen_id', $grupoB->id)->sole();
        $this->assertEqualsCanonicalizing([$finalA1->id, $finalA2->id], $primera->versiones()->get()->modelKeys());
        $this->assertSame($alternativa->id, Bitacora::where('accion', 'requisitos.agregar_alternativa')->sole()->detalles_json['alternativa_id']);
        $this->get($this->gestion($this->curso))->assertOk()->assertSee('Añadir alternativa de acreditación');
        $this->actingAs($this->usuario)->get('/cursos/'.$this->curso->id)->assertOk()
            ->assertSee('Basta con cumplir una')->assertSee('Grupo PREVIO')->assertSee('Grupo GRUPO-B')
            ->assertSee('Todavía no cumples este requisito.');

        // Cada grupo aporta un módulo diferente. La suma de los dos historiales no debe acreditar ninguno.
        $this->post($this->destino(), ['confirmacion' => '1'])->assertSessionHasErrors('requisitos');
        $this->aprobar($inscripcionB, $finalB1);
        $this->post($this->destino(), ['confirmacion' => '1'])->assertRedirect('/mis-cursos');
        $constanciaDecision = Bitacora::where('accion', 'inscripciones.crear')->where('usuario_id', $this->usuario->id)->sole()
            ->detalles_json['acreditaciones_internas'][0];
        $this->assertSame($inscripcionB->id, $constanciaDecision['inscripcion_origen_id']);
        $this->assertSame($alternativa->id, $constanciaDecision['alternativa_id']);
        $this->assertEqualsCanonicalizing([$finalB1->id, $finalB2->id], $constanciaDecision['actividad_version_ids']);
    }

    public function test_revisiones_anteriores_solo_cuentan_si_se_autorizan_y_conservan_la_revision_original(): void
    {
        $origen = $this->origen($this->institucion, 'Curso con revisiones');
        $anterior = $this->version($origen, 1);
        $actual = $this->nuevaRevision($anterior->actividad);
        $borrador = $this->nuevaRevision($anterior->actividad, false);
        $ajena = $this->version($this->origen($this->institucion, 'Otro plan'), 1);
        $inscripcion = $this->inscripcionPrevia($this->usuario, $origen);
        $this->aprobar($inscripcion, $anterior);
        $titularPrimero = $this->nuevoParticipante();
        $this->aprobar($this->inscripcionPrevia($titularPrimero, $origen), $actual);
        $this->configurar($this->curso, $origen)->assertRedirect()->assertSessionHasNoErrors();
        $requisito = Requisito::sole();
        $alternativa = $requisito->internos()->sole();
        $this->actingAs($titularPrimero)->post($this->destino(), ['confirmacion' => '1'])->assertRedirect('/mis-cursos');
        $this->actingAs($this->usuario)->post($this->destino(), ['confirmacion' => '1'])->assertSessionHasErrors('requisitos');

        $ruta = route('gestion.requisitos.alternativas.versiones', [$this->institucion, $this->curso, $requisito, $alternativa]);
        $motivo = ['motivo' => 'La revisión anterior acredita los mismos resultados de aprendizaje'];
        $this->actingAs($this->gestor)->postJson($ruta, $motivo + ['actividad_version_ids' => [$anterior->id, $borrador->id, $ajena->id]])
            ->assertUnprocessable()->assertJsonValidationErrors('actividad_version_ids');
        $this->assertSame([$actual->id], $alternativa->versiones()->get()->modelKeys());
        $this->postJson($ruta, $motivo + ['actividad_version_ids' => [$anterior->id]])->assertRedirect()->assertSessionHasNoErrors();
        $this->postJson($ruta, $motivo + ['actividad_version_ids' => [$anterior->id]])->assertRedirect();
        $this->assertEqualsCanonicalizing([$anterior->id, $actual->id], $alternativa->versiones()->get()->modelKeys());
        $this->assertSame([$anterior->id], Bitacora::where('accion', 'requisitos.autorizar_revisiones')->sole()->detalles_json['versiones']);
        $this->actingAs($this->usuario)->post($this->destino(), ['confirmacion' => '1'])->assertRedirect('/mis-cursos');
        $this->assertSame([$anterior->id], Bitacora::where('accion', 'inscripciones.crear')->where('usuario_id', $this->usuario->id)
            ->sole()->detalles_json['acreditaciones_internas'][0]['actividad_version_ids']);
    }

    public function test_una_inscripcion_cancelada_no_cumple_una_alternativa(): void
    {
        $origen = $this->origen($this->institucion, 'Historial de inscripción');
        $version = $this->version($origen, 1);
        $inscripcion = $this->inscripcionPrevia($this->usuario, $origen);
        $this->aprobar($inscripcion, $version);
        $inscripcion->forceFill(['estado' => 'cancelada', 'fecha_cancelacion' => now()])->save();
        $this->configurar($this->curso, $origen)->assertRedirect()->assertSessionHasNoErrors();
        $this->actingAs($this->usuario)->post($this->destino(), ['confirmacion' => '1'])->assertSessionHasErrors('requisitos');
        $this->assertSame(0, $this->grupo->inscripciones()->count());
    }

    private function rutaAlternativas(Requisito $requisito): string
    {
        return route('gestion.requisitos.alternativas.agregar', [$this->institucion, $this->curso, $requisito]);
    }

    private function personal(string $rol, bool $permiso): User
    {
        $usuario = User::factory()->create(['estado_cuenta' => 'activa']);
        $rol = $this->record(Rol::class, ['clave' => $rol, 'nombre' => ucfirst($rol)]);
        if ($permiso) {
            $permisoOferta = Permiso::where('clave', 'cursos.gestionar')->first()
                ?? $this->record(Permiso::class, ['clave' => 'cursos.gestionar', 'descripcion' => 'Permiso de prueba']);
            DB::table('rol_permiso')->insert(['rol_id' => $rol->id, 'permiso_id' => $permisoOferta->id]);
        }
        $this->record(UsuarioRol::class, ['rol_id' => $rol->id, 'user_id' => $usuario->id, 'institucion_id' => $this->institucion->id]);

        return $usuario;
    }

    private function origen(Institucion $institucion, string $titulo): Grupo
    {
        $categoria = $institucion->is($this->institucion) ? $this->categoria : $this->record(CategoriaCurso::class, [
            'institucion_id' => $institucion->id, 'nombre' => 'Otra categoría', 'slug' => 'otra-categoria',
        ]);
        $curso = $this->record(Curso::class, ['categoria_id' => $categoria->id, 'titulo' => $titulo, 'descripcion' => 'Descripción', 'estado' => 'publicado']);
        $edicion = $this->record(Edicion::class, ['curso_id' => $curso->id, 'clave' => 'PREVIA',
            'fecha_inicio' => now()->subWeeks(2), 'fecha_fin' => today()->subDay(), 'calificacion_minima' => 70, 'modalidad' => 'autogestionado', 'estado' => 'inactiva']);

        return $this->record(Grupo::class, ['edicion_id' => $edicion->id, 'codigo' => 'PREVIO', 'cupo_maximo' => 12, 'estado' => 'inactiva']);
    }

    private function version(Grupo $grupo, int $orden, string $tipo = 'final', bool $publicada = true): ActividadVersion
    {
        $modulo = $grupo->edicion->curso->modulos()->where('orden', $orden)->first() ?? $this->record(ModuloCurso::class, [
            'curso_id' => $grupo->edicion->curso_id, 'titulo' => 'Módulo '.$orden, 'orden' => $orden, 'obligatorio' => true,
        ]);
        $actividad = $this->record(Actividad::class, ['grupo_id' => $grupo->id, 'modulo_id' => $modulo->id,
            'titulo' => $tipo, 'tipo' => $tipo, 'estado' => 'publicada']);

        return $this->nuevaRevision($actividad, $publicada);
    }

    private function nuevaRevision(Actividad $actividad, bool $publicada = true): ActividadVersion
    {
        return $this->record(ActividadVersion::class, ['actividad_id' => $actividad->id, 'titulo' => $actividad->titulo,
            'instrucciones' => 'Instrucciones privadas', 'formato' => 'texto', 'obligatoria' => true, 'puntaje_maximo' => 100,
            'ponderacion' => 0, 'intentos_maximos' => 3, 'minutos' => 30, 'publicada_at' => $publicada ? now()->subDays(5) : null]);
    }

    private function inscripcionPrevia(User $persona, Grupo $grupo): Inscripcion
    {
        return $this->record(Inscripcion::class, ['participante_id' => $persona->participante->id, 'grupo_id' => $grupo->id,
            'estado' => 'confirmada', 'fecha_inscripcion' => now()->subWeeks(2), 'acceso_inicia_at' => now()->subDays(13),
            'acceso_vence_at' => now()->subDay(), 'precio_acordado' => '0.00']);
    }

    private function aprobar(Inscripcion $inscripcion, ActividadVersion $version, bool $versionada = true): Entrega
    {
        $entrega = $this->record(Entrega::class, ['inscripcion_id' => $inscripcion->id, 'actividad_id' => $version->actividad_id,
            'actividad_version_id' => $versionada ? $version->id : null, 'estado' => 'enviada', 'fecha_entrega' => now()->subDays(2),
            'numero_intento' => 1 + $inscripcion->entregas()->where('actividad_id', $version->actividad_id)->count()]);
        $this->record(Evaluacion::class, ['entrega_id' => $entrega->id, 'calificado_por' => $this->gestor->id,
            'tipo_calificacion' => 'manual', 'calificacion' => 90, 'fecha_evaluacion' => now()->subDay()]);

        return $entrega;
    }

    private function gestion(Curso $curso): string
    {
        return route('gestion.requisitos.agregar', [$this->institucion, $curso]);
    }

    private function datos(Grupo $origen, ?int $modulo = null): array
    {
        return ['nombre' => 'Formación previa', 'descripcion' => 'Completa la formación previa correspondiente.',
            'obligatorio' => '1', 'requiere_documento' => '0', 'grupo_origen_id' => $origen->id, 'modulo_origen_id' => $modulo];
    }

    private function configurar(Curso $curso, Grupo $origen, ?int $modulo = null)
    {
        return $this->actingAs($this->gestor)->postJson($this->gestion($curso), $this->datos($origen, $modulo));
    }
}
