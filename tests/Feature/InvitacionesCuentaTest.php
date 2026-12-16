<?php

namespace Tests\Feature;

use App\Jobs\EnviarInvitacionCuenta;
use App\Models\Bitacora;
use App\Models\User;
use App\Services\AdministracionGlobalService;
use App\Services\AdministracionUsuariosService;
use App\Services\InvitacionesCuenta;
use App\Services\Soporte\CorreoDeCuenta;
use App\Services\Soporte\CuotasRecuperacion;
use App\Services\Soporte\RevocacionAcceso;
use App\Services\SuperadministradoresService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Mail\Events\MessageSending;
use Illuminate\Mail\Transport\ArrayTransport;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Tests\Support\ServiceTestCase;

final class InvitacionesCuentaTest extends ServiceTestCase
{
    private const CLAVE = 'ClaveDeEnsayo!395';

    protected function setUp(): void
    {
        parent::setUp();
        config([
            'app.url' => 'http://aula.example.test',
            'invitaciones.enabled' => true,
            'auth.verification.enabled' => false,
            'mail.mailers.recuperacion' => ['transport' => 'array'],
        ]);
        $this->grant($this->admin, AdministracionUsuariosService::PERMISO);
        $this->role('coordinador');
    }

    public function test_panel_institucional_muestra_estados_y_reenvia_solo_con_confirmacion_y_permiso(): void
    {
        $usuario = $this->alta();
        $institucion = $this->institucion;
        $detalle = route('gestion.usuarios.show', [$institucion, $usuario]);
        $reenvio = route('gestion.usuarios.confirmar', [$institucion, $usuario, 'reenviar-invitacion']);
        $this->trabajar();
        self::assertNotEmpty($this->bandeja()->messages()->sole()->getOriginalMessage()->getHtmlBody());

        $this->actingAs($this->admin)->get($detalle)->assertOk()->assertSee('Pendiente de activación')
            ->assertSee('Invitación vigente')->assertSee($reenvio, false);
        $this->get(route('gestion.usuarios.index', $institucion))->assertOk()->assertSee('Invitación vigente');
        $this->get($reenvio)->assertOk()->assertSee('Correo de destino')->assertSee($usuario->email)->assertSee('12 horas');
        $this->postJson($reenvio)->assertUnprocessable()->assertJsonValidationErrors('confirmacion');
        $otra = $this->userWithRole('administrador', $this->otraInstitucion);
        $this->assign($usuario, 'coordinador', $this->otraInstitucion);
        $ajeno = route('gestion.usuarios.confirmar', [$this->otraInstitucion, $usuario, 'reenviar-invitacion']);
        $this->actingAs($otra)->postJson($ajeno, ['confirmacion' => true])->assertForbidden();
        $this->travel(12)->hours();
        $this->actingAs($this->admin)->get($detalle)->assertOk()->assertSee('Invitación vencida');
        $this->post($reenvio, ['confirmacion' => true])->assertRedirect($detalle);
        $this->get($detalle)->assertOk()->assertSee('Invitación en proceso de envío');
        config(['invitaciones.emisiones_cuenta' => 1]);
        $this->postJson($reenvio, ['confirmacion' => true])->assertUnprocessable()->assertJsonValidationErrors('invitacion');
        $codigo = $this->codigo($usuario);
        self::assertTrue($this->aceptar($codigo));
    }

    public function test_panel_global_exige_reautenticacion_y_la_bandera_no_permite_el_alta_provisional(): void
    {
        $actor = $this->superadministrador();
        $cuenta = app(AdministracionUsuariosService::class)->crearCuentaDesdeGlobal($actor, 'Cuenta de ensayo', 'bloque57@example.test');
        $codigo = $this->codigo($cuenta);
        $base = '/administracion-global/cuentas/'.$cuenta->id;
        $this->actingAs($actor)->get($base)->assertOk()->assertSee('Pendiente de activación')
            ->assertSee('Reenviar invitación')->assertDontSee('Activar cuenta');
        $this->get('/administracion-global/cuentas?estado=pendiente_activacion')->assertOk()->assertSee($cuenta->email);
        $this->get($base.'/confirmar/reenviar-invitacion')->assertOk();
        $this->postJson($base.'/reenviar-invitacion', ['confirmacion' => true])->assertStatus(423);
        $this->postJson('/administracion-global/reautenticar', ['current_password' => self::CLAVE])->assertNoContent();
        $this->postJson($base.'/reenviar-invitacion', ['confirmacion' => true])->assertNoContent();
        self::assertFalse($this->aceptar($codigo));
        config(['invitaciones.enabled' => false, 'recuperacion.enabled' => true]);
        $this->postJson('/administracion-global/cuentas', ['nombre' => 'Alta bloqueada', 'correo' => 'bloqueada@example.test', 'confirmacion' => true])->assertForbidden();
        $this->postJson($base.'/reenviar-invitacion', ['confirmacion' => true])->assertForbidden();
        $this->postJson($base.'/activar', ['confirmacion' => true])->assertUnprocessable()->assertJsonValidationErrors('estado');
        $this->postJson($base.'/desactivar', ['confirmacion' => true, 'motivo' => 'Pausa de prueba'])->assertNoContent();
        $this->get($base)->assertOk()->assertSee('Levantar suspensión')->assertDontSee('Reenviar invitación');
        $this->postJson($base.'/activar', ['confirmacion' => true])->assertNoContent();
        self::assertSame('pendiente', $cuenta->fresh()->estado_cuenta);
        self::assertTrue($cuenta->fresh()->activacion_pendiente);
        self::assertFalse($this->aceptar($this->codigo($cuenta)));
        $this->actingAs($this->admin)->withSession([RevocacionAcceso::VERSION_SESION => 0])
            ->postJson(route('gestion.usuarios.store', $this->institucion), ['nombre' => 'Alta bloqueada', 'correo' => 'bloqueada@example.test', 'rol' => 'coordinador', 'confirmacion' => true])
            ->assertForbidden();
        $this->assertDatabaseMissing('users', ['email' => 'bloqueada@example.test']);
    }

    public function test_agotamiento_del_worker_marca_pendiente_de_reenvio_y_no_filtra_el_error(): void
    {
        $usuario = $this->alta();
        $codigo = $this->codigo($usuario);
        Event::listen(MessageSending::class, static function () use ($codigo): void {
            throw new RuntimeException('Error de prueba que contiene '.$codigo);
        });
        for ($i = 0; $i < 3; $i++) {
            $this->trabajar();
            $this->travel(60)->seconds();
        }
        $fallido = DB::table('failed_jobs')->sole();
        self::assertStringNotContainsString($codigo, $fallido->exception.$fallido->payload);
        self::assertFalse($this->aceptar($codigo));
        $this->actingAs($this->admin)->get(route('gestion.usuarios.show', [$this->institucion, $usuario]))
            ->assertOk()->assertSee('Pendiente de reenvío');
        $this->assertDatabaseHas('bitacora', ['accion' => 'invitaciones.revocar', 'institucion_id' => $this->institucion->id]);
    }

    public function test_el_enlace_usa_fragmento_y_solo_un_post_csrf_activa_y_verifica(): void
    {
        $usuario = $this->alta();
        $usuario->forceFill(['password' => self::CLAVE])->save();
        $this->post('/login', ['email' => $usuario->email, 'password' => self::CLAVE])->assertSessionHasErrors('email');
        $this->assertGuest('web');

        $payload = DB::table('jobs')->sole()->payload;
        $this->trabajar();
        $mensaje = $this->bandeja()->messages()->sole()->getOriginalMessage();
        self::assertSame($usuario->email, $mensaje->getTo()[0]->getAddress());
        self::assertSame(1, preg_match('~http://aula\.example\.test/activar-cuenta#([a-f0-9]{64})~', $mensaje->getTextBody(), $partes));
        $codigo = $partes[1];
        $invitacion = $usuario->invitaciones()->sole();
        self::assertSame(hash('sha256', $codigo), $invitacion->token_hash);
        self::assertStringNotContainsString($codigo, $payload);
        self::assertStringNotContainsString($usuario->email, $payload);
        self::assertArrayNotHasKey('token_hash', $invitacion->toArray());
        $this->assertDatabaseCount('password_reset_tokens', 0);
        $this->assertDatabaseCount('jobs', 0);

        $this->app->bind(PreventRequestForgery::class, fn ($app) => new class($app, $app['encrypter']) extends PreventRequestForgery
        {
            protected function runningUnitTests()
            {
                return false;
            }
        });
        $this->get('/activar-cuenta')->assertOk()->assertSee('name="_token"', false)
            ->assertHeader('Referrer-Policy', 'no-referrer')->assertHeader('Cache-Control', 'no-store, private');
        self::assertSame('pendiente', $usuario->fresh()->estado_cuenta);
        self::assertNull($invitacion->fresh()->aceptada_at);
        $this->post('/activar-cuenta', $this->datos($codigo))->assertStatus(419);
        self::assertNull($invitacion->fresh()->aceptada_at);

        $this->post('/activar-cuenta', $this->datos($codigo, 'corta') + ['_token' => session()->token()])
            ->assertSessionHasErrors('password')->assertSessionMissing('_old_input.codigo');
        $nuevaClave = 'NuevaClave!5728';
        $this->post('/activar-cuenta', $this->datos($codigo, $nuevaClave) + ['_token' => session()->token()])
            ->assertStatus(303)->assertRedirect('/login');
        $this->assertGuest('web');
        $usuario->refresh();
        self::assertTrue(Hash::check($nuevaClave, $usuario->password));
        self::assertSame('activa', $usuario->estado_cuenta);
        self::assertFalse($usuario->activacion_pendiente);
        self::assertTrue($usuario->hasVerifiedEmail());
        self::assertSame(['coordinador'], $usuario->rolesEnInstitucion($this->institucion->id)->pluck('clave')->all());
        self::assertNotNull($invitacion->fresh()->aceptada_at);
        self::assertNull($invitacion->fresh()->revocada_at);
        $this->assertDatabaseHas('bitacora', ['accion' => 'invitaciones.aceptar', 'usuario_id' => $usuario->id]);
        $bitacora = Bitacora::where('entidad', 'invitaciones_cuenta')->get()->toJson();
        foreach ([$codigo, $nuevaClave, $invitacion->token_hash] as $secreto) {
            self::assertStringNotContainsString($secreto, $bitacora);
        }
        $this->post('/activar-cuenta', $this->datos($codigo) + ['_token' => session()->token()])->assertSessionHasErrors('codigo');
        $this->post('/login', ['email' => $usuario->email, 'password' => $nuevaClave, '_token' => session()->token()])
            ->assertRedirect('/mi-cuenta');
    }

    public function test_doce_horas_exactas_y_reenvio_no_reutiliza_el_enlace_anterior(): void
    {
        $uno = $this->alta('uno@example.test');
        $dos = $this->alta('dos@example.test');
        $primero = $this->codigo($uno);
        $segundo = $this->codigo($dos);
        $vencimiento = $dos->invitaciones()->sole();
        self::assertSame(43200, $vencimiento->expira_en - $vencimiento->emitida_en);
        $this->travel(43199)->seconds();
        self::assertTrue($this->aceptar($primero));
        $this->travel(1)->second();
        self::assertFalse($this->aceptar($segundo));
        $this->reenvio($dos);
        $tercero = $this->codigo($dos);
        $vigente = $dos->invitaciones()->latest('id')->firstOrFail();
        self::assertSame(now()->timestamp + 43200, $vigente->expira_en);
        self::assertFalse($this->aceptar($segundo));
        $this->reenvio($dos);
        self::assertNotNull($vigente->fresh()->revocada_at);
        self::assertFalse($this->aceptar($tercero));
        $this->trabajar(4);
        self::assertCount(1, $this->bandeja()->messages());
    }

    public function test_cambio_de_correo_y_suspension_global_inutilizan_invitaciones_aun_al_restaurar(): void
    {
        $actor = $this->superadministrador();
        $usuario = app(AdministracionUsuariosService::class)->crearCuentaDesdeGlobal($actor, 'Alta global', 'global@example.test');
        $anterior = $this->codigo($usuario);
        $global = app(AdministracionGlobalService::class);
        $global->editarCuenta($actor, $usuario->id, $usuario->name, 'corregido@example.test');
        self::assertFalse($this->aceptar($anterior));
        $global->reenviarInvitacion($actor, $usuario->id);
        $nueva = $this->codigo($usuario);
        $global->cambiarEstado($actor, $usuario->id, false, 'Suspensión de ensayo');
        self::assertSame('inactiva', $usuario->fresh()->estado_cuenta);
        self::assertTrue($usuario->fresh()->activacion_pendiente);
        $this->rejects(fn () => $global->reenviarInvitacion($actor, $usuario->id), ValidationException::class, 'invitacion');
        $global->cambiarEstado($actor, $usuario->id, true);
        self::assertSame('pendiente', $usuario->fresh()->estado_cuenta);
        self::assertFalse($this->aceptar($nueva));

        $global->reenviarInvitacion($actor, $usuario->id);
        self::assertTrue($this->aceptar($this->codigo($usuario)));
        self::assertFalse($usuario->asignacionesGlobales()->exists());
        self::assertFalse($usuario->asignacionesInstitucionales()->exists());
    }

    public function test_revocacion_y_suspension_institucional_respetan_el_ambito_y_el_rol_original(): void
    {
        $usuario = $this->alta();
        $id = $this->institucion->id;
        $usuarios = app(AdministracionUsuariosService::class);
        $otro = $this->userWithRole('administrador', $this->otraInstitucion);
        $this->assign($usuario, 'coordinador', $this->otraInstitucion);
        $this->rejects(fn () => $usuarios->reenviarInvitacion($otro, $this->otraInstitucion->id, $usuario->id), AuthorizationException::class);
        $this->rejects(fn () => $usuarios->revocarInvitacion($otro, $this->otraInstitucion->id, $usuario->id), AuthorizationException::class);

        $primero = $this->codigo($usuario);
        $usuarios->suspenderAcceso($this->admin, $id, $usuario->id, 'Pausa');
        $this->rejects(fn () => $this->reenvio($usuario), ValidationException::class, 'invitacion');
        $usuarios->reactivarAcceso($this->admin, $id, $usuario->id);
        self::assertFalse($this->aceptar($primero));

        $this->reenvio($usuario);
        $segundo = $this->codigo($usuario);
        $usuarios->revocarRol($this->admin, $id, $usuario->id, 'coordinador', 'Cambio');
        $this->rejects(fn () => $this->reenvio($usuario), ValidationException::class, 'invitacion');
        $usuarios->suspenderAcceso($this->admin, $id, $usuario->id, 'Pausa');
        $usuarios->reactivarAcceso($this->admin, $id, $usuario->id);
        self::assertFalse($usuario->rolesEnInstitucion($id)->exists());
        self::assertFalse($this->aceptar($segundo));

        $usuarios->asignarRol($this->admin, $id, $usuario->id, 'coordinador');
        $this->reenvio($usuario);
        $tercero = $this->codigo($usuario);
        $usuarios->revocarInvitacion($this->admin, $id, $usuario->id);
        self::assertFalse($this->aceptar($tercero));
        self::assertTrue($usuario->fresh()->activacion_pendiente);
    }

    public function test_cuotas_de_emision_son_independientes_y_un_reenvio_rechazado_conserva_el_codigo(): void
    {
        config(['invitaciones.emisiones_cuenta' => 1, 'invitaciones.emisiones_operador' => 2]);
        $uno = $this->alta();
        $this->rejects(fn () => $this->reenvio($uno), ValidationException::class, 'invitacion');
        $this->alta('segundo@example.test');
        $this->rejects(fn () => $this->alta('tercero@example.test'), ValidationException::class, 'invitacion');
        $this->assertDatabaseMissing('users', ['email' => 'tercero@example.test']);
        self::assertTrue($this->aceptar($this->codigo($uno)));
    }

    public function test_fallo_smtp_consume_presupuesto_compartido_y_el_worker_reintenta_sin_activar(): void
    {
        config(['correo_cuentas.entregas_cinco_minutos' => 2, 'invitaciones.entregas_cinco_minutos' => 2]);
        $usuario = $this->alta();
        $codigo = $this->codigo($usuario);
        Event::listen(MessageSending::class, static function (): void {
            throw new RuntimeException('Fallo simulado de transporte.');
        });
        $this->trabajar();
        $trabajo = DB::table('jobs')->sole();
        self::assertSame(1, (int) $trabajo->attempts);
        self::assertNull($usuario->invitaciones()->sole()->enviada_at);
        self::assertTrue($usuario->fresh()->activacion_pendiente);

        $correo = app(CorreoDeCuenta::class);
        self::assertTrue($correo->reservarEntrega('recuperacion'));
        self::assertFalse($correo->reservarEntrega('recuperacion'));
        self::assertFalse($correo->reservarEntrega('invitaciones'));
        Event::forget(MessageSending::class);
        $this->travel(5)->minutes();
        $this->trabajar();
        $this->assertDatabaseCount('jobs', 0);
        self::assertCount(1, $this->bandeja()->messages());
        self::assertNotNull($usuario->invitaciones()->sole()->enviada_at);
        self::assertTrue($this->aceptar($codigo));
    }

    public function test_el_presupuesto_cuenta_reservas_historicas_y_no_reemplaza_los_topes_propios(): void
    {
        config(['recuperacion.entregas_cinco_minutos' => 1, 'invitaciones.entregas_cinco_minutos' => 1, 'correo_cuentas.entregas_cinco_minutos' => 3]);
        self::assertTrue(app(CuotasRecuperacion::class)->reservar(['entrega-cinco-minutos' => [1, 300]]));
        $correo = app(CorreoDeCuenta::class);
        self::assertFalse($correo->reservarEntrega('recuperacion'));
        self::assertTrue($correo->reservarEntrega('invitaciones'));
        self::assertFalse($correo->reservarEntrega('invitaciones'));
        config(['correo_cuentas.entregas_cinco_minutos' => 2, 'invitaciones.entregas_cinco_minutos' => 5]);
        self::assertFalse($correo->reservarEntrega('invitaciones'));
    }

    public function test_actualizacion_masiva_y_fallo_al_auditar_no_dejan_tokens_reutilizables_o_activaciones_parciales(): void
    {
        $usuario = $this->alta();
        $anterior = $this->codigo($usuario);
        DB::table('users')->where('id', $usuario->id)->update(['email' => 'temporal@example.test']);
        DB::table('users')->where('id', $usuario->id)->update(['email' => $usuario->email]);
        self::assertNotNull($usuario->invitaciones()->sole()->revocada_at);
        self::assertFalse($this->aceptar($anterior));
        $this->reenvio($usuario);
        $codigo = $this->codigo($usuario);
        Event::listen('eloquent.creating: '.Bitacora::class, static function (Bitacora $bitacora): void {
            if ($bitacora->accion === 'invitaciones.aceptar') {
                throw new RuntimeException('Fallo de auditoría simulado.');
            }
        });
        $this->rejects(fn () => $this->aceptar($codigo), RuntimeException::class);
        $actual = $usuario->fresh();
        self::assertSame($usuario->password, $actual->password);
        self::assertTrue($actual->activacion_pendiente);
        self::assertNull($actual->email_verified_at);
        self::assertNull($actual->invitaciones()->latest('id')->firstOrFail()->aceptada_at);
    }

    private function alta(string $correo = 'personal@example.test'): User
    {
        return app(AdministracionUsuariosService::class)->crearPersonal($this->admin, $this->institucion->id, 'Personal', $correo, 'coordinador');
    }

    private function reenvio(User $usuario): void
    {
        app(AdministracionUsuariosService::class)->reenviarInvitacion($this->admin, $this->institucion->id, $usuario->id);
    }

    private function codigo(User $usuario): string
    {
        $id = $usuario->invitaciones()->latest('id')->value('id');
        foreach (DB::table('jobs')->latest('id')->pluck('payload') as $datos) {
            $payload = json_decode($datos, true, flags: JSON_THROW_ON_ERROR);
            $job = unserialize(Crypt::decrypt($payload['data']['command']), ['allowed_classes' => [EnviarInvitacionCuenta::class]]);
            if ($job->invitacion === $id) {
                self::assertSame($usuario->id, $job->usuario);

                return new \ReflectionProperty($job, 'token')->getValue($job);
            }
        }

        self::fail('No se encoló el envío de la invitación esperada.');
    }

    private function aceptar(string $codigo): bool
    {
        return app(InvitacionesCuenta::class)->aceptar($codigo, self::CLAVE, self::CLAVE);
    }

    private function datos(string $codigo, string $clave = self::CLAVE): array
    {
        return ['codigo' => $codigo, 'password' => $clave, 'password_confirmation' => $clave];
    }

    private function bandeja(): ArrayTransport
    {
        return Mail::mailer('recuperacion')->getSymfonyTransport();
    }

    private function trabajar(int $veces = 1): void
    {
        for ($i = 0; $i < $veces; $i++) {
            Artisan::call('queue:work', ['connection' => 'mail', '--queue' => 'mail', '--once' => true, '--sleep' => 0]);
        }
    }

    private function superadministrador(): User
    {
        return app(SuperadministradoresService::class)->inicializar('Super de prueba', 'super@example.test', self::CLAVE, self::CLAVE);
    }
}
