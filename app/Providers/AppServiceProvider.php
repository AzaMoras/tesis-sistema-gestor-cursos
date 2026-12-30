<?php

namespace App\Providers;

use App\Http\Middleware\ReautenticacionGlobalReciente;
use App\Policies\SuperadministradorPolicy;
use App\Services\Soporte\MantenimientoRecuperacion;
use App\Services\Soporte\OrigenSolicitud;
use App\Services\Soporte\ReglasOperacion;
use App\Services\Soporte\RevocacionAcceso;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->bind(ReglasOperacion::class, fn () => new ReglasOperacion(
            estados: config('operacion.estados')
                + (config('operacion.pagos_simulados') === true ? config('operacion.estados_pago_simulado') : [])
                + (config('operacion.requisitos_documentales') === true ? config('operacion.estados_requisitos_documentales') : []),
            apertura: config('operacion.apertura'),
            minutosReserva: config('operacion.pagos_simulados') === true ? config('operacion.minutos_reserva_pago') : null,
            cupoNuloIlimitado: config('operacion.cupo_nulo_ilimitado'),
        ));
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Gate::define('superadministracion.acceder', [SuperadministradorPolicy::class, 'acceder']);
        Event::listen(Login::class, function (Login $evento): void {
            if ($evento->guard === 'web' && request()->hasSession()) {
                // Usa la versión que verificó el guard, aunque cambie antes de guardar la sesión.
                request()->session()->put(RevocacionAcceso::VERSION_SESION, (int) $evento->user->version_acceso);
                request()->session()->forget(ReautenticacionGlobalReciente::CLAVE);
            }
        });

        MantenimientoRecuperacion::registrarMetadatos();

        RateLimiter::for('superadministracion-reautenticar', fn (Request $request) => Limit::perMinute(5)
            ->by('superadministracion:'.$request->user()->getAuthIdentifier()));

        RateLimiter::for('inscripcion-gratuita', fn (Request $request) => [
            Limit::perMinute(10)->by('inscripcion-usuario:'.$request->user()->getAuthIdentifier())
                ->response(fn (Request $request, array $headers) => response('Demasiados intentos de inscripción. Espera un minuto y revisa Mis cursos antes de repetir.', 429, $headers)),
            Limit::perMinute(30)->by('inscripcion-ip:'.OrigenSolicitud::clave($request)),
        ]);
        VerifyEmail::toMailUsing(fn (object $user, string $url) => (new MailMessage)
            ->subject('Verifica tu correo en Aula Verde')
            ->greeting('Hola, '.$user->name)
            ->line('Verifica tu correo electrónico para acceder a las funciones de participante.')
            ->action('Verificar correo electrónico', $url)
            ->line('El enlace vence en '.config('auth.verification.expire', 60).' minutos.')
            ->line('Si no creaste esta cuenta, puedes ignorar este mensaje.')
            ->salutation('Aula Verde'));

        RateLimiter::for('registro', fn (Request $request) => Limit::perMinute(5)
            ->by('registro:'.OrigenSolicitud::clave($request))
            ->response(fn (Request $request, array $headers) => response('Demasiados intentos de registro. Espera un minuto.', 429, $headers)));

        RateLimiter::for('verificacion', fn (Request $request) => Limit::perMinute(3)
            ->by('verificacion:'.$request->user()->getAuthIdentifier())
            ->response(fn (Request $request, array $headers) => response('Demasiados intentos de verificación. Espera un minuto.', 429, $headers)));

        RateLimiter::for('login', function (Request $request): array {
            $email = $request->input('email');
            $identity = is_string($email) ? mb_strtolower(trim($email)) : '';
            $response = fn (Request $request, array $headers) => response(
                'Demasiados intentos. Espera un minuto antes de volver a intentarlo.', 429, $headers
            );

            return [
                Limit::perMinute(5)->by('login:'.hash('sha256', $identity.'|'.OrigenSolicitud::clave($request)))->response($response),
                Limit::perMinute(30)->by('login-ip:'.OrigenSolicitud::clave($request))->response($response),
            ];
        });
    }
}
