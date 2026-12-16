<?php

namespace App\Jobs;

use App\Services\InvitacionesCuenta;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use RuntimeException;
use Throwable;

final class EnviarInvitacionCuenta implements ShouldBeEncrypted, ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public int $backoff = 60;

    public function __construct(
        public readonly int $usuario,
        public readonly int $invitacion,
        #[\SensitiveParameter] private readonly string $token,
        public readonly int $caduca,
    ) {}

    public function handle(InvitacionesCuenta $invitaciones): void
    {
        if ($this->caduca <= now()->timestamp) {
            return;
        }
        try {
            if ($invitaciones->entregar($this->usuario, $this->invitacion, $this->token)) {
                return;
            }
        } catch (Throwable) {
            // El transporte y sus excepciones pueden contener el enlace de activación.
        }

        throw new RuntimeException('No se completó la entrega de la invitación.');
    }

    public function failed(): void
    {
        try {
            app(InvitacionesCuenta::class)->registrarEnvioAgotado($this->usuario, $this->invitacion);
        } catch (Throwable) {
            report(new RuntimeException('No se pudo registrar el agotamiento de la entrega de una invitación.'));
        }
    }
}
