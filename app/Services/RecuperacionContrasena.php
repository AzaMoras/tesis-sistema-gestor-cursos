<?php

namespace App\Services;

use App\Jobs\EnviarRecuperacion;
use App\Jobs\PrepararRecuperacion;
use App\Models\User;
use App\Services\Soporte\CuotasRecuperacion;
use Closure;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Mail\Message;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use JsonException;

final class RecuperacionContrasena
{
    public function __construct(private readonly CuotasRecuperacion $cuotas) {}

    public function solicitar(#[\SensitiveParameter] string $correo): void
    {
        if (! $this->cuotas->reservar(['solicitud-correo:'.$correo => [config('recuperacion.solicitudes_correo'), 3600]])) {
            return;
        }

        $this->cuotas->conColaBloqueada(function () use ($correo): void {
            $cola = Queue::connection('mail');
            if ($cola->size('mail') < config('recuperacion.capacidad_cola')) {
                $caduca = now()->timestamp + config('recuperacion.edad_cola');
                $cola->push((new PrepararRecuperacion($correo, $caduca))->beforeCommit(), '', 'mail');
            }
        });
    }

    public function preparar(#[\SensitiveParameter] string $correo, int $caduca, Closure $retirarSolicitud): void
    {
        if (! config('recuperacion.enabled') || $caduca <= now()->timestamp) {
            return;
        }

        // Resuelve correos históricos sin bloquear el índice completo de usuarios.
        $ids = User::query()->paraCorreoNormalizado($correo)->limit(2)->pluck('id');
        if ($ids->count() !== 1) {
            return;
        }

        $this->cuotas->conColaBloqueada(function () use ($ids, $correo, $caduca, $retirarSolicitud): void {
            $usuario = $this->bloquearActiva($ids->first());
            if ($usuario === null || $caduca <= now()->timestamp || mb_strtolower($usuario->email) !== $correo) {
                return;
            }

            if (! $this->cuotas->reservar(['intervalo:'.$correo => [1, config('auth.passwords.users.throttle')]])) {
                return;
            }

            $token = Password::broker('users')->createToken($usuario);
            $expira = now()->timestamp + 60 * config('auth.passwords.users.expire');
            $codigo = Crypt::encryptString(json_encode([
                'id' => $usuario->id,
                'email' => $usuario->email,
                'token' => $token,
                'expira' => $expira,
            ], JSON_THROW_ON_ERROR));

            Queue::connection('mail')->push((new EnviarRecuperacion(
                $usuario->id, $usuario->email, $token, $codigo, min($caduca, $expira),
            ))->beforeCommit(), '', 'mail');
            // La entrega sustituye esta solicitud dentro de la misma transacción.
            $retirarSolicitud();
        });
    }

    public function entregar(
        int $id,
        #[\SensitiveParameter] string $correo,
        #[\SensitiveParameter] string $token,
        #[\SensitiveParameter] string $codigo,
        int $caduca,
    ): void {
        if (! config('recuperacion.enabled') || $caduca <= now()->timestamp) {
            return;
        }

        $usuario = User::query()->where('estado_cuenta', 'activa')->find($id);
        if ($usuario === null || $usuario->email !== $correo || ! Password::broker('users')->tokenExists($usuario, $token)) {
            return;
        }

        $origen = rtrim((string) config('app.url'), '/');
        $partes = parse_url($origen);
        if (! $partes || empty($partes['host']) || array_intersect(['user', 'pass', 'query', 'fragment'], array_keys($partes))
            || ! in_array($partes['scheme'] ?? null, app()->isProduction() ? ['https'] : ['http', 'https'], true)) {
            throw new \RuntimeException('El origen público de recuperación no es válido.');
        }

        if (! $this->cuotas->reservar([
            'entrega-correo:'.mb_strtolower($correo) => [1, config('auth.passwords.users.throttle')],
            'entrega-cinco-minutos' => [config('recuperacion.entregas_cinco_minutos'), 300],
            'entrega-hora' => [config('recuperacion.entregas_hora'), 3600],
            'entrega-seis-horas' => [config('recuperacion.entregas_seis_horas'), 21600],
            'entrega-dia' => [config('recuperacion.entregas_dia'), 86400],
        ])) {
            return;
        }

        // La reserva puede esperar a otros workers mientras cambia la cuenta.
        $usuario = $usuario->fresh();
        if ($caduca <= now()->timestamp || $usuario === null || $usuario->estado_cuenta !== 'activa'
            || $usuario->trashed() || $usuario->email !== $correo
            || ! Password::broker('users')->tokenExists($usuario, $token)) {
            return;
        }

        $url = $origen.route('password.reset', absolute: false).'#'.rawurlencode($codigo);
        Mail::mailer('recuperacion')->send(['text' => 'email.recuperacion'], [
            'url' => $url,
            'codigo' => $codigo,
            'minutos' => config('auth.passwords.users.expire'),
        ], fn (Message $mensaje) => $mensaje->to($correo)->subject('Restablece tu contraseña en Aula Verde'));
    }

    public function restablecer(
        #[\SensitiveParameter] string $correo,
        #[\SensitiveParameter] string $codigo,
        #[\SensitiveParameter] string $contrasena,
    ): bool {
        return $this->cuotas->limitarFallos($correo, function () use ($correo, $codigo, $contrasena): bool {
            try {
                $datos = json_decode(Crypt::decryptString($codigo), true, flags: JSON_THROW_ON_ERROR);
            } catch (DecryptException|JsonException) {
                return false;
            }

            if (! is_int($datos['id'] ?? null) || ! is_int($datos['expira'] ?? null)
                || ! is_string($datos['email'] ?? null) || ! is_string($datos['token'] ?? null)
                || $datos['expira'] <= now()->timestamp || mb_strtolower($datos['email']) !== $correo) {
                return false;
            }

            $usuario = $this->bloquearActiva($datos['id']);
            if ($usuario === null || $usuario->email !== $datos['email']) {
                return false;
            }

            return Password::broker('users')->reset([
                'id' => $usuario->id,
                'email' => $usuario->email,
                'estado_cuenta' => 'activa',
                'token' => $datos['token'],
                'password' => $contrasena,
            ], function (User $usuario, #[\SensitiveParameter] string $password): void {
                $usuario->forceFill(['password' => Hash::make($password)]);
                $usuario->setRememberToken(Str::random(60));
                $usuario->saveOrFail();

                DB::table(config('session.table'))->where('user_id', $usuario->id)->delete();
                DB::afterCommit(fn () => event(new PasswordReset($usuario)));
            }) === Password::PASSWORD_RESET;
        });
    }

    private function bloquearActiva(int $id): ?User
    {
        return User::query()->whereKey($id)->where('estado_cuenta', 'activa')->lockForUpdate()->first();
    }
}
