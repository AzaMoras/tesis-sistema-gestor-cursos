<?php

namespace Tests\Feature;

use App\Jobs\EnviarRecuperacion;
use App\Models\User;
use App\Services\AdministracionUsuariosService;
use App\Services\RecuperacionContrasena;
use App\Services\Soporte\CuotasRecuperacion;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Mail\Transport\ArrayTransport;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\Queue;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\Support\ServiceTestCase;

final class RecuperacionContrasenaTest extends ServiceTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config([
            'app.url' => 'http://aula.example.test',
            'recuperacion.enabled' => true,
            'session.driver' => 'database',
            'mail.mailers.recuperacion' => ['transport' => 'array'],
        ]);
    }

    public function test_el_flujo_nativo_consume_una_vez_revoca_sesiones_y_conserva_el_retorno_al_curso(): void
    {
        $usuario = $this->admin;
        $usuario->forceFill(['email' => 'Operador@example.test', 'email_verified_at' => null, 'remember_token' => 'recordatorio-de-prueba'])->save();
        $this->grant($usuario, 'pagos.verificar');
        $curso = $this->grupo->edicion->curso;
        DB::table('sessions')->insert([
            ['id' => 'session-anterior', 'user_id' => $usuario->id, 'payload' => '', 'last_activity' => now()->timestamp],
            ['id' => 'otra-session-anterior', 'user_id' => $usuario->id, 'payload' => '', 'last_activity' => now()->timestamp],
            ['id' => 'session-de-otro', 'user_id' => $this->participante->user_id, 'payload' => '', 'last_activity' => now()->timestamp],
        ]);

        $this->get('/login')->assertOk()->assertSee('¿Olvidaste tu contraseña?');
        $this->withSession(['inscripcion.curso_id' => $curso->id])
            ->post('/olvide-mi-contrasena', ['email' => ' OPERADOR@EXAMPLE.TEST '], ['Host' => 'origen-ajeno.example.test'])
            ->assertStatus(303)->assertSessionHas('status', 'Si podemos procesar la solicitud, recibirás un correo con instrucciones.');
        $this->assertDatabaseCount('password_reset_tokens', 0);
        $this->assertStringNotContainsString('operador@example.test', DB::table('jobs')->sole()->payload);

        $this->trabajar();
        $this->assertDatabaseCount('jobs', 1);
        $this->assertStringNotContainsString($usuario->email, DB::table('jobs')->sole()->payload);
        $this->trabajar();
        $mensaje = $this->bandeja()->messages()->sole()->getOriginalMessage();
        $this->assertSame($usuario->email, $mensaje->getTo()[0]->getAddress());
        $this->assertNull($mensaje->getHtmlBody());
        $this->assertDoesNotMatchRegularExpression('~https?://~i', $mensaje->getTextBody());
        $this->assertSame(1, preg_match('~^([A-Za-z0-9+/]{100,}={0,2})\r?$~m', $mensaje->getTextBody(), $coincidencias));
        $codigo = $coincidencias[1];
        $token = json_decode(Crypt::decryptString($codigo), true)['token'];
        $this->assertTrue(Hash::check($token, DB::table('password_reset_tokens')->sole()->token));

        $this->get('/restablecer-contrasena')->assertOk()
            ->assertHeader('Referrer-Policy', 'no-referrer')->assertHeader('Cache-Control', 'no-store, private')
            ->assertDontSee('fonts.googleapis.com')->assertSee('data-theme-toggle', false);
        $this->assertDatabaseCount('password_reset_tokens', 1);

        $this->post('/restablecer-contrasena', $this->datos($usuario->email, $codigo))
            ->assertStatus(303)->assertRedirect('/login')->assertSessionHas('inscripcion.curso_id', $curso->id);
        $this->assertGuest('web');
        $usuario->refresh();
        $this->assertTrue(Hash::check('UnaClaveNueva!84', $usuario->password));
        $this->assertNotSame('recordatorio-de-prueba', $usuario->remember_token);
        $this->assertNull($usuario->email_verified_at);
        $this->assertSame('activa', $usuario->estado_cuenta);
        $this->assertTrue($usuario->rolesEnInstitucion($this->institucion->id)->where('clave', 'administrador')->exists());
        $this->assertTrue($usuario->permisosEnInstitucion($this->institucion->id)->where('clave', 'pagos.verificar')->exists());
        $this->assertDatabaseMissing('sessions', ['user_id' => $usuario->id]);
        $this->assertDatabaseHas('sessions', ['id' => 'session-de-otro']);
        $this->assertDatabaseCount('password_reset_tokens', 0);

        $this->post('/restablecer-contrasena', $this->datos($usuario->email, $codigo))->assertSessionHasErrors('codigo');
        $this->post('/login', ['email' => 'operador@example.test', 'password' => 'UnaClaveNueva!84'])
            ->assertRedirect(route('cursos.show', $curso).'#ediciones-titulo');
    }

    public function test_las_solicitudes_publicas_tienen_la_misma_respuesta_para_todos_los_estados(): void
    {
        $suspendido = User::factory()->create(['estado_cuenta' => 'suspendida']);
        $inactivo = User::factory()->create(['estado_cuenta' => 'inactiva']);
        $eliminado = User::factory()->create(['estado_cuenta' => 'activa']);
        $eliminado->delete();

        foreach ([$this->admin->email, $suspendido->email, $inactivo->email, $eliminado->email, 'ausente@example.test'] as $correo) {
            $this->post('/olvide-mi-contrasena', ['email' => $correo])->assertStatus(303)
                ->assertRedirect('/olvide-mi-contrasena')
                ->assertSessionHas('status', 'Si podemos procesar la solicitud, recibirás un correo con instrucciones.');
        }
        $this->assertDatabaseCount('jobs', 5);
        $this->post('/olvide-mi-contrasena', ['email' => 'otro@example.test'])->assertStatus(429);

        for ($i = 0; $i < 6; $i++) {
            $this->trabajar();
        }
        $this->assertDatabaseCount('password_reset_tokens', 1);
        $this->assertDatabaseCount('jobs', 0);
        $this->assertCount(1, $this->bandeja()->messages());
    }

    public function test_el_personal_pendiente_no_recibe_tokens_de_recuperacion(): void
    {
        config(['invitaciones.enabled' => true]);
        $this->grant($this->admin, AdministracionUsuariosService::PERMISO);
        $this->role('coordinador');
        $personal = app(AdministracionUsuariosService::class)->crearPersonal(
            $this->admin, $this->institucion->id, 'Personal de prueba', 'personal@example.test', 'coordinador',
        );

        $this->post('/olvide-mi-contrasena', ['email' => $personal->email])->assertStatus(303);
        $this->trabajar();
        $this->trabajar();
        $this->assertDatabaseCount('password_reset_tokens', 0);
        $asunto = $this->bandeja()->messages()->sole()->getOriginalMessage()->getSubject();
        self::assertSame('Activa tu cuenta en Aula Verde', $asunto);
        $this->post('/restablecer-contrasena', $this->datos($personal->email, $this->codigo($personal)))
            ->assertSessionHasErrors('codigo');
        self::assertNull($personal->fresh()->email_verified_at);
        self::assertTrue($personal->fresh()->activacion_pendiente);
        self::assertSame(['coordinador'], $personal->rolesEnInstitucion($this->institucion->id)->pluck('clave')->all());
    }

    public function test_el_limite_por_correo_normalizado_aplica_a_identidades_inexistentes_y_vence(): void
    {
        for ($i = 1; $i <= 4; $i++) {
            $this->withServerVariables(['REMOTE_ADDR' => '192.0.2.'.$i])
                ->post('/olvide-mi-contrasena', ['email' => $i % 2 ? ' NADIE@EXAMPLE.TEST ' : 'nadie@example.test'])
                ->assertStatus(303);
        }
        $this->assertDatabaseCount('jobs', 3);
        $this->travel(61)->minutes();
        $this->post('/olvide-mi-contrasena', ['email' => 'nadie@example.test'])->assertStatus(303);
        $this->assertDatabaseCount('jobs', 4);
    }

    public function test_la_preparacion_sustituye_su_cupo_y_descarta_solicitudes_caducadas(): void
    {
        config(['recuperacion.capacidad_cola' => 1]);
        $this->post('/olvide-mi-contrasena', ['email' => $this->admin->email])->assertStatus(303);
        $this->post('/olvide-mi-contrasena', ['email' => 'otro@example.test'])->assertStatus(303);
        $this->assertDatabaseCount('jobs', 1);
        $this->trabajar();
        $this->assertDatabaseCount('jobs', 1);
        $this->trabajar();
        $this->assertCount(1, $this->bandeja()->messages());

        $this->post('/olvide-mi-contrasena', ['email' => $this->participante->usuario->email])->assertStatus(303);
        $this->travel(301)->seconds();
        $this->trabajar();
        $this->assertDatabaseCount('jobs', 0);
        $this->assertDatabaseCount('password_reset_tokens', 1);
        $this->assertCount(1, $this->bandeja()->messages());
    }

    public function test_el_intervalo_se_mantiene_aunque_se_haya_consumido_el_token(): void
    {
        $this->post('/olvide-mi-contrasena', ['email' => $this->admin->email]);
        $this->trabajar();
        $this->trabajar();
        $mensaje = $this->bandeja()->messages()->sole()->getOriginalMessage();
        $this->assertSame(1, preg_match('~^([A-Za-z0-9+/]{100,}={0,2})\r?$~m', $mensaje->getTextBody(), $coincidencias));
        $codigo = $coincidencias[1];
        $this->assertTrue(app(RecuperacionContrasena::class)->restablecer($this->admin->email, $codigo, 'UnaClaveNueva!84'));
        $this->post('/olvide-mi-contrasena', ['email' => $this->admin->email]);
        $this->trabajar();
        $this->assertDatabaseCount('jobs', 0);
        $this->assertDatabaseCount('password_reset_tokens', 0);
        $this->travel(60)->seconds();
        $this->post('/olvide-mi-contrasena', ['email' => $this->admin->email]);
        $this->trabajar();
        $this->trabajar();
        $this->assertCount(2, $this->bandeja()->messages());
    }

    public function test_el_worker_descarta_entregas_caducadas_y_de_cuentas_que_dejaron_de_ser_elegibles(): void
    {
        $this->post('/olvide-mi-contrasena', ['email' => $this->participante->usuario->email]);
        $this->trabajar();
        $this->travel(301)->seconds();
        $this->trabajar();
        $this->assertCount(0, $this->bandeja()->messages());

        $this->post('/olvide-mi-contrasena', ['email' => $this->admin->email]);
        $this->trabajar();
        $this->admin->forceFill(['estado_cuenta' => 'inactiva'])->save();
        $this->trabajar();
        $this->assertCount(0, $this->bandeja()->messages());
        $this->assertDatabaseCount('jobs', 0);
    }

    public function test_restablecimiento_limita_ip_y_fallos_por_correo_sin_bloquear_el_login(): void
    {
        $codigo = $this->codigo($this->admin);
        for ($i = 0; $i < 5; $i++) {
            $this->post('/restablecer-contrasena', $this->datos($this->admin->email, 'incorrecto'))->assertSessionHasErrors('codigo');
        }
        $this->post('/restablecer-contrasena', $this->datos($this->admin->email, 'incorrecto'))->assertStatus(429);
        for ($i = 1; $i <= 5; $i++) {
            $this->withServerVariables(['REMOTE_ADDR' => '192.0.2.'.$i])
                ->post('/restablecer-contrasena', $this->datos($this->admin->email, 'incorrecto'))->assertSessionHasErrors('codigo');
        }
        $this->post('/restablecer-contrasena', $this->datos($this->admin->email, $codigo))->assertSessionHasErrors('codigo');
        $this->assertSame('activa', $this->admin->fresh()->estado_cuenta);
        $this->travel(15)->minutes();
        $this->post('/restablecer-contrasena', $this->datos($this->admin->email, $codigo))->assertRedirect('/login');
    }

    public function test_el_token_caduca_y_no_se_guarda_el_codigo_o_la_contrasena_en_la_sesion(): void
    {
        $codigo = $this->codigo($this->admin);
        $this->post('/restablecer-contrasena', ['email' => $this->admin->email, 'codigo' => $codigo, 'password' => 'debil'])
            ->assertSessionHasErrors('password')->assertSessionMissing('_old_input.codigo')->assertSessionMissing('_old_input.password');
        $this->assertDatabaseCount('password_reset_tokens', 1);
        $this->travel(30)->minutes();
        $this->post('/restablecer-contrasena', $this->datos($this->admin->email, $codigo))->assertSessionHasErrors('codigo');
        $this->assertTrue(Hash::check('password', $this->admin->fresh()->password));
    }

    public function test_el_codigo_esta_vinculado_al_correo_y_solo_se_acepta_en_el_cuerpo(): void
    {
        $codigo = $this->codigo($this->admin);
        $this->post('/restablecer-contrasena', $this->datos('otro@example.test', $codigo))->assertSessionHasErrors('codigo');
        $datos = $this->datos($this->admin->email, $codigo);
        unset($datos['codigo']);
        $this->post('/restablecer-contrasena?codigo='.urlencode($codigo), $datos)->assertSessionHasErrors('codigo');
        $this->assertDatabaseCount('password_reset_tokens', 1);
        $this->post('/restablecer-contrasena', $this->datos($this->admin->email, $codigo))->assertRedirect('/login');
    }

    public function test_cambiar_correo_desactivar_y_borrar_invalidan_el_token_aun_si_se_revierte_el_cambio(): void
    {
        $original = $this->admin->email;
        $codigo = $this->codigo($this->admin);
        DB::table('users')->where('id', $this->admin->id)->update(['email' => 'otro-correo@example.test']);
        DB::table('users')->where('id', $this->admin->id)->update(['email' => $original]);
        $this->assertDatabaseCount('password_reset_tokens', 0);
        $this->post('/restablecer-contrasena', $this->datos($original, $codigo))->assertSessionHasErrors('codigo');

        $this->codigo($this->admin);
        $this->admin->forceFill(['estado_cuenta' => 'suspendida'])->save();
        $this->admin->forceFill(['estado_cuenta' => 'activa'])->save();
        $this->assertDatabaseCount('password_reset_tokens', 0);
        $this->codigo($this->admin);
        $this->admin->delete();
        $this->admin->restore();
        $this->assertDatabaseCount('password_reset_tokens', 0);
        $this->codigo($this->admin);
        $usuario = User::factory()->create();
        $this->codigo($usuario);
        $usuario->forceDelete();
        $this->assertDatabaseMissing('password_reset_tokens', ['email' => $usuario->email]);
    }

    public function test_ambos_post_exigen_csrf_y_la_recuperacion_exige_sesiones_en_base_de_datos(): void
    {
        $this->app->bind(PreventRequestForgery::class, fn ($app) => new class($app, $app['encrypter']) extends PreventRequestForgery
        {
            protected function runningUnitTests()
            {
                return false;
            }
        });
        $this->get('/olvide-mi-contrasena')->assertOk()->assertSee('name="_token"', false);
        $this->post('/olvide-mi-contrasena', ['email' => $this->admin->email])->assertStatus(419);
        $this->post('/restablecer-contrasena', $this->datos($this->admin->email, 'codigo-invalido'))->assertStatus(419);
        $this->assertDatabaseCount('jobs', 0);
        $this->post('/olvide-mi-contrasena', ['email' => $this->admin->email, '_token' => session()->token()])->assertStatus(303);
        config(['session.driver' => 'array']);
        $this->get('/restablecer-contrasena')->assertNotFound();
    }

    public static function presupuestos(): array
    {
        return [['entregas_cinco_minutos'], ['entregas_hora'], ['entregas_seis_horas'], ['entregas_dia']];
    }

    public function test_el_cupo_movil_se_libera_al_cumplir_seis_horas_sin_reiniciar_el_presupuesto_diario(): void
    {
        $cuotas = app(CuotasRecuperacion::class);
        $limites = [
            'entrega-seis-horas' => [config('recuperacion.entregas_seis_horas'), 21600],
            'entrega-dia' => [51, 86400],
        ];

        for ($i = 0; $i < 50; $i++) {
            $this->assertTrue($cuotas->reservar($limites));
        }
        $this->assertFalse($cuotas->reservar($limites));
        $this->travel(21599)->seconds();
        $this->assertFalse($cuotas->reservar($limites));
        $this->travel(1)->seconds();
        $this->assertTrue($cuotas->reservar($limites));
        $this->assertFalse($cuotas->reservar($limites));
    }

    #[DataProvider('presupuestos')]
    public function test_los_reintentos_consumen_cada_presupuesto_y_no_exponen_el_error_smtp(string $limite): void
    {
        config(['recuperacion.'.$limite => 2]);
        $codigo = $this->codigo($this->admin);
        $token = json_decode(Crypt::decryptString($codigo), true)['token'];
        $job = new EnviarRecuperacion($this->admin->id, $this->admin->email, $token, $codigo, now()->addMinutes(5)->timestamp);
        Mail::shouldReceive('mailer')->with('recuperacion')->twice()->andThrow(new RuntimeException('detalle-de-transporte-ficticio'));

        for ($i = 0; $i < 2; $i++) {
            try {
                $job->handle(app(RecuperacionContrasena::class));
                $this->fail('Se esperaba un fallo SMTP simulado.');
            } catch (RuntimeException $e) {
                $this->assertSame('Falló el envío SMTP de recuperación.', $e->getMessage());
                $this->assertNull($e->getPrevious());
            }
            $this->travel($job->backoff())->seconds();
        }

        $job->handle(app(RecuperacionContrasena::class));
    }

    public function test_la_ip_directa_prevalece_y_solicitar_no_consulta_cuentas(): void
    {
        $consultoUsuarios = false;
        DB::listen(function ($consulta) use (&$consultoUsuarios): void {
            $consultoUsuarios = $consultoUsuarios || preg_match('/\busers\b/i', $consulta->sql) === 1;
        });

        for ($i = 1; $i <= 6; $i++) {
            $this->withServerVariables(['REMOTE_ADDR' => '192.0.2.20'])
                ->post('/olvide-mi-contrasena', ['email' => "prueba-{$i}@example.test"], [
                    'X-Forwarded-For' => "198.51.100.{$i}",
                    'Forwarded' => "for=198.51.100.{$i}",
                ])->assertStatus($i <= 5 ? 303 : 429);
        }

        $this->assertFalse($consultoUsuarios);
        $this->assertDatabaseCount('jobs', 5);
    }

    public function test_cambiar_de_direccion_ipv6_en_la_misma_red_no_evita_el_limite(): void
    {
        for ($i = 1; $i <= 6; $i++) {
            $this->withServerVariables(['REMOTE_ADDR' => "2001:db8:1:2::{$i}"])
                ->post('/olvide-mi-contrasena', ['email' => "prueba-{$i}@example.test"])
                ->assertStatus($i <= 5 ? 303 : 429);
        }
    }

    public function test_el_worker_revalida_la_cuenta_despues_de_reservar_el_presupuesto(): void
    {
        $codigo = $this->codigo($this->admin);
        $token = json_decode(Crypt::decryptString($codigo), true)['token'];
        $cambioAplicado = false;
        DB::listen(function ($consulta) use (&$cambioAplicado): void {
            if (! $cambioAplicado && str_starts_with($consulta->sql, 'update "cuotas_recuperacion"')) {
                $cambioAplicado = true;
                DB::table('users')->where('id', $this->admin->id)->update(['estado_cuenta' => 'suspendida']);
            }
        });

        (new EnviarRecuperacion($this->admin->id, $this->admin->email, $token, $codigo, now()->addMinutes(5)->timestamp))
            ->handle(app(RecuperacionContrasena::class));

        $this->assertTrue($cambioAplicado);
        $this->assertCount(0, $this->bandeja()->messages());
        $this->assertDatabaseCount('password_reset_tokens', 0);
    }

    public function test_el_registro_del_trabajo_fallido_no_contiene_datos_sensibles(): void
    {
        $codigo = $this->codigo($this->admin);
        $token = json_decode(Crypt::decryptString($codigo), true)['token'];
        $job = new EnviarRecuperacion($this->admin->id, $this->admin->email, $token, $codigo, now()->addMinutes(5)->timestamp);
        $job->tries = 1;
        Mail::shouldReceive('mailer')->with('recuperacion')->once()
            ->andThrow(new RuntimeException('detalle-smtp-sintetico'));
        Queue::connection('mail')->push($job);

        $this->assertSame(0, Artisan::call('queue:work', ['connection' => 'mail', '--queue' => 'mail', '--once' => true]));

        $fallo = DB::table('failed_jobs')->sole();
        $this->assertStringContainsString('Falló el envío SMTP de recuperación.', $fallo->exception);
        foreach ([$codigo, $token, $this->admin->email, 'detalle-smtp-sintetico'] as $dato) {
            $this->assertFalse(str_contains($fallo->payload.$fallo->exception, $dato));
        }
        $this->assertDatabaseCount('jobs', 0);
    }

    public function test_el_proveedor_web_rechaza_el_recordatorio_anterior_al_restablecimiento(): void
    {
        $recordatorio = 'recordatorio-sintetico-para-la-prueba';
        $this->admin->setRememberToken($recordatorio);
        $this->admin->save();
        $proveedor = Auth::guard('web')->getProvider();
        $this->assertSame($this->admin->id, $proveedor->retrieveByToken($this->admin->id, $recordatorio)?->id);

        $codigo = $this->codigo($this->admin);
        $this->post('/restablecer-contrasena', $this->datos($this->admin->email, $codigo))->assertRedirect('/login');

        $this->assertNull($proveedor->retrieveByToken($this->admin->id, $recordatorio));
        $this->assertGuest('web');
    }

    private function trabajar(): void
    {
        $this->assertSame(0, Artisan::call('queue:work', ['connection' => 'mail', '--queue' => 'mail', '--once' => true]));
        $this->assertDatabaseCount('failed_jobs', 0);
    }

    private function bandeja(): ArrayTransport
    {
        return Mail::mailer('recuperacion')->getSymfonyTransport();
    }

    private function codigo(User $usuario): string
    {
        return Crypt::encryptString(json_encode([
            'id' => $usuario->id,
            'email' => $usuario->email,
            'token' => Password::broker('users')->createToken($usuario),
            'expira' => now()->addMinutes(30)->timestamp,
        ], JSON_THROW_ON_ERROR));
    }

    private function datos(string $correo, string $codigo): array
    {
        return ['email' => $correo, 'codigo' => $codigo, 'password' => 'UnaClaveNueva!84', 'password_confirmation' => 'UnaClaveNueva!84'];
    }
}
