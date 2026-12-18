<?php

namespace Tests\Feature;

use App\Models\Inscripcion;
use App\Models\Institucion;
use App\Models\Pago;
use App\Models\Permiso;
use App\Models\Rol;
use App\Models\User;
use App\Models\UsuarioRol;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Support\InscripcionPublicaTestCase;

final class PagosSimuladosHttpTest extends InscripcionPublicaTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['operacion.pagos_simulados' => true]);
        $this->edicion->forceFill(['precio' => '180.00'])->save();
        $this->grupo->forceFill(['cupo_maximo' => 1])->save();
    }

    public function test_el_participante_reserva_y_el_personal_autorizado_confirma_un_solo_pago(): void
    {
        $this->actingAs($this->usuario)->get('/cursos/'.$this->curso->id)->assertSee('Reservar para pago simulado');
        $inscripcion = $this->reservar($this->usuario);
        $this->assertSame('pendiente_pago', $inscripcion->estado);
        $this->assertTrue($inscripcion->reserva_vence_at->equalTo(now()->addHours(24)));
        $this->get('/mis-cursos/'.$inscripcion->id.'/aula')->assertForbidden();
        $ruta = '/mis-cursos/'.$inscripcion->id.'/pago-simulado';
        $this->get($ruta)->assertOk()->assertSee('180.00');
        $this->registrar($inscripcion);
        $this->registrar($inscripcion);
        $pago = Pago::sole();
        $this->assertSame('180.00', $pago->monto);
        $this->assertSame('simulado', $pago->metodo);
        $this->actingAs($this->nuevoParticipante())->get($ruta)->assertNotFound();
        $this->actingAs($this->usuario)->post($this->revision($pago), $this->decision('aprobar'))->assertForbidden();
        $this->actingAs($this->revisor($this->institucion))->get($this->listado())->assertOk()->assertSee('180.00');
        $this->post($this->revision($pago), $this->decision('aprobar'))->assertRedirect($this->listado());
        $this->post($this->revision($pago), $this->decision('aprobar'))->assertRedirect($this->listado());
        $this->assertDatabaseHas('pagos', ['id' => $pago->id, 'estado' => 'verificado']);
        $this->assertDatabaseHas('inscripciones', ['id' => $inscripcion->id, 'estado' => 'confirmada', 'reserva_vence_at' => null]);
        $this->assertSame(1, DB::table('bitacora')->where('accion', 'inscripciones.confirmar')->count());
        $this->actingAs($this->usuario)->get('/mis-cursos/'.$inscripcion->id.'/aula')->assertOk();
    }

    public function test_rechazo_y_expiracion_conservan_historial_sin_renovar_el_cupo(): void
    {
        $inscripcion = $this->reservar($this->usuario);
        $this->registrar($inscripcion);
        $pago = Pago::sole();
        $otra = Institucion::forceCreate(['nombre' => 'Otra institución', 'slug' => 'otra', 'estado' => 'activa']);
        $this->actingAs($this->revisor($otra))->get($this->listado())->assertForbidden();
        $revisor = $this->revisor($this->institucion);
        $this->actingAs($revisor)->post($this->revision($pago), $this->decision('rechazar'))->assertRedirect($this->listado());
        $this->assertDatabaseHas('pagos', ['id' => $pago->id, 'estado' => 'rechazado']);
        $this->actingAs($this->usuario);
        $this->registrar($inscripcion);
        $nuevo = Pago::where('estado', 'pendiente')->sole();
        $this->travel(24)->hours();
        $this->actingAs($revisor)->post($this->revision($nuevo), $this->decision('aprobar'))->assertSessionHasErrors('inscripcion');
        $this->assertDatabaseHas('pagos', ['id' => $nuevo->id, 'estado' => 'pendiente', 'verificado_por' => null]);
        $this->assertSame('pendiente_pago', $inscripcion->fresh()->estado);
        $this->reservar($this->nuevoParticipante());
        $this->assertDatabaseCount('inscripciones', 2);
        $this->assertDatabaseCount('pagos', 2);
    }

    public function test_con_la_bandera_apagada_el_grupo_de_pago_no_reserva_cupo(): void
    {
        config(['operacion.pagos_simulados' => false]);
        $this->actingAs($this->usuario)->post($this->destinoReserva(), ['confirmacion' => '1'])->assertNotFound();
        $this->assertDatabaseCount('inscripciones', 0);
    }

    private function reservar(User $usuario): Inscripcion
    {
        $this->actingAs($usuario)->post($this->destinoReserva(), ['confirmacion' => '1'])->assertRedirect()->assertSessionHasNoErrors();

        return Inscripcion::where('participante_id', $usuario->participante->id)->sole();
    }

    private function destinoReserva(): string
    {
        return '/cursos/'.$this->curso->id.'/grupos/'.$this->grupo->id.'/reserva-pago';
    }

    private function registrar(Inscripcion $inscripcion): void
    {
        $ruta = '/mis-cursos/'.$inscripcion->id.'/pago-simulado';
        $this->post($ruta, ['confirmacion' => '1', 'referencia' => Str::uuid()->toString(), 'monto' => '0.01'])
            ->assertRedirect($ruta)->assertSessionHasNoErrors();
    }

    private function listado(): string
    {
        return '/gestion/'.$this->institucion->id.'/pagos-simulados';
    }

    private function revision(Pago $pago): string
    {
        return $this->listado().'/'.$pago->id.'/revision';
    }

    private function decision(string $decision): array
    {
        return ['decision' => $decision, 'motivo' => 'Comprobación del escenario simulado', 'confirmacion' => '1'];
    }

    private function revisor(Institucion $institucion): User
    {
        $usuario = User::factory()->create(['estado_cuenta' => 'activa']);
        $rol = Rol::where('clave', 'administrador')->first()
            ?? Rol::forceCreate(['clave' => 'administrador', 'nombre' => 'Administrador']);
        $permiso = Permiso::where('clave', 'pagos.verificar')->sole();
        DB::table('rol_permiso')->insertOrIgnore(['rol_id' => $rol->id, 'permiso_id' => $permiso->id]);
        UsuarioRol::forceCreate(['user_id' => $usuario->id, 'rol_id' => $rol->id, 'institucion_id' => $institucion->id]);

        return $usuario;
    }
}
