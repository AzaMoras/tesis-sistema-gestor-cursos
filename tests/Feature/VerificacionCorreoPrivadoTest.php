<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\Soporte\CorreoDeCuenta;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;

final class VerificacionCorreoPrivadoTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config([
            'app.url' => 'https://aula.example.test',
            'auth.verification.enabled' => true,
            'auth.verification.private_delivery' => true,
            'mail.default' => 'log',
            'mail.mailers.recuperacion' => ['transport' => 'array'],
        ]);
    }

    public function test_autorregistro_confirma_solo_por_post_del_titular_y_una_vez(): void
    {
        $this->post('/register', [
            'name' => 'Participante de verificación', 'email' => 'registro@example.test',
            'password' => 'ClaveDeEnsayo#123', 'password_confirmation' => 'ClaveDeEnsayo#123',
            'role' => 'superadministrador', 'institucion_id' => 1, 'email_verified_at' => now(),
        ])->assertRedirect(route('verification.notice'));
        $usuario = User::sole();
        $this->assertDatabaseHas('participantes', ['user_id' => $usuario->id]);
        $this->assertDatabaseCount('usuario_rol', 0);
        $this->assertDatabaseCount('usuario_rol_global', 0);
        self::assertNull($usuario->email_verified_at);

        $codigo = $this->codigo($usuario);
        $respuesta = $this->get('/email/verify')->assertOk()->assertHeader('Referrer-Policy', 'no-referrer');
        self::assertStringContainsString('no-store', $respuesta->headers->get('Cache-Control'));
        $respuesta->assertDontSee($codigo, false);
        $firmada = URL::temporarySignedRoute('verification.verify', now()->addMinutes(5), [
            'id' => $usuario->id, 'hash' => sha1($usuario->email),
        ]);
        $this->get($firmada)->assertNotFound();
        $this->postJson('/email/verify?codigo='.rawurlencode($codigo), [])->assertUnprocessable();
        $ajeno = User::factory()->unverified()->create(['estado_cuenta' => 'activa']);
        $this->actingAs($ajeno)->post('/email/verify', ['codigo' => $codigo])->assertForbidden();
        self::assertNull($ajeno->fresh()->email_verified_at);
        self::assertNull($usuario->fresh()->email_verified_at);
        $this->actingAs($usuario)->post('/email/verify', ['codigo' => $codigo])->assertRedirect(route('cuenta'));
        self::assertNotNull($usuario->fresh()->email_verified_at);
        $this->post('/email/verify', ['codigo' => $codigo])->assertTooManyRequests();
        $this->travel(2)->minutes();
        $this->post('/email/verify', ['codigo' => $codigo])->assertForbidden()->assertSessionMissing('_old_input.codigo');
    }

    public function test_el_codigo_caduca_y_el_cambio_de_contrasena_lo_invalida(): void
    {
        $usuario = User::factory()->unverified()->create(['estado_cuenta' => 'activa']);
        $this->actingAs($usuario)->post('/email/verification-notification')->assertRedirect(route('verification.notice'));
        $codigo = $this->codigo($usuario);
        $this->travel(60)->minutes();
        $this->post('/email/verify', ['codigo' => $codigo])->assertForbidden();
        self::assertNull($usuario->fresh()->email_verified_at);

        $usuario->sendEmailVerificationNotification();
        $vigente = $this->codigo($usuario);
        $usuario->forceFill(['password' => 'OtraClaveEnsayo#123'])->save();
        $this->post('/email/verify', ['codigo' => $vigente])->assertForbidden();
        self::assertNull($usuario->fresh()->email_verified_at);
    }

    public function test_limita_envios_por_cuenta_y_comparte_presupuesto_con_recuperacion(): void
    {
        config(['auth.verification.deliveries_per_account_hour' => 1, 'correo_cuentas.entregas_cinco_minutos' => 1]);
        $usuario = User::factory()->unverified()->create(['estado_cuenta' => 'activa']);
        $this->actingAs($usuario)->post('/email/verification-notification')->assertRedirect(route('verification.notice'));
        self::assertFalse(app(CorreoDeCuenta::class)->reservarEntrega('recuperacion'));
        $this->travel(6)->minutes();
        $this->post('/email/verification-notification')->assertSessionHas('status', 'No pudimos enviar el correo. Intenta reenviarlo más tarde.');
        self::assertCount(1, Mail::mailer('recuperacion')->getSymfonyTransport()->messages());
        $this->travel(1)->hours();
        $this->post('/email/verification-notification')->assertSessionHas('status', 'Enviamos un nuevo código de verificación a tu correo.');
        self::assertCount(2, Mail::mailer('recuperacion')->getSymfonyTransport()->messages());
    }

    private function codigo(User $usuario): string
    {
        $mensaje = Mail::mailer('recuperacion')->getSymfonyTransport()->messages()->last()->getOriginalMessage();
        self::assertSame($usuario->email, $mensaje->getTo()[0]->getAddress());
        self::assertNull($mensaje->getHtmlBody());
        self::assertDoesNotMatchRegularExpression('~https?://~i', $mensaje->getTextBody());
        self::assertSame(1, preg_match('~^([A-Za-z0-9+/]{100,}={0,2})\r?$~m', $mensaje->getTextBody(), $partes));

        return $partes[1];
    }
}
