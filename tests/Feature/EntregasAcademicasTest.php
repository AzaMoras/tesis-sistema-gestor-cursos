<?php

namespace Tests\Feature;

use App\Models\Actividad;
use App\Models\Bitacora;
use App\Models\Entrega;
use App\Models\GrupoInstructor;
use App\Models\Inscripcion;
use App\Models\Instructor;
use App\Models\ModuloCurso;
use App\Services\Soporte\PdfConstancia;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\Support\ServiceTestCase;

final class EntregasAcademicasTest extends ServiceTestCase
{
    private Inscripcion $matricula;

    private array $temporales = [];

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        Storage::fake('public');
        $this->matricula = $this->enrollment(['acceso_inicia_at' => now()->subHour(), 'acceso_vence_at' => now()->addDays(3)]);
        $this->actingAs($this->participante->usuario);
    }

    private function tarea(string $formato = 'archivo', array $datos = []): Actividad
    {
        $modulo = $this->record(ModuloCurso::class, [
            'curso_id' => $this->grupo->edicion->curso_id, 'titulo' => 'Práctica',
            'orden' => ModuloCurso::count() + 1, 'obligatorio' => true,
        ]);

        return $this->activity($datos + ['modulo_id' => $modulo->id, 'tipo' => 'practica',
            'configuracion_json' => ['instrucciones' => 'Envía tu evidencia.', 'formato' => $formato]]);
    }

    private function iniciar(Actividad $actividad): Entrega
    {
        $this->post(route('aula.actividades.iniciar', [$this->matricula->id, $actividad->id]))
            ->assertRedirect()->assertSessionHasNoErrors();

        return $actividad->entregas()->where('inscripcion_id', $this->matricula->id)->latest('numero_intento')->firstOrFail();
    }

    private function envio(Entrega $intento): string
    {
        return route('aula.actividades.entregar', [$intento->inscripcion_id, $intento->actividad_id]);
    }

    private function propia(Entrega $intento): string
    {
        return route('aula.entregas.archivo', [$intento->inscripcion_id, $intento->id]);
    }

    private function archivo(string $nombre = 'trabajo.pdf', ?string $contenido = null): UploadedFile
    {
        // El fake de Laravel deduce el MIME del nombre. Aquí debe decidir fileinfo.
        $archivo = tmpfile();
        $this->temporales[] = $archivo;
        fwrite($archivo, $contenido ?? PdfConstancia::generar(['Trabajo']));
        fflush($archivo);

        return new UploadedFile(stream_get_meta_data($archivo)['uri'], $nombre, null, null, true);
    }

    private function enviar(Entrega $intento, array $datos = []): Entrega
    {
        $this->post($this->envio($intento), ['intento_id' => $intento->id] + ($datos ?: ['archivo' => $this->archivo()]))
            ->assertRedirect()->assertSessionHasNoErrors();
        $intento->refresh();
        self::assertSame('enviada', $intento->estado);

        return $intento;
    }

    public static function formatos(): array
    {
        return [['pdf'], ['jpg'], ['jpeg'], ['png']];
    }

    #[DataProvider('formatos')]
    public function test_archivo_privado_y_descarga_del_titular(string $extension): void
    {
        $bytes = match ($extension) {
            'pdf' => PdfConstancia::generar(['Trabajo']),
            'png' => base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNk+A8AAQUBAScY42YAAAAASUVORK5CYII='),
            default => file_get_contents(public_path('images/estudio-virtual.jpg')),
        };
        $entrega = $this->enviar($this->iniciar($this->tarea()), ['archivo' => $this->archivo('original.'.$extension, $bytes)]);
        $ruta = $entrega->ruta_evidencia;
        self::assertMatchesRegularExpression('~^entregas-academicas/[a-zA-Z0-9]+\.(pdf|jpg|jpeg|png)$~D', $ruta);
        self::assertSame($bytes, Storage::disk('local')->get($ruta));
        Storage::disk('public')->assertMissing($ruta);
        // ServeFile rechaza firmas ausentes con 403 en testing y 404 en producción.
        $this->get('/storage/'.$ruta)->assertForbidden();
        $descarga = $this->get($this->propia($entrega))->assertOk()->assertDownload('evidencia-'.basename($ruta))
            ->assertHeader('X-Content-Type-Options', 'nosniff');
        foreach (['private', 'no-store'] as $directiva) {
            self::assertTrue($descarga->headers->hasCacheControlDirective($directiva));
        }
        self::assertSame($bytes, $descarga->streamedContent());
    }

    public function test_rechaza_archivos_invalidos_y_formatos_incompatibles(): void
    {
        $intento = $this->iniciar($this->tarea());
        foreach (['vacio.pdf' => '', 'texto.pdf' => 'No soy PDF', 'nota.txt' => 'texto',
            'grande.pdf' => PdfConstancia::generar([]).str_repeat(' ', 5 * 1024 * 1024)] as $nombre => $bytes) {
            $this->post($this->envio($intento), ['intento_id' => $intento->id, 'archivo' => $this->archivo($nombre, $bytes)])
                ->assertSessionHasErrors('archivo');
        }
        $this->post($this->envio($intento), ['intento_id' => $intento->id, 'respuesta' => 'Sin archivo'])->assertSessionHasErrors('respuesta');
        $texto = $this->iniciar($this->tarea('texto'));
        $this->post($this->envio($texto), ['intento_id' => $texto->id, 'archivo' => $this->archivo()])->assertSessionHasErrors('respuesta');
        self::assertSame('en_curso', $intento->fresh()->estado);
        self::assertSame([], Storage::disk('local')->allFiles());
    }

    public function test_no_se_puede_sustituir_una_entrega_o_su_inscripcion(): void
    {
        $primera = $this->enviar($this->iniciar($this->tarea()));
        $otra = $this->iniciar($this->tarea());
        foreach ([$primera, $otra] as $destino) {
            $this->post($this->envio($destino), ['intento_id' => $primera->id, 'archivo' => $this->archivo()])
                ->assertSessionHasErrors('actividad');
        }
        $ajena = $this->enrollment([], $this->participant());
        $this->actingAs($ajena->participante->usuario)->get($this->propia($primera))->assertNotFound();
        $this->get(route('aula.entregas.archivo', [$ajena->id, $primera->id]))->assertNotFound();
        $this->post($this->envio($otra), ['intento_id' => $otra->id, 'archivo' => $this->archivo()])->assertNotFound();
        self::assertSame('en_curso', $otra->fresh()->estado);
        self::assertSame($primera->ruta_evidencia, $primera->fresh()->ruta_evidencia);
        self::assertSame([$primera->ruta_evidencia], Storage::disk('local')->allFiles());
    }

    public function test_descarga_exige_permiso_asignacion_grupo_institucion_y_actividad(): void
    {
        $entrega = $this->enviar($this->iniciar($this->tarea()));
        $grupo = [$this->institucion->id, $this->grupo->id];
        $ruta = route('academico.entregas.archivo', [...$grupo, $entrega->actividad_id, $entrega->id]);
        $usuario = $this->userWithRole('instructor');
        $docente = $this->record(Instructor::class, ['user_id' => $usuario->id, 'especialidad' => 'Arte', 'estado_validacion' => 'validado']);
        $this->record(GrupoInstructor::class, ['grupo_id' => $this->grupo->id, 'instructor_id' => $docente->id, 'fecha_asignacion' => now()]);
        $this->actingAs($usuario)->get($ruta)->assertForbidden();
        $this->grant($usuario, 'evaluaciones.calificar', role: 'instructor');
        $this->get($ruta)->assertOk()->assertDownload();
        $sinGrupo = $this->userWithRole('instructor');
        $this->record(Instructor::class, ['user_id' => $sinGrupo->id, 'especialidad' => 'Arte', 'estado_validacion' => 'validado']);
        $this->actingAs($sinGrupo)->get($ruta)->assertForbidden();
        $this->actingAs($usuario);
        $this->get(route('academico.entregas', [...$grupo, $entrega->actividad_id]))->assertOk()->assertSee($ruta);
        $this->get(route('academico.entregas.archivo', [...$grupo, $this->tarea()->id, $entrega->id]))->assertNotFound();
        $this->get(route('academico.entregas.archivo', [$grupo[0], $this->group()->id, $entrega->actividad_id, $entrega->id]))->assertForbidden();
        $externo = $this->userWithRole('administrador', $this->otraInstitucion);
        $this->grant($externo, 'evaluaciones.calificar', $this->otraInstitucion);
        $this->actingAs($externo)->get($ruta)->assertForbidden();
        $this->get(route('academico.entregas.archivo', [$this->otraInstitucion->id, $grupo[1], $entrega->actividad_id, $entrega->id]))->assertNotFound();
    }

    public function test_historial_de_texto_escapado_y_enlace_seguro(): void
    {
        $texto = '<strong>Mi evidencia</strong>';
        $url = 'https://example.org/tarea?x=1&y=2';
        $actividad = $this->tarea('texto');
        $primero = $this->enviar($this->iniciar($actividad), ['respuesta' => $texto]);
        $segundo = $this->enviar($this->iniciar($actividad), ['respuesta' => 'Nueva respuesta']);
        self::assertSame($texto, $primero->fresh()->respuestas_json['texto']);
        self::assertSame(2, $segundo->numero_intento);
        $enlace = $this->iniciar($this->tarea('enlace'));
        foreach (['http://example.org', 'javascript:void(0)', 'https://127.0.0.1'] as $invalido) {
            $this->post($this->envio($enlace), ['intento_id' => $enlace->id, 'respuesta' => $invalido])->assertSessionHasErrors('respuesta');
        }
        $this->enviar($enlace, ['respuesta' => $url]);
        self::assertSame($url, $enlace->respuestas_json['enlace']);
        $this->get(route('aula.actividades', $this->matricula->id))->assertOk()->assertSee($texto)
            ->assertDontSee($texto, false)->assertSee('Nueva respuesta')->assertSee('href="'.e($url).'"', false);
    }

    public function test_plazo_vigencia_y_conservacion_de_archivos(): void
    {
        $actividad = $this->tarea('archivo', ['plazo_dias' => 1]);
        $previa = $this->enviar($this->iniciar($actividad));
        $pendiente = $this->iniciar($actividad);
        $sinPlazo = $this->iniciar($this->tarea());
        $this->travel(23)->hours();
        $this->post($this->envio($pendiente), ['intento_id' => $pendiente->id, 'archivo' => $this->archivo()])
            ->assertSessionHasErrors('actividad');
        $this->travel(3)->days();
        $this->post($this->envio($sinPlazo), ['intento_id' => $sinPlazo->id, 'archivo' => $this->archivo()])
            ->assertSessionHasErrors('vigencia');
        $this->get(route('aula.actividades', $this->matricula->id))->assertOk()->assertSee($this->propia($previa));
        self::assertSame(PdfConstancia::generar(['Trabajo']), $this->get($this->propia($previa))->assertOk()->streamedContent());
        self::assertSame([$previa->ruta_evidencia], Storage::disk('local')->allFiles());
        self::assertSame('en_curso', $sinPlazo->fresh()->estado);
    }

    public function test_ruta_invalida_y_archivo_ausente(): void
    {
        $entrega = $this->enviar($this->iniciar($this->tarea()));
        Storage::disk('local')->delete($entrega->ruta_evidencia);
        $this->get($this->propia($entrega))->assertNotFound();
        Storage::disk('local')->put('otra/copia.pdf', 'privado');
        $entrega->forceFill(['ruta_evidencia' => 'otra/copia.pdf'])->save();
        $this->get($this->propia($entrega))->assertNotFound();
    }

    public function test_fallo_de_auditoria_revierte_archivo_y_entrega(): void
    {
        $intento = $this->iniciar($this->tarea());
        Bitacora::creating(function (Bitacora $evento) {
            if ($evento->accion === 'entregas.enviar') {
                self::assertCount(1, Storage::disk('local')->allFiles());
                throw new RuntimeException('Fallo de auditoría de prueba');
            }
        });
        $this->withoutExceptionHandling();
        try {
            $this->enviar($intento);
            self::fail('Se esperaba la interrupción de la transacción.');
        } catch (RuntimeException $error) {
            self::assertSame('Fallo de auditoría de prueba', $error->getMessage());
        }
        self::assertSame('en_curso', $intento->fresh()->estado);
        self::assertNull($intento->fresh()->ruta_evidencia);
        self::assertSame([], Storage::disk('local')->allFiles());
    }

    public function test_historial_anterior_al_versionado_no_expone_opciones_ni_enlaces_inseguros(): void
    {
        $this->submission($this->matricula, $this->tarea('texto'), ['respuestas_json' => ['texto' => 'Informe anterior']]);
        $this->submission($this->matricula, $this->tarea('enlace'), ['respuestas_json' => ['enlace' => 'javascript:void(42)']]);
        $this->submission($this->matricula, $this->tarea('cuestionario'), [
            'respuestas_json' => ['opciones' => ['opcion-interna'], 'texto' => 'dato-interno'],
        ]);
        $this->get(route('aula.actividades', $this->matricula->id))->assertOk()->assertSee('Informe anterior')
            ->assertDontSee('javascript:void(42)')->assertDontSee('opcion-interna')->assertDontSee('dato-interno');
    }

    public function test_cada_formulario_y_resultado_conserva_el_maximo_de_su_version(): void
    {
        $actividad = $this->tarea('texto', ['puntaje_maximo' => 40]);
        $primera = $this->enviar($this->iniciar($actividad), ['respuesta' => 'Primer informe']);
        // Simula una segunda publicación sin alterar la versión del primer intento.
        $revision = $primera->versionActividad->replicate();
        $revision->forceFill(['puntaje_maximo' => 100, 'publicada_at' => now()])->save();
        $segunda = $this->enviar($this->iniciar($actividad), ['respuesta' => 'Segundo informe']);
        self::assertSame($revision->id, $segunda->actividad_version_id);
        self::assertNotSame($primera->actividad_version_id, $segunda->actividad_version_id);

        $this->grant($this->admin, 'evaluaciones.calificar');
        $ruta = [$this->institucion->id, $this->grupo->id, $actividad->id];
        $listado = route('academico.entregas', $ruta);
        $pagina = $this->actingAs($this->admin)->get($listado)->assertOk()->getContent();
        foreach ([[$primera, 40, '30'], [$segunda, 100, '85']] as [$entrega, $maximo, $nota]) {
            $this->comprobarFormulario($pagina, $entrega, $maximo);
            $this->post(route('academico.entregas.calificar', [...$ruta, $entrega->id]), ['calificacion' => $nota])
                ->assertRedirect()->assertSessionHasNoErrors();
        }
        $this->get($listado)->assertOk()->assertSee('Calificación 30.00 de 40')->assertSee('Calificación 85.00 de 100');
        self::assertSame('30.00', $primera->fresh()->evaluacion->calificacion);
        self::assertSame('85.00', $segunda->fresh()->evaluacion->calificacion);
    }

    public function test_entrega_sin_version_usa_el_maximo_de_la_actividad(): void
    {
        $actividad = $this->tarea('texto', ['puntaje_maximo' => '40.50']);
        $entrega = $this->submission($this->matricula, $actividad);
        $this->grant($this->admin, 'evaluaciones.calificar');
        $ruta = [$this->institucion->id, $this->grupo->id, $actividad->id];
        $listado = route('academico.entregas', $ruta);
        $pagina = $this->actingAs($this->admin)->get($listado)->assertOk()->getContent();
        $this->comprobarFormulario($pagina, $entrega, 40.5);
        $this->post(route('academico.entregas.calificar', [...$ruta, $entrega->id]), ['calificacion' => '31.25'])
            ->assertRedirect()->assertSessionHasNoErrors();
        $this->get($listado)->assertOk()->assertSee('Calificación 31.25 de 40.5');
        $entrega->refresh();
        self::assertNull($entrega->actividad_version_id);
        self::assertSame('31.25', $entrega->evaluacion->calificacion);
    }

    private function comprobarFormulario(string $pagina, Entrega $entrega, float $maximo): void
    {
        $id = 'calificacion-'.$entrega->id;
        self::assertStringContainsString("<label for=\"$id\">Calificación de 0 a $maximo</label>", $pagina);
        self::assertMatchesRegularExpression('/<input id="'.$id.'"[^>]*\smax="'.preg_quote((string) $maximo, '/').'"/', $pagina);
    }

    public function test_puntaje_historico_de_cuarenta_en_la_evaluacion(): void
    {
        $entrega = $this->enviar($this->iniciar($this->tarea('texto', ['puntaje_maximo' => 40])), ['respuesta' => 'Informe']);
        $this->grant($this->admin, 'evaluaciones.calificar');
        $ruta = [$this->institucion->id, $this->grupo->id, $entrega->actividad_id];
        $this->actingAs($this->admin)->post(route('academico.entregas.calificar', [...$ruta, $entrega->id]), ['calificacion' => '30'])
            ->assertRedirect()->assertSessionHasNoErrors();
        self::assertSame(40.0, (float) $entrega->versionActividad->puntaje_maximo);
        self::assertSame(30.0, (float) $entrega->evaluacion->calificacion);
        $pagina = $this->get(route('academico.entregas', $ruta))->assertOk()->getContent();
        self::assertSame(1, preg_match('/Calificación 30\.00 de (\d+)/u', $pagina, $escala));
        self::assertSame((int) $entrega->versionActividad->puntaje_maximo, (int) $escala[1]);
    }
}
