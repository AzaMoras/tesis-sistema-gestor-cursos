<?php

use App\Models\Rol;
use App\Models\User;
use App\Services\AdministracionGlobalService;
use App\Services\Soporte\RevocacionAcceso;
use App\Services\SuperadministradoresService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Contracts\Http\Kernel as HttpKernel;
use Illuminate\Cookie\CookieValuePrefix;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\Process\Process;

require dirname(__DIR__, 2).'/vendor/autoload.php';

$app = require dirname(__DIR__, 2).'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

function comprobar(bool $condicion, string $mensaje): void
{
    if (! $condicion) {
        throw new RuntimeException($mensaje);
    }
}

function rolGlobal(): Rol
{
    return Rol::query()->where('clave', Rol::SUPERADMINISTRADOR)->sole();
}

function clavePrueba(): string
{
    return 'Aa1!'.bin2hex(random_bytes(16));
}

function ejecutarOperacion(array $operacion): void
{
    $servicio = app(SuperadministradoresService::class);
    if ($operacion[0] === 'inicializar') {
        $password = clavePrueba();
        try {
            $servicio->inicializar('Superadministrador de prueba', $operacion[1], $password, $password);
            echo "completada\n";
        } catch (ValidationException $error) {
            comprobar(isset($error->errors()['inicializacion']), 'La inicialización falló por otro motivo.');
            echo "ya inicializada\n";
        }

        return;
    }
    if ($operacion[0] === 'respuesta_tardia') {
        escribirSesionTardia((int) $operacion[1], $operacion[2], $operacion[3]);

        return;
    }

    [$accion, $actorId, $objetivoId] = $operacion;
    comprobar(in_array($accion, ['desactivar', 'revocar'], true), 'Operación de ensayo desconocida.');
    $actor = User::query()->findOrFail((int) $actorId);
    $global = app(AdministracionGlobalService::class);
    try {
        if ($accion === 'desactivar') {
            $global->cambiarEstado($actor, (int) $objetivoId, false, 'Concurrencia de prueba');
        } else {
            $global->cambiarRolGlobal($actor, (int) $objetivoId, false, 'Concurrencia de prueba');
        }
        echo "completada\n";
    } catch (AuthorizationException) {
        echo "actor perdió acceso\n";
    }
}

function escribirSesionTardia(int $usuarioId, string $id, string $barrera): void
{
    $usuario = User::findOrFail($usuarioId);
    $guard = Auth::guard('web');
    $guard->setUser($usuario);
    $sesion = app('session.store');
    $sesion->setId($id);
    $sesion->start();
    $sesion->put($guard->getName(), $usuario->id);
    $sesion->put(RevocacionAcceso::VERSION_SESION, (int) $usuario->version_acceso);
    echo "versión anterior leída\n";
    comprobar((int) DB::selectOne('SELECT GET_LOCK(?, 20) AS adquirido', [$barrera])->adquirido === 1, 'No se liberó la respuesta tardía.');
    $sesion->save();
    DB::selectOne('SELECT RELEASE_LOCK(?)', [$barrera]);
}

function probarRespuestaTardia(User $actor): void
{
    $global = app(AdministracionGlobalService::class);
    $usuario = User::forceCreate([
        'name' => 'Participante de ensayo', 'email' => 'respuesta-tardia@example.test',
        'password' => clavePrueba(), 'estado_cuenta' => 'activa', 'remember_token' => Str::random(60),
    ]);
    $vieja = Str::random(40);
    DB::table('sessions')->insert(['id' => $vieja, 'user_id' => $usuario->id, 'payload' => base64_encode(serialize([])), 'last_activity' => time()]);
    $token = Password::broker('users')->createToken($usuario);
    $recordatorio = $usuario->remember_token;
    $tardia = Str::random(40);
    $barrera = 'respuesta-tardia-'.Str::random(20);
    comprobar((int) DB::selectOne('SELECT GET_LOCK(?, 5) AS adquirido', [$barrera])->adquirido === 1, 'No se pudo aislar la respuesta tardía.');
    $proceso = new Process([PHP_BINARY, __FILE__, 'respuesta_tardia', (string) $usuario->id, $tardia, $barrera]);
    $proceso->setTimeout(30);
    try {
        $proceso->start();
        comprobar($proceso->waitUntil(fn (string $tipo, string $salida) => str_contains($salida, 'anterior leída')),
            'La otra conexión no leyó la versión anterior.');
        $global->cambiarEstado($actor, $usuario->id, false, 'Baja de prueba');
        comprobar(! DB::table('sessions')->where('id', $vieja)->exists()
            && ! Password::broker('users')->tokenExists($usuario, $token)
            && $usuario->fresh()->remember_token !== $recordatorio, 'La baja dejó credenciales vigentes.');
        $global->cambiarEstado($actor, $usuario->id, true);
        DB::selectOne('SELECT RELEASE_LOCK(?)', [$barrera]);
        comprobar($proceso->wait() === 0 && DB::table('sessions')->where('id', $tardia)->exists(),
            'La otra conexión no guardó la respuesta tardía.');
    } finally {
        DB::selectOne('SELECT RELEASE_LOCK(?)', [$barrera]);
        if ($proceso->isRunning()) {
            $proceso->stop();
        }
    }

    Auth::forgetGuards();
    $cookie = config('session.cookie');
    $encrypter = app('encrypter');
    $valor = $encrypter->encrypt(CookieValuePrefix::create($cookie, $encrypter->getKey()).$tardia, false);
    $request = Request::create('/mi-cuenta', 'GET', [], [$cookie => $valor], [], ['HTTP_ACCEPT' => 'application/json']);
    $respuesta = app(HttpKernel::class)->handle($request);
    comprobar($respuesta->getStatusCode() === 401 && ! DB::table('sessions')->where('id', $tardia)->exists(),
        'La respuesta tardía recuperó una sesión utilizable.');
    echo "Baja y reactivación: token invalidado, recordatorio rotado y sesión tardía rechazada con HTTP 401.\n";
}

function competir(array $operaciones): array
{
    $procesos = [];
    DB::beginTransaction();
    try {
        Rol::query()->whereKey(rolGlobal()->getKey())->lockForUpdate()->firstOrFail();
        foreach ($operaciones as $operacion) {
            $proceso = new Process([PHP_BINARY, __FILE__, ...$operacion]);
            $proceso->setTimeout(30);
            $proceso->start();
            $procesos[] = $proceso;
        }

        // MariaDB muestra las consultas en espera de otras conexiones del mismo usuario.
        $limite = microtime(true) + 10;
        do {
            $enEspera = DB::table('information_schema.PROCESSLIST')->where('DB', DB::connection()->getDatabaseName())
                ->whereRaw('ID <> CONNECTION_ID()')
                ->whereRaw("LOWER(INFO) LIKE 'select%from%roles%for update%'")->count();
            if ($enEspera === count($procesos)) {
                break;
            }
            comprobar(! in_array(false, array_map(fn (Process $proceso) => $proceso->isRunning(), $procesos), true),
                'Un proceso terminó antes de esperar por el bloqueo compartido.');
            usleep(50_000);
        } while (microtime(true) < $limite);
        comprobar($enEspera === count($procesos), 'No se observaron los dos procesos esperando el mismo bloqueo.');
        DB::commit();

        $resultados = [];
        foreach ($procesos as $proceso) {
            comprobar($proceso->wait() === 0, 'Un proceso de ensayo falló.');
            $resultados[] = trim($proceso->getOutput());
        }
        sort($resultados);

        return $resultados;
    } finally {
        if (DB::transactionLevel() > 0) {
            DB::rollBack();
        }
        foreach ($procesos as $proceso) {
            if ($proceso->isRunning()) {
                $proceso->stop();
            }
        }
    }
}

try {
    $base = DB::connection();
    comprobar($app->environment('testing') && $base->getDriverName() === 'mariadb'
        && $base->getConfig('host') === 'aula43-ensayo-db'
        && preg_match('/\Aaula43_test_concurrencia(?:_[a-z0-9]+)?\z/', $base->getDatabaseName()) === 1
        && $base->selectOne('SELECT DATABASE() AS nombre')->nombre === $base->getDatabaseName(),
        'Esta prueba requiere la base descartable aula43_test_concurrencia en Docker aislado.');

    if (isset($argv[1])) {
        ejecutarOperacion(array_slice($argv, 1));
        exit(0);
    }

    comprobar(User::query()->count() === 0 && rolGlobal()->inicializado_global_at === null, 'Se requiere una base recién migrada.');
    $altas = competir([
        ['inicializar', 'primera-a@example.test'],
        ['inicializar', 'primera-b@example.test'],
    ]);
    comprobar($altas === ['completada', 'ya inicializada'], 'La inicialización concurrente no dejó exactamente una cuenta.');
    $primero = User::query()->sole();
    comprobar($primero->asignacionesGlobales()->count() === 1
        && DB::table('bitacora')->where('accion', 'superadministracion.inicializar')->count() === 1,
        'La inicialización no dejó exactamente una asignación y una entrada de bitácora.');
    echo "Inicialización concurrente: dos procesos en espera, una cuenta y una entrada de auditoría.\n";

    $segundo = new User(['name' => 'Segundo para ensayo', 'email' => 'segundo@example.test', 'password' => clavePrueba()]);
    $segundo->estado_cuenta = 'activa';
    $segundo->saveOrFail();
    app(AdministracionGlobalService::class)->cambiarRolGlobal($primero, $segundo->id, true);

    $cambios = competir([
        ['desactivar', (string) $primero->id, (string) $segundo->id],
        ['revocar', (string) $segundo->id, (string) $primero->id],
    ]);
    comprobar($cambios === ['actor perdió acceso', 'completada'], 'La baja y revocación cruzadas no quedaron serializadas.');
    $activos = User::all()->filter(fn (User $usuario) => Gate::forUser($usuario)->allows('superadministracion.acceder'));
    comprobar($activos->count() === 1 && DB::table('bitacora')
        ->whereIn('accion', ['superadministracion.cuenta_desactivar', 'superadministracion.rol_global_revocar'])->count() === 1,
        'Los cambios cruzados no preservaron exactamente un Superadministrador activo y su auditoría.');
    echo "Baja y revocación concurrentes: dos procesos en espera, un cambio auditado y un Superadministrador activo.\n";
    probarRespuestaTardia($activos->sole());
} catch (Throwable $error) {
    fwrite(STDERR, ($error::class === RuntimeException::class ? $error->getMessage() : $error::class).PHP_EOL);
    exit(1);
}
