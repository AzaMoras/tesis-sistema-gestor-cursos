<?php

namespace Tests\Feature;

use App\Models\Bitacora;
use App\Models\Inactivo;
use App\Models\Instructor;
use App\Models\User;
use App\Services\AdministracionUsuariosService;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Support\Carbon;
use Tests\Support\ServiceTestCase;

class GestionUsuariosHttpTest extends ServiceTestCase
{
    public function test_administrador_de_cuentas_entra_desde_mi_cuenta_sin_el_permiso_de_oferta(): void
    {
        $this->administrador();
        $this->otraInstitucion->forceFill(['nombre' => 'Institución ajena'])->save();
        $this->get('/mi-cuenta')->assertOk()->assertSee('Panel de gestión');
        $this->get('/gestion')->assertOk()->assertSee($this->institucion->nombre)->assertDontSee($this->otraInstitucion->nombre)
            ->assertSee($this->ruta('panel'), false);
        $this->get($this->ruta('panel'))->assertOk()->assertSee('Administrador institucional')->assertSee('Cuentas vinculadas')
            ->assertSee('Usuarios y accesos')->assertSee('Historial administrativo')->assertSee('data-theme-toggle', false)
            ->assertDontSee($this->ruta('cursos.index'), false);
        $this->get($this->ruta('cursos.index'))->assertForbidden();
        $this->get($this->ruta('usuarios.index'))->assertOk()->assertSee($this->participante->usuario->email);
        $this->get(route('gestion.panel', $this->otraInstitucion))->assertForbidden();
    }

    public function test_coordinador_usa_rutas_academicas_y_no_administra_cuentas_aunque_su_rol_reciba_el_permiso(): void
    {
        $actor = $this->userWithRole('coordinador');
        $this->grant($actor, 'cursos.gestionar', role: 'coordinador');
        $this->grant($actor, 'inscripciones.gestionar', role: 'coordinador');
        $this->grant($actor, AdministracionUsuariosService::PERMISO, role: 'coordinador');
        $this->actingAs($actor)->get($this->ruta('panel'))->assertOk()->assertSee('Coordinador académico')
            ->assertSee($this->ruta('contenido.index'), false)->assertSee($this->ruta('grupos.index').'#listado-grupos', false)
            ->assertDontSee('Usuarios y accesos')->assertDontSee('Historial administrativo')->assertDontSee('Instructores y sesiones');
        $this->get($this->ruta('grupos.index'))->assertOk()->assertSee(route('gestion.grupos.show', [$this->institucion, $this->grupo]).'#inscripciones-grupo', false);
        $this->get($this->ruta('usuarios.index'))->assertForbidden();
        $this->get($this->ruta('historial'))->assertForbidden();
        $this->post($this->ruta('usuarios.store'), ['nombre' => 'Sin permiso'])->assertForbidden();
    }

    public function test_listado_filtra_pagina_y_conserva_cuentas_suspendidas_o_historicas_sin_cruzar_instituciones(): void
    {
        $this->administrador();
        $suspendido = $this->userWithRole('coordinador');
        $suspendido->forceFill(['name' => 'Coordinación suspendida'])->save();
        $historico = $this->participant()->usuario;
        $historico->forceFill(['name' => 'Registro histórico'])->save();
        $externo = $this->userWithRole('coordinador', $this->otraInstitucion);
        $externo->forceFill(['name' => 'Coordinación ajena'])->save();
        $pendiente = $this->userWithRole('coordinador');
        $pendiente->forceFill(['estado_cuenta' => 'pendiente'])->save();
        $servicio = app(AdministracionUsuariosService::class);
        $servicio->suspenderAcceso($this->admin, $this->institucion->id, $suspendido->id, 'Pausa.');
        $servicio->revocarRol($this->admin, $this->institucion->id, $historico->id, 'participante', 'Fin de acceso.');
        for ($i = 0; $i < 13; $i++) {
            $this->userWithRole('coordinador');
        }

        $this->get($this->ruta('usuarios.index'))->assertOk()->assertSee('Página 1 de 2')->assertDontSee($externo->email);
        $this->get($this->ruta('usuarios.index').'?q='.urlencode(strtoupper($suspendido->email)).'&rol=coordinador&acceso=suspendido')
            ->assertOk()->assertSee($suspendido->name)->assertDontSee($historico->email);
        $this->get($this->ruta('usuarios.index').'?acceso=sin_roles_vigentes')->assertOk()->assertSee('Registro histórico')->assertSee('Participante (revocado)');
        $this->get($this->ruta('usuarios.index').'?acceso=vigente&q='.urlencode($pendiente->email))->assertOk()->assertSee('Sin usuarios que coincidan');
        $this->get($this->ruta('usuarios.show', $pendiente->id))->assertOk()->assertSee('Bloqueado por estado global');
        $this->get($this->ruta('usuarios.index').'?q=no-existe')->assertOk()->assertSee('Sin usuarios que coincidan');
        $this->get($this->ruta('usuarios.index').'?rol=administrador')->assertRedirect($this->ruta('usuarios.index'))->assertSessionHasErrors('rol');
        $this->get($this->ruta('usuarios.show', $externo->id))->assertNotFound();
    }

    public function test_alta_valida_confirmacion_especialidad_y_campos_y_provisiona_solo_personal_nuevo(): void
    {
        config(['invitaciones.enabled' => true]);
        $this->administrador();
        $this->role('instructor');
        $this->role('coordinador');
        $url = $this->ruta('usuarios.store');
        $datos = ['nombre' => 'Instructor Nuevo', 'correo' => ' DOCENTE@EXAMPLE.TEST ', 'rol' => 'instructor'];
        $this->get($this->ruta('usuarios.create'))->assertOk()->assertSee('name="confirmacion"', false)
            ->assertSee('validas el perfil docente en esta institución')->assertDontSee('name="password"', false);
        $this->postJson($url, $datos)->assertUnprocessable()->assertJsonValidationErrors(['confirmacion', 'especialidad']);
        $this->postJson($url, $datos + ['confirmacion' => '1', 'especialidad' => 'Sistemas', 'institucion_id' => $this->otraInstitucion->id, 'estado_cuenta' => 'activa'])
            ->assertUnprocessable()->assertJsonValidationErrors('solicitud');
        $this->post($url, $datos + ['confirmacion' => '1', 'especialidad' => 'Sistemas'])->assertRedirect();
        $docente = User::where('email', 'docente@example.test')->sole();
        $this->get($this->ruta('usuarios.show', $docente->id))->assertOk()->assertSee('Instructor Nuevo')->assertSee('Solo lectura');
        self::assertSame('validado', $docente->instructor->estado_validacion);
        self::assertNull($docente->email_verified_at);
        self::assertSame('Sistemas', $docente->instructor->especialidad);
        self::assertFalse($docente->rolesEnInstitucion($this->otraInstitucion->id)->exists());
        $this->postJson($url, $datos + ['confirmacion' => '1', 'especialidad' => 'Sistemas'])->assertUnprocessable()->assertJsonValidationErrors('correo');
        $this->post($url, ['nombre' => 'Enlace académico', 'correo' => 'coord@example.test', 'rol' => 'coordinador', 'confirmacion' => '1'])->assertRedirect();
        $this->assertDatabaseHas('users', ['email' => 'coord@example.test']);
    }

    public function test_la_confirmacion_docente_es_explicita_y_el_historial_filtra_por_institucion(): void
    {
        $this->administrador();
        $this->role('instructor');
        $usuario = $this->participante->usuario;
        $perfil = $this->record(Instructor::class, ['user_id' => $usuario->id, 'especialidad' => 'Historia']);
        $url = $this->accion($usuario, 'asignar');
        $this->get($url)->assertOk()->assertSee('Al confirmar el rol Instructor, validas su perfil docente en esta institución.');
        $this->postJson($url, ['rol' => 'instructor'])->assertUnprocessable()->assertJsonValidationErrors('confirmacion');
        self::assertSame('pendiente', $perfil->fresh()->estado_validacion);
        $this->post($url, ['rol' => 'instructor', 'confirmacion' => '1'])->assertRedirect();
        self::assertSame('validado', $perfil->fresh()->estado_validacion);
        self::assertSame($this->admin->id, $perfil->fresh()->validado_por);

        $filtro = '?accion='.AdministracionUsuariosService::VALIDACION_INSTRUCTOR;
        $this->get($this->ruta('historial').$filtro)->assertOk()
            ->assertSee('Validación de instructor')->assertSee($usuario->name)->assertSee($this->admin->name);
        $externo = $this->userWithRole('administrador', $this->otraInstitucion);
        $this->actingAs($externo)->get(route('gestion.historial', $this->otraInstitucion).$filtro)->assertOk()
            ->assertSee('Sin operaciones que coincidan')->assertDontSee($usuario->name);
    }

    public function test_produccion_oculta_el_alta_y_el_get_directo_esta_protegido(): void
    {
        $this->administrador();
        $this->app->detectEnvironment(fn () => 'production');
        $this->get($this->ruta('usuarios.index'))->assertOk()->assertDontSee($this->ruta('usuarios.create'), false);
        $this->get($this->ruta('usuarios.create'))->assertForbidden();
    }

    public function test_mutaciones_http_conservan_cuenta_global_y_reactivacion_no_repone_roles_revocados(): void
    {
        $this->administrador();
        $this->role('coordinador');
        $usuario = $this->participante->usuario;
        $this->assign($usuario, 'instructor', $this->otraInstitucion);
        $atributos = $usuario->fresh()->getRawOriginal();
        $detalle = $this->ruta('usuarios.show', $usuario->id);
        $this->get($this->accion($usuario, 'asignar'))->assertOk()->assertSee('Confirmo esta operación');
        $this->post($this->accion($usuario, 'asignar'), ['rol' => 'coordinador', 'confirmacion' => '1'])->assertRedirect($detalle);
        $this->postJson($this->accion($usuario, 'revocar'), ['rol' => 'coordinador', 'confirmacion' => '1'])->assertUnprocessable()->assertJsonValidationErrors('motivo');
        $this->post($this->accion($usuario, 'revocar'), ['rol' => 'coordinador', 'confirmacion' => '1', 'motivo' => 'Fin de coordinación.'])->assertRedirect($detalle);

        $this->postJson($this->accion($usuario, 'suspender'), ['confirmacion' => '1', 'motivo' => 'Pausa.', 'email' => 'ajeno@example.test'])
            ->assertUnprocessable()->assertJsonValidationErrors('solicitud');
        $this->post($this->accion($usuario, 'suspender'), ['confirmacion' => '1', 'motivo' => 'Pausa.'])->assertRedirect($detalle);
        $this->get($detalle)->assertOk()->assertSee('Suspendido')->assertSee('Fin de coordinación.')
            ->assertSee('Suspensión activa')->assertSee('Rol revocado')->assertDontSee('Baja vigente')->assertDontSee('Instructor');
        $this->get($this->accion($usuario, 'reactivar'))->assertOk()->assertSee('Los roles previamente revocados siguen revocados')
            ->assertSeeInOrder(['Roles que seguirán revocados', 'Coordinador académico'])->assertDontSee('name="motivo"', false);
        $this->post($this->accion($usuario, 'reactivar'), ['confirmacion' => '1'])->assertRedirect($detalle);
        self::assertFalse(Inactivo::suspensionesDeAcceso($this->institucion->id, $usuario->id)->exists());
        self::assertSame(['participante'], $usuario->rolesEnInstitucion($this->institucion->id)->pluck('clave')->all());
        self::assertSame($atributos, $usuario->fresh()->getRawOriginal());
        $this->assertDatabaseCount('bitacora', 4);
    }

    public function test_acciones_directas_protegen_la_cuenta_propia_y_registros_ajenos_y_exigen_csrf(): void
    {
        $this->administrador();
        $ajeno = $this->userWithRole('coordinador', $this->otraInstitucion);
        $datos = ['confirmacion' => '1', 'motivo' => 'Motivo de prueba.'];
        $this->get($this->accion($this->admin, 'suspender'))->assertForbidden();
        $this->post($this->accion($this->admin, 'suspender'), $datos)->assertForbidden();
        $this->post($this->accion($ajeno, 'suspender'), $datos)->assertNotFound();
        $this->post($this->accion($this->participante->usuario, 'eliminar'), $datos)->assertNotFound();
        $this->assertDatabaseCount('inactivos', 0);

        $this->app->bind(PreventRequestForgery::class, fn ($app) => new class($app, $app['encrypter']) extends PreventRequestForgery
        {
            protected function runningUnitTests()
            {
                return false;
            }
        });
        $usuario = $this->participante->usuario;
        $url = $this->accion($usuario, 'suspender');
        $this->get($url)->assertOk()->assertSee('name="_token"', false);
        $this->post($url, $datos)->assertStatus(419);
        $this->post($url, $datos + ['_token' => session()->token()])->assertRedirect($this->ruta('usuarios.show', $usuario->id));
    }

    public function test_historial_filtra_fecha_y_operacion_y_limita_detalles_a_la_institucion(): void
    {
        $this->administrador();
        $usuario = $this->participante->usuario;
        $this->post($this->accion($usuario, 'suspender'), ['confirmacion' => '1', 'motivo' => 'Motivo autorizado.'])->assertRedirect();
        $this->record(Bitacora::class, ['institucion_id' => $this->otraInstitucion->id, 'usuario_id' => $this->admin->id,
            'accion' => 'usuarios.crear_personal', 'entidad' => 'users', 'registro_id' => $usuario->id,
            'detalles_json' => ['rol' => 'PARTICULAR_DE_OTRA_INSTITUCION'], 'fecha_accion' => now()]);
        $this->record(Bitacora::class, ['institucion_id' => $this->institucion->id, 'usuario_id' => $this->admin->id,
            'accion' => 'usuarios.rol_asignar', 'entidad' => 'usuario_rol', 'registro_id' => 17,
            'detalles_json' => ['usuario_id' => $usuario->id, 'rol' => 'instructor', 'token' => 'OMITIR_DE_LA_VISTA'], 'fecha_accion' => now()]);
        $url = $this->ruta('historial');
        $this->get($url)->assertOk()->assertSee('Asignación de rol')->assertSee('Suspensión de acceso')->assertSee('Motivo autorizado.')
            ->assertDontSee('PARTICULAR_DE_OTRA_INSTITUCION')->assertDontSee('OMITIR_DE_LA_VISTA');
        $this->get($url.'?accion=usuarios.acceso_suspender&desde=2026-10-27&hasta=2026-10-27')->assertOk()->assertSee('Motivo autorizado.')
            ->assertDontSee('Instructor');
        $this->get($url.'?desde=2026-11-01')->assertOk()->assertSee('Sin operaciones que coincidan');
        $this->get($url.'?desde=2026-11-01&hasta=2026-10-01')->assertRedirect($url)->assertSessionHasErrors('hasta');
    }

    public function test_historial_muestra_hora_de_mexico_y_filtra_por_dias_locales_con_escrituras_en_utc(): void
    {
        $this->administrador();
        $usuario = $this->participante->usuario;
        $bitacora = [
            'institucion_id' => $this->institucion->id, 'usuario_id' => $this->admin->id,
            'accion' => 'usuarios.rol_asignar', 'entidad' => 'usuario_rol', 'registro_id' => 17,
            'detalles_json' => ['usuario_id' => $usuario->id, 'rol' => 'instructor'],
        ];
        foreach (['2026-10-27 05:59:59', '2026-10-27 06:00:00', '2026-10-28 06:00:00'] as $fechaUtc) {
            $this->record(Bitacora::class, $bitacora + ['fecha_accion' => $fechaUtc]);
        }
        $this->travelTo(Carbon::parse('2026-10-28 05:59:59', 'UTC'));
        $this->post($this->accion($usuario, 'suspender'), ['confirmacion' => '1', 'motivo' => 'Suspensión de fin de día.'])->assertRedirect();
        $this->assertDatabaseHas('bitacora', ['accion' => 'usuarios.acceso_suspender', 'fecha_accion' => '2026-10-28 05:59:59']);

        $this->get($this->ruta('historial').'?desde=2026-10-27&hasta=2026-10-27')->assertOk()
            ->assertSee('America/Mexico_City')
            ->assertSee('datetime="2026-10-27T00:00:00-06:00"', false)->assertSee('27/10/2026 00:00')
            ->assertSee('datetime="2026-10-27T23:59:59-06:00"', false)->assertSee('27/10/2026 23:59')
            ->assertDontSee('datetime="2026-10-26T23:59:59-06:00"', false)
            ->assertDontSee('datetime="2026-10-28T00:00:00-06:00"', false);
        $this->get($this->ruta('panel'))->assertOk()->assertSee('27/10/2026 23:59');
        $this->get($this->ruta('usuarios.show', $usuario->id))->assertOk()->assertSee('27/10/2026 23:59');
    }

    private function administrador(): void
    {
        $this->grant($this->admin, AdministracionUsuariosService::PERMISO);
        $this->actingAs($this->admin);
    }

    private function ruta(string $nombre, int ...$parametros): string
    {
        return route('gestion.'.$nombre, [$this->institucion, ...$parametros]);
    }

    private function accion(User $usuario, string $accion): string
    {
        return route('gestion.usuarios.confirmar', [$this->institucion, $usuario, $accion]);
    }
}
