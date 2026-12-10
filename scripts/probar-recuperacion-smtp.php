<?php

use App\Models\User;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Mail\Events\MessageSending;
use Illuminate\Mail\Events\MessageSent;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Symfony\Component\Mailer\Envelope;

require __DIR__.'/../vendor/autoload.php';

final class ErrorPruebaRecuperacion extends RuntimeException {}

function leerDato(string $etiqueta, bool $oculto = false): string
{
    if ($oculto && (! stream_isatty(STDIN) || system('stty -echo', $estado) === false || $estado !== 0)) {
        throw new ErrorPruebaRecuperacion('La entrada privada requiere una terminal interactiva.');
    }

    try {
        fwrite(STDERR, $etiqueta.' ');
        $dato = fgets(STDIN);
    } finally {
        if ($oculto) {
            system('stty echo');
            fwrite(STDERR, PHP_EOL);
        }
    }

    if ($dato === false || trim($dato) === '') {
        throw new ErrorPruebaRecuperacion('Falta un dato requerido.');
    }

    return trim($dato);
}

try {
    $app = require __DIR__.'/../bootstrap/app.php';
    $app->make(Kernel::class)->bootstrap();

    $archivo = '/var/www/html/storage/app/private/aula38-prueba.sqlite';
    if (! $app->environment('testing') || $app->configurationIsCached()
        || config('app.url') !== 'http://127.0.0.1:8388'
        || config('database.default') !== 'sqlite'
        || config('database.connections.sqlite.database') !== $archivo
        || config('database.connections.sqlite.url')) {
        throw new ErrorPruebaRecuperacion('Se requiere el entorno aislado de recuperación.');
    }

    $modo = $argv[1] ?? '';
    if ($modo === 'cuenta') {
        $correo = mb_strtolower(leerDato('Buzón de la única cuenta de prueba:'));
        if (! filter_var($correo, FILTER_VALIDATE_EMAIL)) {
            throw new ErrorPruebaRecuperacion('El buzón indicado no es válido.');
        }

        if ((! is_file($archivo) && ! touch($archivo)) || Artisan::call('migrate', ['--force' => true]) !== 0) {
            throw new ErrorPruebaRecuperacion('No se pudo inicializar la base de prueba.');
        }

        DB::transaction(function () use ($correo): void {
            if (User::withTrashed()->exists()) {
                throw new ErrorPruebaRecuperacion('La base ya tiene una cuenta. Empieza con un volumen de prueba vacío.');
            }

            $usuario = new User(['name' => 'Prueba de recuperación', 'email' => $correo, 'password' => bin2hex(random_bytes(24))]);
            $usuario->estado_cuenta = 'activa';
            $usuario->save();
        });

        fwrite(STDOUT, "Cuenta de prueba preparada.\n");
        exit(0);
    }

    if ($modo === 'estado') {
        printf(
            "Usuarios: %d. Trabajos pendientes: %d. Fallidos: %d. Tokens: %d.\n",
            User::withTrashed()->count(),
            DB::table('jobs')->where('queue', 'mail')->count(),
            DB::table('failed_jobs')->where('connection', 'mail')->where('queue', 'mail')->count(),
            DB::table('password_reset_tokens')->count(),
        );
        exit(0);
    }

    if (! in_array($modo, ['mailpit', 'brevo'], true)) {
        throw new ErrorPruebaRecuperacion('Indica cuenta, estado, mailpit o brevo.');
    }

    $usuarios = User::withTrashed()->limit(2)->get();
    $usuario = $usuarios->first();
    if ($usuarios->count() !== 1 || $usuario->trashed() || $usuario->estado_cuenta !== 'activa') {
        throw new ErrorPruebaRecuperacion('Se requiere exactamente una cuenta activa de prueba.');
    }

    $correo = $usuario->email;
    if ($modo === 'brevo') {
        if (mb_strtolower(leerDato('Confirma el buzón autorizado:')) !== $correo
            || str_ends_with($correo, '.test')) {
            throw new ErrorPruebaRecuperacion('El buzón autorizado debe coincidir con la cuenta de prueba.');
        }

        $remitente = leerDato('Dirección del remitente validado en Brevo:');
        if (! filter_var($remitente, FILTER_VALIDATE_EMAIL)) {
            throw new ErrorPruebaRecuperacion('El remitente indicado no es válido.');
        }

        config([
            'mail.from.address' => $remitente,
            'mail.mailers.recuperacion.host' => 'smtp-relay.brevo.com',
            'mail.mailers.recuperacion.port' => 587,
            'mail.mailers.recuperacion.require_tls' => true,
            'mail.mailers.recuperacion.username' => leerDato('Login SMTP de Brevo:', true),
            'mail.mailers.recuperacion.password' => leerDato('Clave SMTP de Brevo:', true),
        ]);
    } elseif (! str_ends_with($correo, '@example.test')) {
        throw new ErrorPruebaRecuperacion('Para Mailpit usa exclusivamente un buzón ficticio @example.test.');
    }

    $enviados = 0;
    Event::listen(MessageSending::class, static function (MessageSending $evento) use ($correo, &$enviados): void {
        $destinos = Envelope::create($evento->message)->getRecipients();
        if ($enviados || count($destinos) !== 1 || $destinos[0]->getAddress() !== $correo) {
            throw new ErrorPruebaRecuperacion('Destino no autorizado o envío de prueba ya realizado.');
        }
    });
    Event::listen(MessageSent::class, static function () use (&$enviados): void {
        $enviados++;
    });

    $resultado = Artisan::call('queue:work', [
        'connection' => 'mail',
        '--queue' => 'mail',
        '--stop-when-empty' => true,
        '--max-jobs' => 2,
        '--tries' => 3,
        '--backoff' => 30,
        '--timeout' => 30,
    ]);

    if ($resultado !== 0 || $enviados !== 1) {
        throw new ErrorPruebaRecuperacion('No se confirmó un envío SMTP. Revisa el estado de la cola sin exponer el mensaje.');
    }

    fwrite(STDOUT, "El transporte SMTP aceptó un mensaje para el buzón de prueba.\n");
} catch (Throwable $error) {
    fwrite(STDERR, ($error instanceof ErrorPruebaRecuperacion ? $error->getMessage() : 'Falló la prueba aislada.').PHP_EOL);
    exit(1);
}
