<?php

namespace App\Jobs;

use App\Services\RecuperacionContrasena;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use RuntimeException;
use Throwable;

final class EnviarRecuperacion implements ShouldBeEncrypted, ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public function __construct(
        public readonly int $usuario,
        #[\SensitiveParameter] public readonly string $correo,
        #[\SensitiveParameter] public readonly string $token,
        #[\SensitiveParameter] public readonly string $codigo,
        public readonly int $caduca,
    ) {}

    public function backoff(): int
    {
        return max(30, config('auth.passwords.users.throttle'));
    }

    public function handle(RecuperacionContrasena $recuperacion): void
    {
        try {
            $recuperacion->entregar($this->usuario, $this->correo, $this->token, $this->codigo, $this->caduca);
        } catch (Throwable) {
            // Las excepciones SMTP pueden contener direcciones o información del transporte.
            throw new RuntimeException('Falló el envío SMTP de recuperación.');
        }
    }
}
