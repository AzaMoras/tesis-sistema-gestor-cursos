<?php

namespace Tests\Feature;

use App\Models\Bitacora;
use App\Models\CategoriaCurso;
use App\Models\Curso;
use App\Models\Edicion;
use App\Models\EvidenciaRequisito;
use App\Models\Grupo;
use App\Models\Instructor;
use App\Models\ListaEspera;
use App\Models\Requisito;
use App\Models\User;
use App\Services\Soporte\ReglasOperacion;
use DOMDocument;
use DOMXPath;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\ServiceTestCase;

class GestionOfertaTest extends ServiceTestCase
{
    private const BAJA = ['motivo' => 'Retirar la oferta del catálogo.', 'confirmacion' => '1'];

    protected function setUp(): void
    {
        parent::setUp();
        $this->grant($this->admin, 'cursos.gestionar');
        $this->actingAs($this->admin);
    }

    private function url(string $tipo, string $sufijo = '', ?int $institucion = null): string
    {
        return '/gestion/'.($institucion ?? $this->institucion->id).'/'.$tipo.$sufijo;
    }

    private function datos(string $tipo): array
    {
        return match ($tipo) {
            'categorias' => ['nombre' => 'Tecnología', 'slug' => 'tecnologia', 'descripcion' => 'Formación virtual'],
            'cursos' => ['categoria_id' => $this->grupo->edicion->curso->categoria_id, 'titulo' => 'Curso nuevo', 'descripcion' => 'Descripción del curso'],
            'ediciones' => ['curso_id' => $this->grupo->edicion->curso_id, 'clave' => 'ED-01', 'modalidad' => 'autogestionado', 'fecha_inicio' => '2026-11-20', 'fecha_fin' => '2026-12-20', 'precio' => '0.00', 'moneda' => 'MXN'],
            'grupos' => ['edicion_id' => $this->grupo->edicion_id, 'codigo' => 'G-01', 'cupo_maximo' => 10],
        };
    }

    #[DataProvider('minimosDeEdicion')]
    public function test_edicion_conserva_los_minimos_validos_y_completa_los_vacios(array $minimos, string $calificacion, string $asistencia): void
    {
        $datos = ['modalidad' => 'acompanada'] + $this->datos('ediciones');
        $this->post($this->url('ediciones'), $minimos + $datos)->assertSessionHasNoErrors()->assertRedirect();
        $creada = Edicion::query()->where('clave', 'ED-01')->sole();
        self::assertSame([$calificacion, $asistencia], [$creada->calificacion_minima, $creada->asistencia_minima]);

        $this->post($this->url('ediciones'), ['clave' => 'ED-02', 'calificacion_minima' => '85.5', 'asistencia_minima' => '60'] + $datos)->assertSessionHasNoErrors();
        $editada = Edicion::query()->where('clave', 'ED-02')->sole();
        $this->put($this->url('ediciones', '/'.$editada->id), $minimos + ['clave' => 'ED-02'] + $datos)->assertSessionHasNoErrors()->assertRedirect();
        $editada->refresh();
        $esperado = $minimos === [] ? ['85.50', '60.00'] : [$calificacion, $asistencia];
        self::assertSame($esperado, [$editada->calificacion_minima, $editada->asistencia_minima]);
    }

    public static function minimosDeEdicion(): array
    {
        return [
            'ambos vacíos' => [['calificacion_minima' => '', 'asistencia_minima' => ''], '70.00', '0.00'],
            'calificación vacía' => [['calificacion_minima' => '', 'asistencia_minima' => '80'], '70.00', '80.00'],
            'asistencia vacía' => [['calificacion_minima' => '90', 'asistencia_minima' => ''], '90.00', '0.00'],
            'ambos en cero' => [['calificacion_minima' => '0', 'asistencia_minima' => '0'], '0.00', '0.00'],
            'valores máximos' => [['calificacion_minima' => '100', 'asistencia_minima' => '100'], '100.00', '100.00'],
            'decimales' => [['calificacion_minima' => '72.25', 'asistencia_minima' => '0.5'], '72.25', '0.50'],
            'campos no enviados' => [[], '70.00', '0.00'],
        ];
    }

    public function test_edicion_rechaza_minimos_invalidos_sin_guardar(): void
    {
        $datos = ['modalidad' => 'acompanada'] + $this->datos('ediciones');
        foreach (['calificacion_minima', 'asistencia_minima'] as $campo) {
            foreach (['-1', '100.01', '70.123', 'setenta', ['70']] as $valor) {
                $this->post($this->url('ediciones'), [$campo => $valor] + $datos)->assertSessionHasErrors($campo);
            }
        }
        $this->post($this->url('ediciones'), ['modalidad' => 'autogestionado', 'asistencia_minima' => '10'] + $datos)->assertSessionHasErrors('asistencia_minima');
        $this->assertDatabaseMissing('ediciones', ['clave' => 'ED-01']);
        $this->assertDatabaseCount('bitacora', 0);
    }

    public function test_creacion_edicion_relaciones_y_pantallas_de_los_cuatro_recursos(): void
    {
        foreach (['categorias' => CategoriaCurso::class, 'cursos' => Curso::class, 'ediciones' => Edicion::class, 'grupos' => Grupo::class] as $tipo => $modelo) {
            $datos = $this->datos($tipo);
            $this->get($this->url($tipo.'/crear'))->assertOk()->assertSee($tipo === 'categorias' ? 'Guardar categoría' : 'Guardar borrador');
            $this->post($this->url($tipo), $datos + ['institucion_id' => $this->otraInstitucion->id, 'estado' => 'publicado', 'user_id' => 999])->assertRedirect($this->url($tipo));
            $registro = $modelo::latest('id')->firstOrFail();
            self::assertSame($tipo === 'categorias' ? 'activa' : 'borrador', $registro->estado);
            $campo = match ($tipo) {
                'categorias' => 'nombre', 'cursos' => 'titulo', 'ediciones' => 'clave', 'grupos' => 'codigo'
            };
            $datos[$campo] = 'Actualizado';
            $this->put($this->url($tipo, '/'.$registro->id), $datos)->assertRedirect($this->url($tipo));
            self::assertSame('Actualizado', $registro->fresh()->$campo);
            $this->get($this->url($tipo, '/'.$registro->id.'/editar'))->assertOk()->assertSee('Actualizado');
            $this->get($this->url($tipo))->assertOk()->assertSee('Actualizado');
            if (in_array($tipo, ['categorias', 'cursos'])) {
                self::assertSame($this->institucion->id, $registro->institucion_id);
            }
            if ($tipo === 'cursos') {
                self::assertSame($datos['categoria_id'], $registro->categoria_id);
            }
            if ($tipo === 'ediciones') {
                self::assertSame($datos['curso_id'], $registro->curso_id);
                self::assertSame('0.00', $registro->precio);
            }
            if ($tipo === 'grupos') {
                self::assertSame($datos['edicion_id'], $registro->edicion_id);
                self::assertSame(10, $registro->cupo_maximo);
            }
        }
        $this->assertDatabaseCount('bitacora', 8);
    }

    public function test_selector_padre_asocia_su_error_y_conserva_la_ayuda_al_editar(): void
    {
        $this->post($this->url('grupos'), $this->datos('grupos'))->assertRedirect($this->url('grupos'));
        $grupo = Grupo::latest('id')->firstOrFail();

        foreach ([
            ['cursos', 'categoria_id', null],
            ['ediciones', 'curso_id', null],
            ['grupos', 'edicion_id', null],
            ['grupos', 'edicion_id', $grupo->id],
        ] as [$tipo, $campo, $id]) {
            $formulario = $this->url($tipo, $id ? '/'.$id.'/editar' : '/crear');
            $selector = '//form//select[@id="'.$campo.'"]';
            $errorId = $campo.'-error';
            $ayuda = $id ? 'padre-ayuda' : '';
            $descripcion = trim($ayuda.' '.$errorId);

            $documento = new DOMDocument;
            @$documento->loadHTML($this->get($formulario)->assertOk()->getContent());
            $xpath = new DOMXPath($documento);
            $atributoAyuda = $ayuda ? '@aria-describedby="'.$ayuda.'"' : 'not(@aria-describedby)';
            self::assertSame(1, $xpath->query($selector.'[not(@aria-invalid) and '.$atributoAyuda.']')->length);
            self::assertSame(0, $xpath->query('//*[@id="'.$errorId.'"]')->length);

            $datos = array_replace($this->datos($tipo), [$campo => '']);
            $this->followingRedirects()->from($formulario);
            $respuesta = $id
                ? $this->put($this->url($tipo, '/'.$id), $datos)
                : $this->post($this->url($tipo), $datos);
            $mensaje = $respuesta->assertOk()->viewData('errors')->first($campo);
            self::assertNotSame('', $mensaje);

            @$documento->loadHTML('<?xml encoding="UTF-8">'.$respuesta->getContent());
            $xpath = new DOMXPath($documento);
            self::assertSame(1, $xpath->query($selector.'[@aria-invalid="true" and @aria-describedby="'.$descripcion.'"]')->length);
            foreach (explode(' ', $descripcion) as $referencia) {
                self::assertSame(1, $xpath->query('//*[@id="'.$referencia.'"]')->length, $referencia);
            }
            self::assertSame($mensaje, trim($xpath->query('//*[@id="'.$errorId.'"]')->item(0)->textContent));
        }
    }

    public function test_publicacion_secuencial_y_proteccion_posterior(): void
    {
        $curso = $this->grupo->edicion->curso;
        $edicion = $this->grupo->edicion;
        foreach ([$curso, $edicion, $this->grupo] as $registro) {
            $registro->forceFill(['estado' => 'borrador'])->save();
        }
        $this->post($this->url('ediciones', '/'.$edicion->id.'/publicar'))->assertSessionHasErrors('estado');
        $this->post($this->url('grupos', '/'.$this->grupo->id.'/publicar'))->assertSessionHasErrors('estado');
        foreach (['cursos' => $curso, 'ediciones' => $edicion, 'grupos' => $this->grupo] as $tipo => $registro) {
            $this->post($this->url($tipo, '/'.$registro->id.'/publicar'))->assertSessionHasNoErrors()->assertRedirect();
            self::assertSame(config('operacion.publicacion.'.$tipo), $registro->fresh()->estado);
            $this->post($this->url($tipo, '/'.$registro->id.'/publicar'))->assertSessionHasErrors('estado');
            $datosEdicion = $this->datos($tipo);
            if ($tipo === 'cursos') {
                // La información general ahora es editable; el estado sigue protegido.
                $datosEdicion['estado'] = 'borrador';
            }
            $this->put($this->url($tipo, '/'.$registro->id), $datosEdicion)->assertSessionHasErrors('estado');
        }
        $this->assertDatabaseCount('bitacora', 3);
    }

    public function test_validaciones_no_dejan_escrituras_parciales(): void
    {
        foreach (['categorias', 'cursos', 'ediciones', 'grupos'] as $tipo) {
            $this->post($this->url($tipo), [])->assertSessionHasErrors();
        }
        foreach ([null, 0, -1, '1.5', '4294967296'] as $cupo) {
            $this->post($this->url('grupos'), array_replace($this->datos('grupos'), ['cupo_maximo' => $cupo]))->assertSessionHasErrors('cupo_maximo');
        }
        foreach ([['modalidad' => 'presencial'], ['fecha_fin' => '2026-01-01'], ['precio' => '-1'], ['precio' => '1.001'], ['moneda' => 'XYZ'], ['cierre_inscripciones_at' => '2027-01-01T12:00']] as $cambio) {
            $this->post($this->url('ediciones'), array_replace($this->datos('ediciones'), $cambio))->assertSessionHasErrors(array_key_first($cambio));
        }
        $this->assertDatabaseCount('bitacora', 0);
        $this->assertDatabaseCount('grupos', 1);
    }

    public function test_unicidad_en_el_ambito_y_registros_eliminados(): void
    {
        foreach (['categorias' => CategoriaCurso::class, 'ediciones' => Edicion::class, 'grupos' => Grupo::class] as $tipo => $modelo) {
            $datos = $this->datos($tipo);
            $this->post($this->url($tipo), $datos)->assertRedirect();
            $this->post($this->url($tipo), $datos)->assertSessionHasErrors();
            $modelo::latest('id')->first()->delete();
            $this->post($this->url($tipo), $datos)->assertSessionHasErrors();
        }
    }

    public function test_aislamiento_de_referencias_y_urls(): void
    {
        $otro = $this->group($this->otraInstitucion);
        foreach (['categorias' => $otro->edicion->curso->categoria, 'cursos' => $otro->edicion->curso, 'ediciones' => $otro->edicion, 'grupos' => $otro] as $tipo => $registro) {
            $this->get($this->url($tipo, '/'.$registro->id.'/editar'))->assertNotFound();
            $this->put($this->url($tipo, '/'.$registro->id), $this->datos($tipo))->assertNotFound();
            $this->post($this->url($tipo, '/'.$registro->id.'/desactivar'), self::BAJA)->assertNotFound();
            if ($tipo !== 'categorias') {
                $this->post($this->url($tipo, '/'.$registro->id.'/publicar'))->assertNotFound();
            }
        }
        foreach (['cursos' => ['categoria_id' => $otro->edicion->curso->categoria_id], 'ediciones' => ['curso_id' => $otro->edicion->curso_id], 'grupos' => ['edicion_id' => $otro->edicion_id]] as $tipo => $cambio) {
            $this->post($this->url($tipo), array_replace($this->datos($tipo), $cambio))->assertSessionHasErrors(array_key_first($cambio));
        }
        $this->get($this->url('cursos', '', $this->otraInstitucion->id))->assertForbidden();
        $this->assertDatabaseCount('bitacora', 0);
    }

    public function test_no_se_pueden_trasladar_ediciones_ni_grupos(): void
    {
        $otro = $this->group();
        $this->grupo->edicion->forceFill(['estado' => 'borrador'])->save();
        $this->grupo->forceFill(['estado' => 'borrador'])->save();
        $this->put($this->url('ediciones', '/'.$this->grupo->edicion_id), array_replace($this->datos('ediciones'), ['curso_id' => $otro->edicion->curso_id]))->assertSessionHasErrors('curso_id');
        $this->put($this->url('grupos', '/'.$this->grupo->id), array_replace($this->datos('grupos'), ['edicion_id' => $otro->edicion_id]))->assertSessionHasErrors('edicion_id');
        self::assertSame($this->grupo->edicion_id, $this->grupo->fresh()->edicion_id);
    }

    public function test_roles_permisos_cuenta_e_institucion_son_independientes(): void
    {
        $sinPermiso = $this->userWithRole('coordinador');
        $participante = $this->participante->usuario;
        // Incluso un participante con el permiso necesita un rol de gestión.
        $this->grant($participante, 'cursos.gestionar', role: 'participante');
        foreach ([$sinPermiso, $participante, User::factory()->create(['estado_cuenta' => 'activa'])] as $usuario) {
            $this->actingAs($usuario);
            $this->get($this->url('cursos'))->assertForbidden();
            $this->post($this->url('cursos'), $this->datos('cursos'))->assertForbidden();
            $this->put($this->url('cursos', '/'.$this->grupo->edicion->curso_id), $this->datos('cursos'))->assertForbidden();
            $this->post($this->url('cursos', '/'.$this->grupo->edicion->curso_id.'/publicar'))->assertForbidden();
            $this->post($this->url('cursos', '/'.$this->grupo->edicion->curso_id.'/desactivar'), self::BAJA)->assertForbidden();
        }
        $this->admin->forceFill(['estado_cuenta' => 'suspendida'])->save();
        $this->actingAs($this->admin)->get($this->url('cursos'))->assertForbidden();
        $this->post($this->url('cursos', '/'.$this->grupo->edicion->curso_id.'/desactivar'), self::BAJA)->assertForbidden();
        $this->admin->forceFill(['estado_cuenta' => 'activa'])->save();
        $this->institucion->forceFill(['estado' => 'inactiva'])->save();
        $this->actingAs($this->admin)->get($this->url('cursos'))->assertForbidden();
        $this->post($this->url('cursos', '/'.$this->grupo->edicion->curso_id.'/desactivar'), self::BAJA)->assertForbidden();
    }

    public function test_coordinador_con_permiso_puede_gestionar_y_filtrar(): void
    {
        $coordinador = $this->userWithRole('coordinador');
        $this->grant($coordinador, 'cursos.gestionar', role: 'coordinador');
        $this->actingAs($coordinador)->post($this->url('cursos'), $this->datos('cursos'))->assertRedirect();
        $this->get('/gestion')->assertOk()->assertSee($this->institucion->nombre);
        $this->get($this->url('cursos', '?q=Curso+nuevo&estado=borrador'))->assertOk()->assertSee('Curso nuevo');
        $this->get($this->url('cursos', '?q=inexistente'))->assertOk()->assertSee('No hay registros');
    }

    public function test_invitado_no_puede_operar_y_get_no_publica(): void
    {
        $this->get($this->url('cursos', '/'.$this->grupo->edicion->curso_id.'/publicar'))->assertMethodNotAllowed();
        $desactivar = $this->url('cursos', '/'.$this->grupo->edicion->curso_id.'/desactivar');
        $this->get($desactivar)->assertMethodNotAllowed();
        auth()->forgetGuards();
        $this->get($this->url('cursos'))->assertRedirect('/login');
        $this->post($this->url('cursos'), $this->datos('cursos'))->assertRedirect('/login');
        $this->post($desactivar, self::BAJA)->assertRedirect('/login');
    }

    public function test_no_publica_cupo_nulo_ni_estados_desconocidos(): void
    {
        $this->grupo->forceFill(['estado' => 'borrador', 'cupo_maximo' => null])->save();
        $this->post($this->url('grupos', '/'.$this->grupo->id.'/publicar'))->assertSessionHasErrors('cupo_maximo');
        $curso = $this->grupo->edicion->curso;
        $curso->forceFill(['estado' => 'archivado'])->save();
        $this->post($this->url('cursos', '/'.$curso->id.'/publicar'))->assertSessionHasErrors('estado');
        $this->post($this->url('cursos', '/'.$curso->id.'/desactivar'), self::BAJA)->assertSessionHasErrors('estado');
        self::assertNull($this->grupo->fresh()->cupo_maximo);
    }

    public function test_categoria_inactiva_o_ajena_no_habilita_curso(): void
    {
        $curso = $this->grupo->edicion->curso;
        $categoria = $curso->categoria;
        $curso->forceFill(['estado' => 'borrador'])->save();
        $categoria->forceFill(['estado' => 'inactiva'])->save();
        $this->post($this->url('cursos', '/'.$curso->id.'/publicar'))->assertSessionHasErrors('categoria_id');
        $cursoAjeno = $this->group($this->otraInstitucion)->edicion->curso;
        $this->get($this->url('cursos', '/'.$cursoAjeno->id.'/editar'))->assertNotFound();
    }

    public function test_configuracion_operativa_explicita_sin_inventar_reservas(): void
    {
        $this->app->forgetInstance(ReglasOperacion::class);
        $reglas = $this->app->make(ReglasOperacion::class);
        self::assertSame(['abierta'], $reglas->estadosDeApertura('grupo'));
        self::assertSame('confirmada', $reglas->estado('inscripcion.confirmada'));
        self::assertSame('cancelada', $reglas->estado('inscripcion.cancelada'));
        self::assertFalse($reglas->cupoNuloEsIlimitado());
        $this->expectException(\LogicException::class);
        $reglas->minutosDeReserva();
    }

    public function test_demo_rechaza_base_de_testing_sin_escribir(): void
    {
        $this->artisan('aula-verde:demo-oferta', ['correo' => 'demo@example.test'])->assertFailed();
        $this->assertDatabaseCount('bitacora', 0);
    }

    public function test_datos_manipulados_y_referencias_eliminadas_se_rechazan(): void
    {
        foreach ([['curso_id' => ['id' => 1]], ['clave' => ['valor']], ['precio' => ['valor']], ['fecha_inicio' => '2026-02-30']] as $cambio) {
            $this->post($this->url('ediciones'), array_replace($this->datos('ediciones'), $cambio))->assertSessionHasErrors(array_key_first($cambio));
        }
        $this->post($this->url('grupos'), array_replace($this->datos('grupos'), ['edicion_id' => [1]]))->assertSessionHasErrors('edicion_id');
        $otro = $this->group();
        $otro->edicion->delete();
        $this->post($this->url('grupos'), array_replace($this->datos('grupos'), ['edicion_id' => $otro->edicion_id]))->assertSessionHasErrors('edicion_id');
        $otro->edicion->curso->categoria->delete();
        $this->post($this->url('cursos'), array_replace($this->datos('cursos'), ['categoria_id' => $otro->edicion->curso->categoria_id]))->assertSessionHasErrors('categoria_id');
        $this->assertDatabaseCount('bitacora', 0);
    }

    public function test_permisos_de_una_institucion_no_se_extienden_a_otra(): void
    {
        $this->assign($this->admin, 'coordinador', $this->otraInstitucion);
        foreach (['categorias', 'cursos', 'ediciones', 'grupos'] as $tipo) {
            $this->get($this->url($tipo, '', $this->otraInstitucion->id))->assertForbidden();
            $this->post($this->url($tipo, '', $this->otraInstitucion->id), $this->datos($tipo))->assertForbidden();
        }
        $this->get('/gestion')->assertOk()->assertSee($this->institucion->nombre);
        $this->assertDatabaseCount('bitacora', 0);
    }

    public function test_paginacion_y_busqueda_conservan_el_ambito(): void
    {
        for ($i = 1; $i <= 16; $i++) {
            $this->record(CategoriaCurso::class, ['institucion_id' => $this->institucion->id, 'nombre' => 'Visible '.$i, 'slug' => 'visible-'.$i]);
        }
        $this->record(CategoriaCurso::class, ['institucion_id' => $this->otraInstitucion->id, 'nombre' => 'Información ajena', 'slug' => 'ajena']);
        $this->get($this->url('categorias', '?q=Visible'))->assertOk()->assertDontSee('Información ajena')->assertViewHas('registros', fn ($lista) => $lista->total() === 16 && $lista->count() === 15);
        $this->get($this->url('categorias', '?q=Visible&page=2'))->assertOk()->assertViewHas('registros', fn ($lista) => $lista->count() === 1);
        $this->get($this->url('categorias', '?q=Visible&page=3'))->assertOk()
            ->assertSee('La página solicitada está fuera del rango de resultados.')
            ->assertSee('href="'.e(url($this->url('categorias', '?q=Visible&page=1'))).'">Volver a la primera página', false)
            ->assertDontSee('Información ajena')->assertDontSee('No hay registros que coincidan');
        $this->get($this->url('categorias', '?estado=borrador'))->assertOk()
            ->assertSee('No hay registros que coincidan')->assertDontSee('Todavía no hay registros de este tipo');
    }

    public function test_listado_de_oferta_sin_registros_orienta_a_la_creacion_autorizada(): void
    {
        $this->grupo->delete();

        $this->get($this->url('grupos'))->assertOk()->assertSee('Todavía no hay registros de este tipo')
            ->assertSee('Crear grupo')->assertDontSee('No hay registros que coincidan');
    }

    public function test_borradores_con_descendientes_operativos_no_son_editables(): void
    {
        $curso = $this->grupo->edicion->curso;
        $curso->forceFill(['estado' => 'borrador'])->save();
        $this->put($this->url('cursos', '/'.$curso->id), $this->datos('cursos'))->assertSessionHasErrors('estado');
        $this->enrollment();
        $this->grupo->forceFill(['estado' => 'borrador'])->save();
        $this->put($this->url('grupos', '/'.$this->grupo->id), $this->datos('grupos'))->assertSessionHasErrors('estado');
        $this->assertDatabaseCount('bitacora', 0);
    }

    public function test_csrf_protege_creacion_edicion_y_publicacion(): void
    {
        $this->app->bind(PreventRequestForgery::class, fn ($app) => new class($app, $app['encrypter']) extends PreventRequestForgery
        {
            protected function runningUnitTests()
            {
                return false;
            }
        });
        $this->post($this->url('cursos'), $this->datos('cursos'))->assertStatus(419);
        $this->put($this->url('cursos', '/'.$this->grupo->edicion->curso_id), $this->datos('cursos'))->assertStatus(419);
        $this->post($this->url('cursos', '/'.$this->grupo->edicion->curso_id.'/publicar'))->assertStatus(419);
        $this->post($this->url('cursos', '/'.$this->grupo->edicion->curso_id.'/desactivar'), self::BAJA)->assertStatus(419);
        $this->withSession(['_token' => 'token-de-prueba'])->post($this->url('cursos'), $this->datos('cursos') + ['_token' => 'token-de-prueba'])->assertRedirect();
        $this->assertDatabaseCount('bitacora', 1);
    }

    public function test_desactiva_en_orden_con_confirmacion_motivo_y_bitacora(): void
    {
        $coordinador = $this->userWithRole('coordinador');
        $this->grant($coordinador, 'cursos.gestionar', role: 'coordinador');
        $this->actingAs($coordinador);
        $curso = $this->grupo->edicion->curso;
        $categoria = $curso->categoria;
        $edicion = $this->grupo->edicion;
        $this->grupo->forceFill(['estado' => 'abierta'])->save();
        $grupoBorrador = $edicion->grupos()->forceCreate($this->datos('grupos') + ['estado' => 'borrador']);
        $detalle = $this->url('grupos', '/'.$this->grupo->id);
        $this->get($this->url('grupos'))->assertOk()->assertSee($detalle.'#desactivar', false);
        $this->get($detalle)->assertOk()->assertSee('Motivo de la desactivación')->assertSee('name="confirmacion"', false);
        $this->post($detalle.'/desactivar', [])->assertSessionHasErrors(['motivo', 'confirmacion']);
        $this->post($detalle.'/desactivar', array_replace(self::BAJA, ['motivo' => str_repeat('a', 4001), 'confirmacion' => '0']))
            ->assertSessionHasErrors(['motivo', 'confirmacion']);
        $this->post($this->url('ediciones', '/'.$edicion->id.'/desactivar'), self::BAJA)->assertSessionHasErrors('estado');
        $this->post($detalle.'/desactivar', self::BAJA)->assertRedirect($detalle);
        $this->post($this->url('ediciones', '/'.$edicion->id.'/desactivar'), self::BAJA)->assertSessionHasErrors('estado');

        foreach (['grupos' => $grupoBorrador, 'ediciones' => $edicion, 'cursos' => $curso, 'categorias' => $categoria] as $tipo => $registro) {
            $url = $this->url($tipo, '/'.$registro->id);
            if ($tipo === 'ediciones') {
                $this->post($this->url('cursos', '/'.$curso->id.'/desactivar'), self::BAJA)->assertSessionHasErrors('estado');
            } elseif ($tipo === 'cursos') {
                $this->post($this->url('categorias', '/'.$categoria->id.'/desactivar'), self::BAJA)->assertSessionHasErrors('estado');
            }
            $this->post($url.'/desactivar', self::BAJA)->assertRedirect($url);
            $this->post($url.'/desactivar', self::BAJA)->assertSessionHasErrors('estado');
            $this->assertDatabaseHas($registro->getTable(), ['id' => $registro->id, 'estado' => 'inactiva', 'deleted_at' => null]);
            $bitacora = Bitacora::where('accion', $tipo.'.desactivar')->where('registro_id', $registro->id)->sole();
            self::assertEquals($coordinador->id, $bitacora->usuario_id);
            self::assertEquals($this->institucion->id, $bitacora->institucion_id);
            self::assertSame(['anterior' => $registro->estado, 'nuevo' => 'inactiva', 'motivo' => self::BAJA['motivo']], $bitacora->detalles_json);
        }
        $this->get($detalle)->assertOk()->assertDontSee('Motivo de la desactivación');
        $this->get($this->url('grupos', '?estado=inactiva'))->assertOk()->assertSee('Inactiva')->assertDontSee('#desactivar');
        $this->assertDatabaseCount('bitacora', 5);
    }

    public function test_grupo_con_compromisos_no_se_desactiva_ni_deja_cambios_parciales(): void
    {
        $this->travelTo(now()->startOfDay()->addHours(2));
        config(['operacion.lista_espera' => true]);
        $grupo = $this->grupo;
        $grupo->forceFill(['estado' => 'abierta'])->save();
        $url = $this->url('grupos', '/'.$grupo->id.'/desactivar');
        $reserva = $this->pendingEnrollment();
        $pago = $this->payment($reserva);
        $pagoAnterior = $pago->fresh()->getAttributes();
        $this->post($url, self::BAJA)->assertSessionHasErrors(['estado' => 'El grupo tiene una reserva de pago vigente.']);
        $reserva->forceFill(['reserva_vence_at' => now()])->save();
        $solicitud = $grupo->listaEspera()->forceCreate([
            'participante_id' => $this->participant()->id, 'posicion' => 1,
            'estado' => ListaEspera::ESPERANDO, 'fecha_solicitud' => now()->subHour(),
        ]);
        $this->post($url, self::BAJA)->assertSessionHasErrors(['estado' => 'El grupo tiene solicitudes activas en la lista de espera.']);
        $perfil = $this->record(Instructor::class, [
            'user_id' => $this->userWithRole('instructor')->id, 'estado_validacion' => 'validado', 'especialidad' => 'Mentoría',
        ]);
        $sesion = $grupo->sesiones()->forceCreate([
            'instructor_id' => $perfil->id, 'titulo' => 'Sesión anterior', 'estado' => 'programada',
            'inicio_at' => now()->subHours(2), 'fin_at' => now()->subHour(),
        ]);
        $grupo->edicion->forceFill(['cierre_inscripciones_at' => now()])->save();
        $this->post($url, self::BAJA)->assertSessionHasErrors(['estado' => 'Marca las sesiones programadas como realizadas o cancélalas antes de desactivar el grupo.']);
        $sesion->forceFill(['estado' => 'realizada'])->save();
        $grupo->edicion->forceFill(['modalidad' => 'acompanada', 'fecha_fin' => today()->subDay()])->save();
        $confirmada = $this->enrollment(participant: $this->participant());
        // En UTC ya cambió el día, pero en México la edición aún está en su último día.
        $this->post($url, self::BAJA)->assertSessionHasErrors(['estado' => 'El grupo tiene inscripciones confirmadas y su edición acompañada aún no termina.']);
        self::assertSame('abierta', $grupo->fresh()->estado);
        self::assertSame(ListaEspera::ESPERANDO, $solicitud->fresh()->estado);
        self::assertSame('pendiente_pago', $reserva->fresh()->estado);
        self::assertSame('confirmada', $confirmada->fresh()->estado);
        self::assertSame($pagoAnterior, $pago->fresh()->getAttributes());
        $this->assertDatabaseCount('bitacora', 0);

        $this->travel(4)->hours();
        $this->post($url, self::BAJA)->assertRedirect($this->url('grupos', '/'.$grupo->id));
        self::assertSame(ListaEspera::VENCIDA, $solicitud->fresh()->estado);
        $this->post($this->url('grupos', '/'.$grupo->id.'/instructores'), ['instructor_id' => $perfil->id])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('grupo_instructor', ['grupo_id' => $grupo->id, 'instructor_id' => $perfil->id]);
    }

    public function test_grupo_autogestionado_inactivo_conserva_acceso_e_historial(): void
    {
        $this->grupo->forceFill(['estado' => 'abierta'])->save();
        $edicion = $this->grupo->edicion;
        $edicion->forceFill(['modalidad' => 'autogestionado'])->save();
        $curso = $edicion->curso;
        $inscripcion = $this->enrollment();
        $entrega = $this->submission($inscripcion);
        $constancia = $this->certificate($inscripcion);
        $requisito = Requisito::forceCreate([
            'institucion_id' => $this->institucion->id, 'nombre' => 'Requisito de prueba', 'requiere_documento' => true,
        ]);
        DB::table('curso_requisito')->insert([
            'curso_id' => $curso->id, 'requisito_id' => $requisito->id, 'obligatorio' => false,
        ]);
        $evidencia = EvidenciaRequisito::forceCreate([
            'participante_id' => $this->participante->id, 'requisito_id' => $requisito->id, 'curso_id' => $curso->id,
            'ruta' => 'fixtures/evidencia.pdf', 'formato' => 'pdf', 'bytes' => 120, 'estado' => 'validado',
        ]);
        $historial = [$inscripcion->fresh(), $entrega->fresh(), $constancia->fresh(), $evidencia->fresh()];
        $this->post($this->url('grupos', '/'.$this->grupo->id.'/desactivar'), self::BAJA)->assertSessionHasNoErrors();
        $this->actingAs($this->participant()->usuario)
            ->post('/cursos/'.$this->grupo->edicion->curso_id.'/grupos/'.$this->grupo->id.'/inscripcion', ['confirmacion' => '1'])
            ->assertSessionHasErrors('grupo');
        $this->actingAs($this->admin);
        foreach (['ediciones' => $edicion, 'cursos' => $curso, 'categorias' => $curso->categoria] as $tipo => $registro) {
            $url = $this->url($tipo, '/'.$registro->id);
            $this->post($url.'/desactivar', self::BAJA)->assertRedirect($url);
        }
        $this->actingAs($this->participante->usuario)->get('/mis-cursos/'.$inscripcion->id.'/aula')->assertOk()
            ->assertSee('Consulta de materiales habilitada por tu inscripción confirmada');
        $this->get('/aula/'.$inscripcion->id.'/actividades')->assertOk()->assertSee($entrega->actividad->titulo);
        foreach ($historial as $registro) {
            self::assertSame($registro->getAttributes(), $registro->fresh()->getAttributes());
        }
        $this->assertDatabaseCount('inscripciones', 1);
    }

    public function test_inactivos_protegen_la_oferta_y_el_contenido_sin_inscripciones(): void
    {
        config(['operacion.requisitos_documentales' => true]);
        $edicion = $this->grupo->edicion;
        $curso = $edicion->curso;
        $categoria = $curso->categoria;
        foreach (['grupos' => $this->grupo, 'ediciones' => $edicion, 'cursos' => $curso, 'categorias' => $categoria] as $tipo => $registro) {
            $registro->forceFill(['estado' => 'inactiva'])->save();
            $this->put($this->url($tipo, '/'.$registro->id), $this->datos($tipo))->assertSessionHasErrors('estado');
            if ($tipo !== 'categorias') {
                $this->post($this->url($tipo, '/'.$registro->id.'/publicar'))->assertSessionHasErrors('estado');
            }
        }
        foreach (['cursos' => 'categoria_id', 'ediciones' => 'curso_id', 'grupos' => 'edicion_id'] as $tipo => $campo) {
            $id = $this->datos($tipo)[$campo];
            $this->get($this->url($tipo, '/crear'))->assertOk()
                ->assertViewHas('padres', fn ($padres) => ! $padres->contains('id', $id));
            $this->post($this->url($tipo), $this->datos($tipo))->assertSessionHasErrors($campo);
        }
        $this->post($this->url('cursos', '/'.$curso->id.'/requisitos'), [
            'nombre' => 'Requisito nuevo', 'descripcion' => 'Descripción del requisito', 'requiere_documento' => true, 'obligatorio' => true,
        ])->assertSessionHasErrors('requisito');
        $modulos = $this->url('cursos', '/'.$curso->id.'/contenido/modulos');
        $datos = ['titulo' => 'Módulo de seguimiento', 'orden' => 1, 'obligatorio' => true];
        $this->post($modulos, $datos)->assertSessionHasErrors('contenido');
        $inscripcion = $this->enrollment();
        $this->post($modulos, $datos)->assertSessionHasNoErrors();
        $this->assertDatabaseHas('modulos_curso', ['curso_id' => $curso->id, 'titulo' => $datos['titulo']]);
        $this->submission($inscripcion);
        $this->post($modulos, array_replace($datos, ['orden' => 2]))->assertSessionHasErrors('contenido');
        $this->assertDatabaseCount('requisitos', 0);
    }
}
