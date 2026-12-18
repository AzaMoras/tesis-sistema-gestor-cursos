<?php

namespace App\Services;

use App\Models\User;
use App\Services\Soporte\CorreoDeCuenta;
use Illuminate\Auth\Events\Verified;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Mail\Message;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use JsonException;
use Symfony\Component\Mailer\Exception\TransportException;

final class VerificacionCorreo
{
    public function __construct(private CorreoDeCuenta $correo) {}

    public static function usaCodigo(): bool
    {
        return app()->isProduction() || config('auth.verification.private_delivery');
    }

    public function enviar(User $usuario): void
    {
        $minutos = (int) config('auth.verification.expire');
        if (! CorreoDeCuenta::origenPublico() || $minutos < 1 || ! $this->pendiente($usuario)
            || ! $this->correo->reservarEntrega('verificacion', [
                'verificacion:cuenta:'.$usuario->getKey() => [config('auth.verification.deliveries_per_account_hour'), 3600],
            ])) {
            throw new TransportException('El envío de verificación no está disponible.');
        }

        $codigo = Crypt::encryptString(json_encode([
            'flujo' => 'verificacion-correo',
            'huella' => $this->huella($usuario),
            'vence' => now()->addMinutes($minutos)->timestamp,
        ], JSON_THROW_ON_ERROR));
        Mail::mailer('recuperacion')->send(['text' => 'email.verificacion-correo'],
            compact('codigo', 'minutos'),
            fn (Message $mensaje) => $mensaje->to($usuario->email)->subject('Verifica tu correo en Aula Verde'));
    }

    public function confirmar(User $actor, #[\SensitiveParameter] string $codigo): bool
    {
        try {
            $datos = json_decode(Crypt::decryptString($codigo), true, flags: JSON_THROW_ON_ERROR);
        } catch (DecryptException|JsonException) {
            return false;
        }

        $usuario = DB::transaction(function () use ($actor, $datos): ?User {
            $actual = User::query()->lockForUpdate()->find($actor->getKey());
            if (! $actual || ! $this->pendiente($actual) || ($datos['flujo'] ?? null) !== 'verificacion-correo'
                || ! is_int($datos['vence'] ?? null) || $datos['vence'] <= now()->timestamp
                || ! is_string($datos['huella'] ?? null) || ! hash_equals($this->huella($actual), $datos['huella'])) {
                return null;
            }

            return $actual->markEmailAsVerified() ? $actual : null;
        }, 3);
        if (! $usuario) {
            return false;
        }

        event(new Verified($usuario));

        return true;
    }

    private function pendiente(User $usuario): bool
    {
        return $usuario->estado_cuenta === 'activa' && ! $usuario->activacion_pendiente && ! $usuario->hasVerifiedEmail();
    }

    private function huella(User $usuario): string
    {
        return hash_hmac('sha256', json_encode([
            'verificacion-correo', $usuario->getKey(), $usuario->getEmailForVerification(),
            (int) $usuario->version_acceso, $usuario->getAuthPassword(),
        ], JSON_THROW_ON_ERROR), config('app.key'));
    }
}
