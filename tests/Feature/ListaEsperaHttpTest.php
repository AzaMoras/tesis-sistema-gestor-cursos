<?php

namespace Tests\Feature;

use App\Models\Bitacora;
use App\Models\Inscripcion;
use App\Models\ListaEspera;
use App\Models\Permiso;
use App\Models\Rol;
use App\Models\RolPermiso;
use App\Models\User;
use App\Models\UsuarioRol;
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

    public function test_cierra_la_espera_en_el_plazo_y_respeta_ofertas_e_inscripciones(): void
    {
        config(['operacion.lista_espera' => true, 'operacion.pagos_simulados' => true]);
        $confirmada = $this->ocupar()->fresh();
        $this->grupo->forceFill(['cupo_maximo' => 3])->save();
        $this->edicion->forceFill(['cierre_inscripciones_at' => now()->addMinute()])->save();
        $reserva = $this->grupo->inscripciones()->forceCreate([
            'participante_id' => $this->nuevoParticipante()->participante->id, 'estado' => 'pendiente_pago',
            'precio_acordado' => '100.00', 'reserva_vence_at' => now()->addHour(),
        ])->fresh();
        $ofertado = $this->nuevoParticipante();
        $oferta = $this->grupo->listaEspera()->forceCreate([
            'participante_id' => $ofertado->participante->id, 'posicion' => 1,
            'fecha_solicitud' => now()->subHour(), 'estado' => ListaEspera::OFRECIDA,
            'oferta_enviada_at' => now(), 'oferta_vence_at' => now()->addHours(2),
        ])->fresh();
        $espera = $this->solicitar($this->nuevoParticipante(), str_replace('/inscripcion', '/lista-espera', $this->destino()));

        $this->artisan('lista-espera:procesar')->assertSuccessful();
        self::assertSame(ListaEspera::ESPERANDO, $espera->fresh()->estado);
        $this->travel(1)->minutes();
        $this->artisan('lista-espera:procesar')->assertSuccessful();
        $this->comprobarVencimiento($espera);
        foreach ([$oferta, $confirmada, $reserva] as $registro) {
            self::assertSame($registro->getAttributes(), $registro->fresh()->getAttributes());
        }
        $this->actingAs($ofertado)->post('/mis-cursos/lista-espera/'.$oferta->id, ['decision' => 'aceptar'])
            ->assertSessionHasErrors(['edicion' => 'El plazo de inscripción ya cerró.']);
        self::assertSame(ListaEspera::OFRECIDA, $oferta->fresh()->estado);

        $admin = User::factory()->create(['estado_cuenta' => 'activa']);
        $rol = Rol::forceCreate(['clave' => 'administrador', 'nombre' => 'Administrador']);
        $permiso = Permiso::forceCreate(['clave' => 'cursos.gestionar']);
        RolPermiso::forceCreate(['rol_id' => $rol->id, 'permiso_id' => $permiso->id]);
        UsuarioRol::forceCreate(['user_id' => $admin->id, 'rol_id' => $rol->id, 'institucion_id' => $this->institucion->id]);
        $url = '/gestion/'.$this->institucion->id.'/grupos/'.$this->grupo->id;
        $datos = ['motivo' => 'Terminó la captación.', 'confirmacion' => '1'];
        $this->travelTo($reserva->reserva_vence_at);
        $this->actingAs($admin)->post($url.'/desactivar', $datos)
            ->assertSessionHasErrors(['estado' => 'El grupo tiene solicitudes activas en la lista de espera.']);
        self::assertSame(ListaEspera::OFRECIDA, $oferta->fresh()->estado);
        $this->travelTo($oferta->oferta_vence_at);
        $this->artisan('lista-espera:procesar')->assertSuccessful();
        self::assertSame(ListaEspera::VENCIDA, $oferta->fresh()->estado);
        self::assertSame([], Bitacora::where('accion', 'lista_espera.vencida')->where('registro_id', $oferta->id)->sole()->detalles_json);
        $this->post($url.'/desactivar', $datos)->assertRedirect($url);
        self::assertSame('inactiva', $this->grupo->fresh()->estado);
        $this->assertDatabaseCount('inscripciones', 2);
    }

    public function test_cierra_por_fecha_final_aunque_el_comando_se_ejecute_con_la_lista_desactivada(): void
    {
        config(['operacion.lista_espera' => false, 'operacion.pagos_simulados' => false]);
        $this->edicion->forceFill(['cierre_inscripciones_at' => null, 'fecha_fin' => today()])->save();
        $espera = $this->grupo->listaEspera()->forceCreate([
            'participante_id' => $this->usuario->participante->id, 'posicion' => 1,
            'estado' => ListaEspera::ESPERANDO, 'fecha_solicitud' => now(),
        ])->fresh();
        $this->artisan('lista-espera:procesar')->assertSuccessful();
        self::assertSame(ListaEspera::ESPERANDO, $espera->fresh()->estado);
        $this->travelTo(today()->addDay());
        $this->artisan('lista-espera:procesar')->assertSuccessful();
        $this->comprobarVencimiento($espera);
    }

    private function comprobarVencimiento(ListaEspera $espera): void
    {
        $vencida = $espera->fresh();
        self::assertSame(ListaEspera::VENCIDA, $vencida->estado);
        self::assertSame($espera->posicion, $vencida->posicion);
        foreach (['fecha_solicitud', 'oferta_enviada_at', 'oferta_vence_at'] as $campo) {
            self::assertSame($espera->getRawOriginal($campo), $vencida->getRawOriginal($campo));
        }
        $this->artisan('lista-espera:procesar')->assertSuccessful();
        self::assertSame($vencida->getAttributes(), $espera->fresh()->getAttributes());
        $bitacora = Bitacora::where('accion', 'lista_espera.vencida')->where('registro_id', $espera->id)->sole();
        self::assertNull($bitacora->usuario_id);
        self::assertSame(['motivo' => 'plazo_inscripcion_concluido'], $bitacora->detalles_json);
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
