<?php

namespace Tests\Feature;

use App\Models\Bitacora;
use App\Models\GrupoInstructor;
use App\Models\Instructor;
use App\Models\ModuloCurso;
use App\Models\User;
use App\Notifications\AvisoAcademico;
use App\Services\ActividadesAcademicas;
use App\Services\ConstanciaService;
use App\Services\ContenidoCursoService;
use App\Services\EvaluacionService;
use App\Services\SesionVirtualService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Tests\Support\ServiceTestCase;

final class AvisosAuditoriaAcademicaTest extends ServiceTestCase
{
    private function evento(string $accion, Model $registro, ?User $actor = null): array
    {
        $evento = Bitacora::where('accion', $accion)->sole();
        self::assertSame(($actor ?? $this->admin)->id, $evento->usuario_id);
        self::assertSame($this->institucion->id, $evento->institucion_id);
        self::assertSame($registro->getTable(), $evento->entidad);
        self::assertSame($registro->id, $evento->registro_id);
        self::assertTrue($evento->fecha_accion->eq(now()));

        return $evento->detalles_json;
    }

    private function mensajes(int $inscripcion, array $mensajes): void
    {
        $this->assertDatabaseCount('notifications', count($mensajes));
        $avisos = $this->participante->usuario->notifications()->get();
        self::assertEqualsCanonicalizing($mensajes, $avisos->pluck('data.mensaje')->all());
        foreach ($avisos as $aviso) {
            self::assertSame(AvisoAcademico::class, $aviso->type);
            self::assertSame(['mensaje' => $aviso->data['mensaje'], 'inscripcion' => $inscripcion], $aviso->data);
        }
    }

    public function test_grupo_excluye_otras_inscripciones_y_cuentas_inactivas(): void
    {
        $inscripcion = $this->enrollment();
        $segunda = $this->enrollment([], $this->participant());
        $this->enrollment(['estado' => 'cancelada', 'fecha_cancelacion' => now()], $this->participant());
        $this->enrollment(['estado' => 'pendiente_pago', 'fecha_inscripcion' => null], $this->participant());
        $inactiva = $this->participant();
        $inactiva->usuario->forceFill(['estado_cuenta' => 'inactiva'])->save();
        $this->enrollment([], $inactiva);
        $this->enrollment([], $this->participant(), $this->group());
        $this->enrollment([], $this->participant($this->otraInstitucion), $this->group($this->otraInstitucion));

        AvisoAcademico::avisarGrupo($this->grupo, 'Actividad publicada');
        $this->assertDatabaseCount('notifications', 2);
        foreach ([$inscripcion, $segunda] as $propia) {
            self::assertSame(['mensaje' => 'Actividad publicada', 'inscripcion' => $propia->id],
                $propia->participante->usuario->notifications()->sole()->data);
        }
    }

    public function test_bandeja_y_lectura_se_limitan_al_titular_y_tipo_academico(): void
    {
        $propia = $this->enrollment();
        $ajena = $this->enrollment([], $this->participant());
        AvisoAcademico::avisar($propia, 'Aviso propio');
        AvisoAcademico::avisar($ajena, 'Aviso ajeno');
        $usuario = $this->participante->usuario;
        $aviso = $usuario->notifications()->sole();
        $otro = $ajena->participante->usuario->notifications()->sole();
        $distinto = $usuario->notifications()->create([
            'id' => (string) \Illuminate\Support\Str::uuid(), 'type' => 'otro',
            'data' => ['mensaje' => 'Otro tipo', 'inscripcion' => $propia->id],
        ]);

        $url = route('avisos.index');
        $this->getJson($url)->assertUnauthorized();
        $this->postJson(route('avisos.leer', $aviso->id))->assertUnauthorized();
        $this->actingAs($usuario)->get($url)->assertOk()->assertSee('Aviso propio')
            ->assertSee(route('aula.actividades', $propia->id))->assertDontSee('Aviso ajeno')->assertDontSee('Otro tipo');
        foreach ([$otro, $distinto] as $excluido) {
            $this->post(route('avisos.leer', $excluido->id))->assertNotFound();
            self::assertNull($excluido->fresh()->read_at);
        }
        $this->post(route('avisos.leer', $aviso->id))->assertRedirect($url);
        $lectura = now();
        $this->travel(1)->minutes();
        $this->post(route('avisos.leer', $aviso->id))->assertRedirect($url);
        self::assertTrue($aviso->fresh()->read_at->eq($lectura));
        $this->get($url)->assertOk()->assertDontSee('Marcar como leído');
    }

    public function test_calificar_con_retroalimentacion_es_privado_y_reintentar_no_duplica(): void
    {
        $this->grant($this->admin, 'evaluaciones.calificar');
        $entrega = $this->submission(null, $this->activity(['configuracion_json' => ['formato' => 'texto']]));
        $servicio = $this->app->make(EvaluacionService::class);
        $args = [$this->admin, $this->institucion->id, $entrega->id, '85.25', 'Comentario reservado'];
        $nota = $servicio->registrar(...$args);
        self::assertSame('Comentario reservado', $nota->fresh()->retroalimentacion);
        self::assertSame($nota->id, $servicio->registrar(...$args)->id);
        $this->rejects(fn () => $servicio->registrar($this->admin, $this->institucion->id, $entrega->id, '90'),
            ValidationException::class, 'evaluacion');
        self::assertSame(['calificacion' => '85.25'], $this->evento('evaluaciones.registrar', $nota));
        $this->mensajes($entrega->inscripcion_id, ['Se publicó una calificación y puedes consultar el resultado de tu entrega.']);
    }

    public function test_calificacion_rechazada_por_permiso_o_institucion_no_genera_eventos(): void
    {
        $this->grant($this->admin, 'evaluaciones.calificar');
        $servicio = $this->app->make(EvaluacionService::class);
        $local = $this->submission();
        $grupo = $this->group($this->otraInstitucion);
        $otra = $this->submission($this->enrollment([], $this->participant($this->otraInstitucion), $grupo), $this->activity([], $grupo));
        $this->rejects(fn () => $servicio->registrar($this->participante->usuario, $this->institucion->id, $local->id, '80'),
            AuthorizationException::class);
        $this->rejects(fn () => $servicio->registrar($this->admin, $this->institucion->id, $otra->id, '80'),
            ModelNotFoundException::class);
        $this->assertDatabaseCount('evaluaciones', 0);
        $this->assertDatabaseCount('notifications', 0);
        self::assertFalse(Bitacora::where('accion', 'evaluaciones.registrar')->exists());
    }

    public function test_calificacion_sin_version_ni_formato_solo_se_audita(): void
    {
        $this->grant($this->admin, 'evaluaciones.calificar');
        $entrega = $this->submission();
        $nota = $this->app->make(EvaluacionService::class)->registrar($this->admin, $this->institucion->id, $entrega->id, '75');
        self::assertSame(['calificacion' => '75.00'], $this->evento('evaluaciones.registrar', $nota));
        $this->assertDatabaseCount('notifications', 0);
    }

    public function test_revertir_la_calificacion_revierte_aviso_y_bitacora(): void
    {
        $this->grant($this->admin, 'evaluaciones.calificar');
        $entrega = $this->submission(null, $this->activity(['configuracion_json' => ['formato' => 'texto']]));
        DB::beginTransaction();
        try {
            $nota = $this->app->make(EvaluacionService::class)->registrar($this->admin, $this->institucion->id, $entrega->id, '75');
            $this->evento('evaluaciones.registrar', $nota);
            $this->assertDatabaseCount('notifications', 1);
        } finally {
            DB::rollBack();
        }
        $this->assertDatabaseCount('evaluaciones', 0);
        $this->assertDatabaseCount('notifications', 0);
        self::assertFalse(Bitacora::where('accion', 'evaluaciones.registrar')->exists());
    }

    public function test_material_conserva_el_enlace_sin_copiar_parametros_ni_fragmento_en_bitacora(): void
    {
        $this->grant($this->admin, 'cursos.gestionar');
        $curso = $this->grupo->edicion->curso_id;
        $modulo = $this->record(ModuloCurso::class, [
            'curso_id' => $curso, 'titulo' => 'Unidad', 'orden' => 1, 'obligatorio' => true,
        ]);
        // Marcadores inocuos para detectar qué partes del enlace se guardan.
        $url = 'https://example.org/lectura?pagina=dos#seccion';
        $material = $this->app->make(ContenidoCursoService::class)->guardarMaterial(
            $this->admin, $this->institucion->id, $curso, $modulo->id, null,
            ['titulo' => 'Lectura', 'orden' => 1, 'tipo' => 'enlace', 'url_externa' => $url]
        );
        $detalle = $this->evento('contenido.material.guardar', $material);
        self::assertSame($url, $material->fresh()->url_externa);
        self::assertSame($curso, $detalle['curso_id']);
        self::assertSame($modulo->id, $detalle['modulo_id']);
        self::assertTrue($detalle['enlace_modificado']);
        self::assertEqualsCanonicalizing(['titulo', 'orden', 'tipo', 'url_externa'], $detalle['campos_modificados']);
        self::assertSame(['curso_id', 'modulo_id', 'campos_modificados', 'enlace_modificado'], array_keys($detalle));
        $this->assertDatabaseCount('notifications', 0);
    }

    public function test_editar_material_y_modulo_omite_datos_privados_anteriores_y_nuevos(): void
    {
        $this->grant($this->admin, 'cursos.gestionar');
        $servicio = $this->app->make(ContenidoCursoService::class);
        $curso = $this->grupo->edicion->curso_id;
        $args = [$this->admin, $this->institucion->id, $curso];
        $guardarModulo = fn ($id, $marca) => $servicio->guardarModulo(...[...$args, $id, [
            'titulo' => 'Unidad', 'orden' => 1, 'obligatorio' => true, 'descripcion' => $marca,
        ]]);
        $modulo = $guardarModulo(null, 'marca-anterior');
        $guardarModulo($modulo->id, 'marca-nueva');
        $guardar = fn ($id, $url, $titulo) => $servicio->guardarMaterial(...[...$args, $modulo->id, $id, [
            'titulo' => $titulo, 'orden' => 1, 'tipo' => 'enlace', 'url_externa' => $url,
        ]]);
        $material = $guardar(null, 'https://example.org/uno?firma=marca-anterior#fragmento', 'Lectura');
        $original = Bitacora::where('accion', 'contenido.material.guardar')->sole();
        $url = 'https://example.org/dos?firma=marca-nueva#fragmento';
        $guardar($material->id, $url, 'Lectura');
        $guardar($material->id, $url, 'Título reservado');
        self::assertSame($url, $material->fresh()->url_externa);
        self::assertSame($original->getRawOriginal(), $original->fresh()->getRawOriginal());
        $eventos = Bitacora::where('accion', 'contenido.material.guardar')->orderBy('id')->get();
        self::assertCount(3, $eventos);
        self::assertSame(['url_externa'], $eventos[1]->detalles_json['campos_modificados']);
        self::assertTrue($eventos[1]->detalles_json['enlace_modificado']);
        self::assertSame(['titulo'], $eventos[2]->detalles_json['campos_modificados']);
        self::assertFalse($eventos[2]->detalles_json['enlace_modificado']);
        $detalles = Bitacora::where('accion', 'like', 'contenido.%')->get()->pluck('detalles_json');
        self::assertCount(5, $detalles);
        self::assertDoesNotMatchRegularExpression('/example\.org|firma=|marca-anterior|marca-nueva|fragmento|reservado/', $detalles->toJson());
    }

    private function prepararSesion(): array
    {
        $this->grant($this->admin, 'cursos.gestionar');
        $this->grupo->forceFill(['estado' => 'abierta'])->save();
        $this->grupo->edicion->forceFill(['modalidad' => 'acompanada'])->save();
        $inscripcion = $this->enrollment();
        $perfil = $this->record(Instructor::class, [
            'user_id' => $this->userWithRole('instructor')->id, 'estado_validacion' => 'validado', 'especialidad' => 'Mentoría',
        ]);
        $this->record(GrupoInstructor::class, [
            'grupo_id' => $this->grupo->id, 'instructor_id' => $perfil->id, 'fecha_asignacion' => now()->subDay(),
        ]);
        $servicio = $this->app->make(SesionVirtualService::class);
        $cambiar = fn ($id, $accion, $datos) => $servicio->cambiar($this->admin, $this->institucion->id, $this->grupo->id, $id, $accion, $datos);
        $datos = [
            'titulo' => 'Tutoría', 'instructor_id' => $perfil->id, 'enlace_virtual' => 'https://example.org/privado',
            'inicio_at' => now()->addDays(2), 'fin_at' => now()->addDays(2)->addHour(),
        ];
        $sesion = $cambiar(null, 'programar', $datos);

        return [$sesion, $inscripcion, $perfil, $cambiar, $datos];
    }

    public function test_sesion_solo_avisa_al_programar_y_audita_edicion_y_cancelacion(): void
    {
        [$sesion, $inscripcion, $perfil, $cambiar, $datos] = $this->prepararSesion();
        $aviso = ['Se programó una sesión virtual para tu grupo.'];
        $this->mensajes($inscripcion->id, $aviso);
        $this->rejects(fn () => $cambiar(null, 'programar', $datos), ValidationException::class);
        $detalle = ['grupo_id' => $this->grupo->id, 'instructor_id' => $perfil->id];
        self::assertSame($detalle + ['estado' => 'programada'], $this->evento('sesiones.programar', $sesion));
        $datos['inicio_at'] = now()->addDays(3);
        $datos['fin_at'] = now()->addDays(3)->addHour();
        $cambiar($sesion->id, 'editar', $datos);
        self::assertTrue($sesion->fresh()->inicio_at->eq($datos['inicio_at']));
        $esperado = $detalle + [
            'anterior' => ['inicio_at' => $sesion->inicio_at->toIso8601String(), 'fin_at' => $sesion->fin_at->toIso8601String()],
            'nuevo' => ['inicio_at' => $datos['inicio_at']->toIso8601String(), 'fin_at' => $datos['fin_at']->toIso8601String()],
            'enlace_modificado' => false, 'titulo_modificado' => false, 'estado' => 'programada',
        ];
        self::assertSame($esperado, $this->evento('sesiones.editar', $sesion));
        $antes = $sesion->fresh()->getRawOriginal();
        $this->travel(1)->minutes();
        $cambiar($sesion->id, 'editar', $datos);
        self::assertSame($antes, $sesion->fresh()->getRawOriginal());
        $ediciones = Bitacora::where('accion', 'sesiones.editar')->where('registro_id', $sesion->id)->get();
        self::assertCount(1, $ediciones);
        self::assertSame($esperado, $ediciones->sole()->detalles_json);
        $this->mensajes($inscripcion->id, $aviso);
        $cambiar($sesion->id, 'cancelar', ['motivo' => 'Cambio de agenda']);
        self::assertSame('cancelada', $sesion->fresh()->estado);
        self::assertSame($detalle + ['motivo' => 'Cambio de agenda', 'estado' => 'cancelada'], $this->evento('sesiones.cancelar', $sesion));
        $this->mensajes($inscripcion->id, $aviso);
    }

    public function test_edicion_equivalente_valida_permisos_e_institucion_antes_de_omitir_la_escritura(): void
    {
        [$sesion, , , $cambiar, $datos] = $this->prepararSesion();
        $antes = $sesion->fresh()->getRawOriginal();
        $this->travel(1)->minutes();
        $servicio = $this->app->make(SesionVirtualService::class);
        $editar = fn ($actor, $grupo) => $servicio->cambiar($actor, $this->institucion->id, $grupo->id, $sesion->id, 'editar', $datos);
        $this->rejects(fn () => $editar($this->participante->usuario, $this->grupo), AuthorizationException::class);
        $this->rejects(fn () => $editar($this->admin, $this->group($this->otraInstitucion)), ModelNotFoundException::class);
        foreach (['inicio_at', 'fin_at'] as $campo) {
            $datos[$campo] = $datos[$campo]->toImmutable()->setTimezone('America/Mexico_City')->setMicrosecond(123456);
        }
        $datos['titulo'] = ' Tutoría ';
        unset($datos['enlace_virtual']);
        $cambiar($sesion->id, 'editar', $datos);
        self::assertSame($antes, $sesion->fresh()->getRawOriginal());
        self::assertFalse(Bitacora::where('accion', 'sesiones.editar')->exists());
    }

    public function test_cambiar_quitar_y_reenviar_enlace_y_editar_titulo_audita_solo_cambios_reales(): void
    {
        [$sesion, , , $cambiar, $datos] = $this->prepararSesion();
        $datos['enlace_virtual'] = 'https://example.org/reunion?firma=marcador#sala';
        $cambiar($sesion->id, 'editar', $datos);
        self::assertSame($datos['enlace_virtual'], $sesion->fresh()->enlace_virtual);
        $datos['quitar_enlace'] = true;
        $cambiar($sesion->id, 'editar', $datos);
        $cambiar($sesion->id, 'editar', $datos);
        self::assertNull($sesion->fresh()->enlace_virtual);
        $datos['titulo'] = 'Otro título';
        $cambiar($sesion->id, 'editar', $datos);
        self::assertSame($datos['titulo'], $sesion->fresh()->titulo);
        $eventos = Bitacora::where('accion', 'sesiones.editar')->orderBy('id')->get()->pluck('detalles_json');
        self::assertSame([true, true, false], $eventos->pluck('enlace_modificado')->all());
        self::assertSame([false, false, true], $eventos->pluck('titulo_modificado')->all());
        self::assertDoesNotMatchRegularExpression('/example\.org|privado|marcador|firma=|sala/', $eventos->toJson());
        foreach ($eventos as $detalle) {
            self::assertSame($detalle['anterior'], $detalle['nuevo']);
        }
        $this->assertDatabaseCount('notifications', 1);
    }

    public function test_publicacion_resultado_y_constancia_generan_un_aviso_por_evento(): void
    {
        Storage::fake('local');
        $this->grant($this->admin, 'cursos.gestionar');
        $this->grant($this->admin, 'constancias.emitir');
        $this->grupo->edicion->forceFill(['modalidad' => 'autogestionado', 'calificacion_minima' => 70])->save();
        $modulo = $this->record(ModuloCurso::class, [
            'curso_id' => $this->grupo->edicion->curso_id, 'titulo' => 'Unidad', 'orden' => 1, 'obligatorio' => true,
        ]);
        $final = $this->activity([
            'modulo_id' => $modulo->id, 'tipo' => 'final', 'estado' => 'borrador_academico',
            'configuracion_json' => [
                'instrucciones' => 'Selecciona una opción.', 'formato' => 'cuestionario', 'minutos' => 30,
                'preguntas' => [['enunciado' => 'Pregunta privada', 'a' => 'Uno', 'b' => 'Dos', 'c' => 'Tres', 'correcta' => 2]],
            ],
        ]);
        $inscripcion = $this->enrollment(['acceso_inicia_at' => now()->subHour(), 'acceso_vence_at' => now()->addDay()]);
        $actor = $this->participante->usuario;
        $actividades = $this->app->make(ActividadesAcademicas::class);
        $publicar = fn () => $actividades->cambiarEstado($this->admin, $this->institucion->id, $this->grupo->id, $final->id, 'publicar');
        $publicar();
        $this->rejects($publicar, ValidationException::class, 'actividad');
        $mensajes = ['Se publicó una actividad de tu grupo.'];
        $this->mensajes($inscripcion->id, $mensajes);
        $version = $final->fresh()->versionPublicada;
        self::assertSame(['grupo_id' => $this->grupo->id, 'version_id' => $version->id, 'version_anterior_id' => null],
            $this->evento('actividades.publicar', $final));

        $actividades->iniciar($actor, $inscripcion->id, $final->id);
        $actividades->iniciar($actor, $inscripcion->id, $final->id);
        $intento = $final->entregas()->sole();
        self::assertSame(['actividad_id' => $final->id, 'version_id' => $version->id, 'ciclo' => 1],
            $this->evento('evaluaciones.iniciar', $intento, $actor));
        $enviar = fn () => $actividades->entregar($actor, $inscripcion->id, $final->id, $intento->id, null, null,
            [array_key_first($version->preguntas()) => 2]);
        $enviar();
        $this->rejects($enviar, ValidationException::class, 'actividad');
        self::assertSame(['actividad_id' => $final->id, 'numero_intento' => 1], $this->evento('entregas.enviar', $intento, $actor));
        self::assertSame(['calificacion' => '100.00'], $this->evento('evaluaciones.calificar_automatico', $intento->evaluacion, $actor));
        $constancias = $this->app->make(ConstanciaService::class);
        self::assertTrue($constancias->avance($inscripcion)['modulos'][0]['acreditado']);
        $mensajes[] = 'Ya está disponible el resultado de tu cuestionario.';
        $this->mensajes($inscripcion->id, $mensajes);

        $emitir = fn () => $constancias->emitir($this->admin, $this->institucion->id, $this->grupo->id, $inscripcion->id);
        $constancia = $emitir();
        self::assertSame($constancia->id, $emitir()->id);
        self::assertSame(['inscripcion_id' => $inscripcion->id, 'folio' => $constancia->folio],
            $this->evento('constancias.emitir', $constancia));
        $mensajes[] = 'Tu constancia interna está disponible para descargar.';
        $this->mensajes($inscripcion->id, $mensajes);
    }
}
