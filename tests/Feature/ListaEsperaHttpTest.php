<?php

namespace Tests\Feature;

use App\Models\Inscripcion;
use App\Models\ListaEspera;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Tests\Support\InscripcionPublicaTestCase;

final class ListaEsperaHttpTest extends InscripcionPublicaTestCase
{
    public function test_reparte_el_cupo_por_orden_y_rechaza_acceso_ajeno_o_doble_aceptacion(): void
    {
        config(['operacion.lista_espera' => true]);
        $this->grupo->forceFill(['cupo_maximo' => 1])->save();
        $ocupante = $this->ocupar();
        $primero = $this->nuevoParticipante();
        $segundo = $this->nuevoParticipante();
        $intruso = $this->nuevoParticipante();
        $ruta = str_replace('/inscripcion', '/lista-espera', $this->destino());
        $a = $this->solicitar($primero, $ruta);
        $this->solicitar($primero, $ruta);
        $b = $this->solicitar($segundo, $ruta);
        $this->assertSame(1, $a->posicion);
        $this->assertSame(2, $b->posicion);
        $this->assertDatabaseCount('lista_espera', 2);

        $this->actingAs($this->usuario)->post('/mis-cursos/'.$ocupante->id.'/cancelar', [
            'confirmacion' => '1', 'motivo' => 'Liberación del lugar',
        ])->assertRedirect('/mis-cursos');
        $this->assertSame(ListaEspera::OFRECIDA, $a->fresh()->estado);
        $this->assertTrue($a->fresh()->oferta_vence_at->equalTo(now()->addHours(24)));
        $this->assertSame(ListaEspera::ESPERANDO, $b->fresh()->estado);
        $this->actingAs($intruso)->post('/mis-cursos/lista-espera/'.$a->id, ['decision' => 'aceptar'])->assertNotFound();
        $this->post($this->destino(), ['confirmacion' => '1'])->assertSessionHasErrors('cupo');
        $this->actingAs($primero)->post('/mis-cursos/lista-espera/'.$a->id, ['decision' => 'rechazar'])->assertRedirect('/mis-cursos/lista-espera');
        $this->assertSame(ListaEspera::OFRECIDA, $b->fresh()->estado);
        $this->actingAs($segundo)->post('/mis-cursos/lista-espera/'.$b->id, ['decision' => 'aceptar'])->assertRedirect('/mis-cursos/lista-espera');
        $this->post('/mis-cursos/lista-espera/'.$b->id, ['decision' => 'aceptar'])->assertRedirect('/mis-cursos/lista-espera');
        $this->assertSame(1, Inscripcion::where('estado', 'confirmada')->count());
        $this->assertDatabaseCount('inscripciones', 2);
        $this->assertSame(1, DB::table('bitacora')->where('accion', 'lista_espera.aceptada')->count());
    }

    public function test_una_oferta_vencida_no_puede_rescatarse_y_se_ofrece_al_siguiente(): void
    {
        config(['operacion.lista_espera' => true]);
        $this->grupo->forceFill(['cupo_maximo' => 1])->save();
        $ocupante = $this->ocupar();
        $primero = $this->nuevoParticipante();
        $segundo = $this->nuevoParticipante();
        $ruta = str_replace('/inscripcion', '/lista-espera', $this->destino());
        $a = $this->solicitar($primero, $ruta);
        $b = $this->solicitar($segundo, $ruta);
        $this->actingAs($this->usuario)->post('/mis-cursos/'.$ocupante->id.'/cancelar', [
            'confirmacion' => '1', 'motivo' => 'Liberación del lugar',
        ])->assertRedirect();
        $this->travel(24)->hours();
        $this->artisan('lista-espera:procesar')->assertSuccessful();
        $this->assertSame(ListaEspera::VENCIDA, $a->fresh()->estado);
        $this->assertSame(ListaEspera::OFRECIDA, $b->fresh()->estado);
        $this->actingAs($primero)->post('/mis-cursos/lista-espera/'.$a->id, ['decision' => 'aceptar'])
            ->assertSessionHas('status', 'La oferta venció y ya no reserva un lugar.');
        $this->assertDatabaseCount('inscripciones', 1);
    }

    private function ocupar(): Inscripcion
    {
        $this->actingAs($this->usuario)->post($this->destino(), ['confirmacion' => '1'])->assertRedirect('/mis-cursos');

        return Inscripcion::sole();
    }

    private function solicitar(User $actor, string $ruta): ListaEspera
    {
        $this->actingAs($actor)->post($ruta)->assertRedirect('/mis-cursos/lista-espera');

        return ListaEspera::where('participante_id', $actor->participante->id)->sole();
    }
}
