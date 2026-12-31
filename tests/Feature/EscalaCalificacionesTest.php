<?php

namespace Tests\Feature;

use App\Models\Actividad;
use App\Models\Bitacora;
use App\Models\ModuloCurso;
use Tests\Support\ServiceTestCase;

final class EscalaCalificacionesTest extends ServiceTestCase
{
    private array $ambito;

    private array $datos;

    protected function setUp(): void
    {
        parent::setUp();
        $modulo = $this->record(ModuloCurso::class, [
            'curso_id' => $this->grupo->edicion->curso_id, 'titulo' => 'Escala', 'orden' => 1, 'obligatorio' => true,
        ]);
        $this->grant($this->admin, 'cursos.gestionar');
        $this->actingAs($this->admin);
        $this->ambito = [$this->institucion->id, $this->grupo->id];
        $this->datos = [
            'titulo' => 'Práctica', 'modulo_id' => $modulo->id, 'tipo' => 'practica',
            'formato' => 'texto', 'instrucciones' => 'Responde la actividad.',
        ];
    }

    public function test_el_navegador_no_puede_fijar_otro_puntaje_maximo(): void
    {
        foreach ([40, 200] as $maximo) {
            $forzado = ['puntaje_maximo' => $maximo, 'configuracion_json' => ['puntaje_maximo' => $maximo]];
            $this->post(route('academico.actividades.crear', $this->ambito), $this->datos + $forzado)
                ->assertRedirect()->assertSessionHasNoErrors();
            $actividad = Actividad::latest('id')->firstOrFail();
            $editar = route('academico.actividades.editar', [...$this->ambito, $actividad->id]);
            $this->put($editar, $this->datos + $forzado)->assertRedirect()->assertSessionHasNoErrors();
            $this->post($this->publicar($actividad), $forzado)->assertRedirect()->assertSessionHasNoErrors();
            $revision = ['version_base' => $actividad->fresh()->versionPublicada->id];
            $this->put($editar, $this->datos + $forzado + $revision)->assertRedirect()->assertSessionHasNoErrors();

            self::assertSame('100.00', $actividad->fresh()->puntaje_maximo);
            self::assertSame(['100.00', '100.00'], $actividad->versiones()->get()->pluck('puntaje_maximo')->all());
        }
    }

    public function test_no_se_publica_un_puntaje_maximo_distinto_ya_guardado(): void
    {
        $mensaje = ['actividad' => 'Las actividades se califican de 0 a 100 puntos.'];
        foreach ([40, 200] as $maximo) {
            $this->post(route('academico.actividades.crear', $this->ambito), $this->datos)->assertSessionHasNoErrors();
            $borrador = Actividad::latest('id')->firstOrFail();
            $borrador->versionBorrador->forceFill(['puntaje_maximo' => $maximo])->save();
            $this->postJson($this->publicar($borrador))->assertUnprocessable()->assertJsonValidationErrors($mensaje);
            self::assertSame('borrador_academico', $borrador->fresh()->estado);
            self::assertNull($borrador->fresh()->versionPublicada);

            // Una versión anterior con otro máximo se conserva, pero no admite revisiones con esa escala.
            $version = $borrador->fresh()->versionBorrador;
            $version->forceFill(['publicada_at' => now()])->save();
            $borrador->forceFill(['estado' => 'publicada'])->save();
            $this->putJson(route('academico.actividades.editar', [...$this->ambito, $borrador->id]),
                $this->datos + ['version_base' => $version->id])->assertUnprocessable()->assertJsonValidationErrors($mensaje);
            self::assertSame([$version->id], $borrador->versiones()->pluck('id')->all());
            self::assertSame((float) $maximo, (float) $version->fresh()->puntaje_maximo);
        }
        self::assertSame(0, Bitacora::where('accion', 'actividades.publicar')->count());
    }

    private function publicar(Actividad $actividad): string
    {
        return route('academico.actividades.estado', [...$this->ambito, $actividad->id, 'publicar']);
    }
}
