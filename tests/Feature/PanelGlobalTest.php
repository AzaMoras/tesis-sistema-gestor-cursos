<?php

namespace Tests\Feature;

use App\Http\Middleware\ReautenticacionGlobalReciente;
use App\Models\Rol;
use App\Models\User;
use App\Services\AdministracionGlobalService;
use App\Services\Soporte\RevocacionAcceso;
use App\Services\SuperadministradoresService;
use Illuminate\Support\Facades\DB;
use Tests\Support\ServiceTestCase;

final class PanelGlobalTest extends ServiceTestCase
{
    private User $global;

    private string $clave;

    protected function setUp(): void
    {
        parent::setUp();
        $this->clave = 'Aa1!'.bin2hex(random_bytes(16));
        $this->global = app(SuperadministradoresService::class)
            ->inicializar('Administración de prueba', 'panel-global@example.test', $this->clave, $this->clave);
    }

    public function test_panel_y_navegacion_exigen_rol_global_y_calculan_indicadores_reales(): void
    {
        $this->get(route('superadministracion.inicio'))->assertRedirect(route('login'));
        $this->actingAs($this->admin)->get(route('superadministracion.inicio'))->assertForbidden();
        $this->get(route('superadministracion.historial'))->assertForbidden();
        $this->get(route('superadministracion.cuentas.detalle', $this->global))->assertForbidden();
        $this->get(route('cuenta'))->assertDontSee(route('superadministracion.inicio'));

        $this->actingAs($this->global)->get(route('cuenta'))->assertSee(route('superadministracion.inicio'));
        $this->get(route('superadministracion.inicio'))->assertOk()->assertSee('Administración global')
            ->assertViewHas('indicadores', fn (array $indicadores) => array_column($indicadores, 1) === [3, 3, 2, 1])
            ->assertSee('Alta inicial de Superadministrador');
    }

    public function test_directorio_pagina_y_combina_rol_e_institucion_en_la_misma_asignacion(): void
    {
        $coordinador = $this->userWithRole('coordinador');
        $coordinador->update(['name' => 'Persona buscada']);
        $this->assign($coordinador, 'administrador');
        $this->assign($coordinador, 'instructor', $this->otraInstitucion);
        User::factory()->count(14)->create(['name' => 'Persona buscada', 'estado_cuenta' => 'activa']);
        User::factory()->create(['name' => 'Cuenta % literal', 'estado_cuenta' => 'activa']);

        $ruta = route('superadministracion.cuentas.index');
        $this->actingAs($this->global)->get($ruta.'?q=BUSCADA')
            ->assertOk()->assertViewHas('usuarios', fn ($usuarios) => $usuarios->total() === 15 && $usuarios->count() === 12)
            ->assertSee('q=BUSCADA');
        $this->get($ruta.'?q=BUSCADA&page=2')->assertOk()
            ->assertViewHas('usuarios', fn ($usuarios) => $usuarios->currentPage() === 2 && $usuarios->count() === 3);
        $this->get($ruta.'?q=%25')->assertOk()->assertViewHas('usuarios', fn ($usuarios) => $usuarios->total() === 1);
        $this->get($ruta.'?rol=coordinador&institucion='.$this->otraInstitucion->id)
            ->assertOk()->assertViewHas('usuarios', fn ($usuarios) => $usuarios->total() === 0);
        $this->get($ruta.'?rol=coordinador&institucion='.$this->institucion->id)
            ->assertOk()->assertViewHas('usuarios', fn ($usuarios) => $usuarios->sole()->is($coordinador)
                && (int) $usuarios->sole()->instituciones_count === 2);
        $this->get($ruta.'?rol='.Rol::SUPERADMINISTRADOR)->assertOk()
            ->assertViewHas('usuarios', fn ($usuarios) => $usuarios->sole()->is($this->global));
    }

    public function test_formularios_html_reautentican_y_designan_administradores(): void
    {
        $cuenta = $this->participante->usuario;
        $seleccion = route('superadministracion.cuentas.index', ['designar_en' => $this->otraInstitucion->id]);
        $previa = route('superadministracion.roles.institucional.confirmar', [$this->otraInstitucion, $cuenta, 'administrador', 'asignar']);
        $asignar = route('superadministracion.roles.institucional.asignar', [$this->otraInstitucion, $cuenta, 'administrador']);
        $detalle = route('superadministracion.instituciones.detalle', $this->otraInstitucion);
        $this->actingAs($this->global)->get($seleccion)->assertOk()->assertSee($previa);
        $this->get($previa)->assertOk()->assertSee('name="current_password"', false);
        $this->from($previa)->post($asignar, ['confirmacion' => '1', 'current_password' => 'incorrecta'])
            ->assertRedirect($previa)->assertSessionHasErrors('current_password')->assertSessionMissing('_old_input.current_password');
        $this->from($previa)->post($asignar, ['confirmacion' => '1', 'current_password' => $this->clave])
            ->assertRedirect($detalle)->assertSessionHas(ReautenticacionGlobalReciente::CLAVE.'.usuario', $this->global->id);
        $this->get($detalle)->assertOk()->assertSee($cuenta->email)->assertSee('Revocar');
        $this->get($previa)->assertOk()->assertDontSee('name="current_password"', false);

        $revocar = route('superadministracion.roles.institucional.revocar', [$this->otraInstitucion, $cuenta, 'administrador']);
        $this->delete($revocar, ['motivo' => 'Cambio de funciones', 'confirmacion' => '1'])->assertRedirect($detalle);
        $this->get($detalle)->assertOk()->assertDontSee($cuenta->email);
        $this->assertDatabaseHas('bitacora', ['accion' => 'superadministracion.rol_institucional_revocar']);
    }

    public function test_formulario_protege_propia_cuenta_y_muestra_operaciones_disponibles(): void
    {
        $this->actingAs($this->global)->get(route('superadministracion.cuentas.detalle', $this->global))
            ->assertOk()->assertDontSee('Desactivar cuenta')->assertDontSee('Revocar Superadministrador');
        $this->get(route('superadministracion.cuentas.confirmar', [$this->global, 'desactivar']))->assertForbidden();
        $cuenta = $this->participante->usuario;
        $previa = route('superadministracion.cuentas.confirmar', [$cuenta, 'desactivar']);
        $this->get($previa)->assertOk()->assertSee($cuenta->email)->assertSee('name="motivo"', false);
        $this->from($previa)->post(route('superadministracion.cuentas.desactivar', $cuenta),
            ['confirmacion' => 1, 'motivo' => 'Baja de prueba', 'current_password' => $this->clave])
            ->assertRedirect(route('superadministracion.cuentas.detalle', $cuenta));
        self::assertSame(1, $cuenta->fresh()->version_acceso);
        $this->get(route('superadministracion.cuentas.detalle', $cuenta))->assertOk()->assertSee('Activar cuenta');
    }

    public function test_historial_filtra_ambito_y_presenta_motivo_sin_exponer_carga_de_auditoria(): void
    {
        app(AdministracionGlobalService::class)->cambiarEstado($this->global, $this->admin->id, false, '<b>Motivo de prueba</b>');
        DB::table('bitacora')->insert([
            'institucion_id' => $this->institucion->id, 'usuario_id' => $this->admin->id, 'accion' => 'registro.interno',
            'entidad' => 'solicitudes', 'registro_id' => 5, 'fecha_accion' => now(),
            'detalles_json' => json_encode(['dato_privado' => 'Detalle privado fuera de la tabla']),
        ]);
        $ruta = route('superadministracion.historial');
        $this->actingAs($this->global)->get($ruta.'?ambito=global')
            ->assertOk()->assertViewHas('actividad', fn ($actividad) => $actividad->total() === 2)
            ->assertSee('Desactivación global de cuenta')->assertSee('&lt;b&gt;Motivo de prueba&lt;/b&gt;', false)
            ->assertDontSee('<b>Motivo de prueba</b>', false);
        $this->get($ruta.'?ambito='.$this->institucion->id)
            ->assertOk()->assertViewHas('actividad', fn ($actividad) => $actividad->total() === 1)
            ->assertDontSee('Detalle privado fuera de la tabla');
    }

    public function test_contrasena_html_comparte_el_limite_de_reautenticacion(): void
    {
        $this->actingAs($this->global)->withSession([RevocacionAcceso::VERSION_SESION => 0]);
        $ruta = route('superadministracion.instituciones.crear');
        $datos = ['nombre' => 'Bloqueada', 'slug' => 'bloqueada', 'confirmacion' => '1', 'current_password' => 'incorrecta'];
        for ($intento = 0; $intento < 5; $intento++) {
            $this->post($ruta, $datos)->assertSessionHasErrors('current_password');
        }
        $this->postJson(route('superadministracion.reautenticar'), ['current_password' => $this->clave])->assertTooManyRequests();
        $this->assertDatabaseMissing('instituciones', ['slug' => 'bloqueada']);
    }
}
