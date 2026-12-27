<?php

namespace App\Services;

use App\Jobs\EnviarInvitacionCuenta;
use App\Models\Inactivo;
use App\Models\Institucion;
use App\Models\InvitacionCuenta;
use App\Models\Rol;
use App\Models\User;
use App\Models\UsuarioRol;
use App\Services\Soporte\AuditoriaService;
use App\Services\Soporte\CorreoDeCuenta;
use App\Services\Soporte\CuotasRecuperacion;
use App\Services\Soporte\RevocacionAcceso;
use Closure;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Mail\Message;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;
use LogicException;
use Throwable;

final class InvitacionesCuenta
{
    private const VIGENCIA = 12 * 3600;

    public function __construct(
        private readonly CuotasRecuperacion $cuotas,
        private readonly CorreoDeCuenta $correo,
        private readonly AuditoriaService $auditoria,
        private readonly RevocacionAcceso $acceso,
    ) {}

    public function disponible(): bool
    {
        return config('invitaciones.enabled') && CorreoDeCuenta::origenPublico() !== null;
    }

    /** Adquiere el bloqueo compartido de cola antes de los bloqueos de administración y cuenta. */
    public function conEmision(Closure $operacion): mixed
    {
        if (! $this->disponible()) {
            throw new AuthorizationException('El envío de invitaciones no está habilitado.');
        }
        if (config('queue.connections.mail.driver') !== 'database'
            || DB::connection(config('queue.connections.mail.connection')) !== DB::connection()) {
            throw new LogicException('La cola mail debe compartir la conexión de las cuentas.');
        }

        return $this->cuotas->conColaBloqueada($operacion);
    }

    /** El llamador autoriza al operador y mantiene el bloqueo de cuenta dentro de conEmision. */
    public function emitirBloqueada(User $actor, User $usuario, ?UsuarioRol $asignacion = null): void
    {
        if (! $this->elegible($usuario, $asignacion)) {
            throw ValidationException::withMessages(['invitacion' => 'La cuenta no admite una invitación en su estado actual.']);
        }
        $cola = Queue::connection('mail');
        if ($cola->size('mail') >= config('recuperacion.capacidad_cola') || ! $this->cuotas->reservar([
            'invitaciones:cuenta:'.$usuario->id => [config('invitaciones.emisiones_cuenta'), 3600],
            'invitaciones:operador:'.$actor->id => [config('invitaciones.emisiones_operador'), 3600],
        ])) {
            throw ValidationException::withMessages(['invitacion' => 'Se alcanzó el límite de invitaciones. Intenta más tarde.']);
        }

        $this->invalidarBloqueada($actor, $usuario, 'reenvio');
        $token = bin2hex(random_bytes(32));
        $ahora = now()->timestamp;
        $invitacion = InvitacionCuenta::forceCreate([
            'user_id' => $asignacion === null ? $usuario->id : null,
            'asignacion_id' => $asignacion?->id,
            'token_hash' => hash('sha256', $token),
            'correo_hash' => hash('sha256', $usuario->email),
            'emitida_en' => $ahora,
            'expira_en' => $ahora + self::VIGENCIA,
        ]);
        $this->auditoria->registrar($actor, $asignacion?->institucion_id, 'invitaciones.emitir', $invitacion, ['usuario_id' => $usuario->id]);
        $cola->push((new EnviarInvitacionCuenta($usuario->id, $invitacion->id, $token, $invitacion->expira_en))->beforeCommit(), '', 'mail');
    }

    public function reenviarBloqueada(User $actor, User $usuario, ?int $institucionId = null): void
    {
        [$invitacion, $asignacion] = $this->invitacionAdministrable($usuario, $institucionId);
        if ($invitacion->asignacion_id !== null && $asignacion === null) {
            throw ValidationException::withMessages(['invitacion' => 'El acceso de origen de la invitación no está disponible.']);
        }
        $this->emitirBloqueada($actor, $usuario, $asignacion);
    }

    public function permiteReenvio(User $usuario, ?int $institucionId = null): bool
    {
        $invitacion = $usuario->ultimaInvitacion;
        if (! $this->disponible() || ! $invitacion || ! $usuario->activacion_pendiente || $usuario->estado_cuenta !== 'pendiente') {
            return false;
        }
        $asignacion = $invitacion->asignacion;

        return ($institucionId === null || $institucionId === (int) $asignacion?->institucion_id)
            && ($invitacion->asignacion_id === null || $asignacion !== null) && $this->elegible($usuario, $asignacion);
    }

    public function revocarBloqueada(User $actor, User $usuario, ?int $institucionId = null): void
    {
        $this->invitacionAdministrable($usuario, $institucionId);
        $this->invalidarBloqueada($actor, $usuario, 'revocacion');
    }

    /** El llamador mantiene bloqueada la cuenta. El ámbito limita la invalidación al acceso afectado. */
    public function invalidarBloqueada(?User $actor, User $usuario, string $motivo, ?int $institucionId = null, ?int $asignacionId = null): void
    {
        if (! $usuario->activacion_pendiente) {
            return;
        }
        $invitacion = $this->invitacionBloqueada($usuario);
        if (! $invitacion || ! $invitacion->disponible()) {
            return;
        }
        $asignacion = $invitacion->asignacion()->sharedLock()->first();
        if ($asignacion && (($institucionId !== null && $institucionId !== (int) $asignacion->institucion_id)
            || ($asignacionId !== null && $asignacionId !== (int) $asignacion->id))) {
            return;
        }

        $invitacion->forceFill(['revocada_at' => now()])->saveOrFail();
        $this->auditoria->registrar($actor, $asignacion?->institucion_id ?? $institucionId, 'invitaciones.revocar', $invitacion, [
            'usuario_id' => $usuario->id, 'motivo' => $motivo,
        ]);
    }

    public function aceptar(
        #[\SensitiveParameter] string $token,
        #[\SensitiveParameter] string $password,
        #[\SensitiveParameter] string $confirmacion,
    ): bool {
        if (! $this->disponible() || ! preg_match('/\A[a-f0-9]{64}\z/', $token)) {
            return false;
        }
        Validator::make(['password' => $password, 'password_confirmation' => $confirmacion], [
            'password' => ['bail', 'required', function (string $campo, string $valor, Closure $fallar): void {
                if (strlen($valor) > 72 || str_contains($valor, "\0")) {
                    $fallar('La contraseña debe tener como máximo 72 bytes y no contener caracteres nulos.');
                }
            }, 'confirmed', Password::min(12)->mixedCase()->numbers()->symbols()],
        ])->validate();

        $huella = hash('sha256', $token);
        // Identifica la cuenta sin tomar bloqueos. Toda decisión se revalida después de bloquearla.
        $referencia = InvitacionCuenta::query()->fromSub(InvitacionCuenta::consultaConDestinatario(), 'invitaciones_cuenta')
            ->useWritePdo()->where('token_hash', $huella)->first(['id', 'destinatario_id']);
        if (! $referencia) {
            return false;
        }

        return DB::transaction(function () use ($referencia, $huella, $password): bool {
            $usuario = User::query()->lockForUpdate()->find($referencia->destinatario_id);
            $invitacion = $usuario ? $this->invitacionBloqueada($usuario, $referencia->id) : null;
            if (! $invitacion || ! $this->vigente($usuario, $invitacion, $huella)) {
                return false;
            }
            $usuario->password = $password;
            if (! $invitacion->disponible()) {
                return false;
            }
            $ahora = now();
            $invitacion->forceFill(['aceptada_at' => $ahora])->saveOrFail();
            $usuario->forceFill(['email_verified_at' => $ahora, 'activacion_pendiente' => false, 'estado_cuenta' => 'activa']);
            $this->acceso->revocar($usuario);
            $this->auditoria->registrar($usuario, $invitacion->asignacion?->institucion_id, 'invitaciones.aceptar', $invitacion, ['usuario_id' => $usuario->id]);

            return true;
        }, 3);
    }

    /** Devuelve falso cuando el trabajo debe reintentarse. Los fallos SMTP consumen presupuesto. */
    public function entregar(int $id, int $invitacionId, #[\SensitiveParameter] string $token): bool
    {
        if (! $this->disponible()) {
            return true;
        }
        $huella = hash('sha256', $token);
        $url = CorreoDeCuenta::origenPublico().route('invitaciones.aceptar', absolute: false).'#'.$token;

        return DB::transaction(function () use ($id, $invitacionId, $huella, $token, $url): bool {
            $usuario = User::query()->lockForUpdate()->find($id);
            $invitacion = $usuario ? $this->invitacionBloqueada($usuario, $invitacionId) : null;
            if (! $invitacion || $invitacion->enviada_at || ! $this->vigente($usuario, $invitacion, $huella)) {
                return true;
            }
            if (! $this->correo->reservarEntrega('invitaciones')) {
                return false;
            }
            if (! $invitacion->disponible()) {
                return true;
            }

            try {
                $envio = Mail::mailer('recuperacion')->send(['html' => 'email.invitacion-cuenta-html', 'text' => 'email.invitacion-cuenta'], ['url' => $url, 'codigo' => $token],
                    fn (Message $mensaje) => $mensaje->to($usuario->email)->subject('Activa tu cuenta en Aula Verde'));
            } catch (Throwable) {
                return false;
            }
            if ($envio === null) {
                return false;
            }
            $invitacion->forceFill(['enviada_at' => now()])->saveOrFail();
            $this->auditoria->registrar(null, $invitacion->asignacion?->institucion_id, 'invitaciones.enviar', $invitacion, ['usuario_id' => $usuario->id]);

            return true;
        });
    }

    public function registrarEnvioAgotado(int $usuarioId, int $invitacionId): void
    {
        DB::transaction(function () use ($usuarioId, $invitacionId): void {
            $usuario = User::query()->lockForUpdate()->find($usuarioId);
            $ultima = $usuario ? $this->invitacionBloqueada($usuario) : null;
            if ($ultima?->id === $invitacionId && $ultima->enviada_at === null) {
                $this->invalidarBloqueada(null, $usuario, 'envio_agotado');
            }
        }, 3);
    }

    /** @return array{InvitacionCuenta, ?UsuarioRol} */
    private function invitacionAdministrable(User $usuario, ?int $institucionId): array
    {
        $invitacion = $this->invitacionBloqueada($usuario);
        if (! $invitacion || ! $usuario->activacion_pendiente || $usuario->trashed()) {
            throw ValidationException::withMessages(['invitacion' => 'La cuenta no tiene una activación pendiente.']);
        }
        $asignacion = $invitacion->asignacion()->sharedLock()->first();
        if ($institucionId !== null && $institucionId !== (int) $asignacion?->institucion_id) {
            throw new AuthorizationException('La invitación corresponde a otro ámbito administrativo.');
        }

        return [$invitacion, $asignacion];
    }

    private function invitacionBloqueada(User $usuario, ?int $id = null): ?InvitacionCuenta
    {
        $directas = InvitacionCuenta::query()->destinatarioDirecto($usuario->id)->lockForUpdate();
        $institucionales = InvitacionCuenta::query()->destinatarioInstitucional($usuario->id)->lockForUpdate();
        if ($id !== null) {
            return $directas->find($id) ?? $institucionales->find($id);
        }

        $directa = $directas->latest('id')->first();
        $institucional = $institucionales->latest('id')->first();

        return ($directa?->id ?? 0) > ($institucional?->id ?? 0) ? $directa : $institucional;
    }

    private function vigente(User $usuario, InvitacionCuenta $invitacion, string $huella): bool
    {
        if (! $invitacion->disponible() || ! hash_equals($invitacion->token_hash, $huella)
            || ! hash_equals($invitacion->correo_hash, hash('sha256', $usuario->email))) {
            return false;
        }
        $asignacion = $invitacion->asignacion()->sharedLock()->first();

        return ($invitacion->asignacion_id === null || $asignacion !== null) && $this->elegible($usuario, $asignacion);
    }

    private function elegible(User $usuario, ?UsuarioRol $asignacion): bool
    {
        if ($usuario->trashed() || ! $usuario->activacion_pendiente || $usuario->estado_cuenta !== 'pendiente') {
            return false;
        }

        return $asignacion === null || ((int) $asignacion->user_id === (int) $usuario->id
            && Institucion::query()->where('estado', 'activa')->sharedLock()->find($asignacion->institucion_id, ['id']) !== null
            && Rol::query()->whereNotIn('clave', Rol::EXCLUIDOS_DEL_AMBITO_INSTITUCIONAL)->sharedLock()->find($asignacion->rol_id, ['id']) !== null
            && Inactivo::suspensionesDeAcceso($asignacion->institucion_id, $usuario->id)->sharedLock()->first(['id']) === null
            && $asignacion->revocacionesVigentes()->sharedLock()->first(['id']) === null);
    }
}
