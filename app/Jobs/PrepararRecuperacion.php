<?php

namespace App\Jobs;

use App\Services\RecuperacionContrasena;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use RuntimeException;
use Throwable;

final class PrepararRecuperacion implements ShouldBeEncrypted, ShouldQueue
{
    use Queueable;

    public function __construct(#[\SensitiveParameter] public readonly string $correo, public readonly int $caduca) {}

    public function handle(RecuperacionContrasena $recuperacion): void
    {
        try {
            $recuperacion->preparar($this->correo, $this->caduca, fn () => $this->delete());
        } catch (Throwable) {
            throw new RuntimeException('No se pudo preparar el correo de recuperación.');
        }
    }
}
