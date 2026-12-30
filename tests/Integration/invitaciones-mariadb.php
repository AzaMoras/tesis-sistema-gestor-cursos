<?php

use App\Jobs\EnviarInvitacionCuenta;
use App\Models\Institucion;
use App\Models\Permiso;
use App\Models\Rol;
use App\Models\User;
use App\Services\AdministracionGlobalService;
use App\Services\AdministracionUsuariosService;
use App\Services\InvitacionesCuenta;
use App\Services\Soporte\CorreoDeCuenta;
use App\Services\SuperadministradoresService;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Symfony\Component\Process\Process;

require dirname(__DIR__, 2).'/vendor/autoload.php';

function comprobar(bool $condicion, string $mensaje): void
{
    if (! $condicion) {
        throw new RuntimeException($mensaje);
    }
}

const CLAVE_PRUEBA = 'ClaveAislada!5726';
const MIGRACION = '2026_12_15_000001_add_invitaciones_cuenta.php';
const MIGRACION_DESTINATARIO = '2026_12_23_000003_normalizar_destinatario_invitaciones.php';

comprobar(getenv('APP_ENV') === 'testing' && ! is_file(dirname(__DIR__, 2).'/bootstrap/cache/config.php'), 'Falta el entorno de ensayo aislado.');
comprobar(getenv('ISSUE57_DB_PASSWORD') !== false && getenv('ISSUE57_APP_KEY') !== false, 'Faltan las credenciales efímeras del ensayo.');
$base = (string) getenv('ISSUE57_DB_NAME');
comprobar(preg_match('/\Aaula_test_issue57(?:_[a-z0-9]+)?\z/', $base) === 1, 'Falta un nombre de base de ensayo válido.');
$dockerAislado = getenv('ISSUE57_DOCKER_TEST') === '1';
comprobar(! $dockerAislado || ($base === 'aula_test_issue57_concurrencia' && getenv('DB_HOST') === 'db'
    && getenv('DB_DATABASE') === 'aula_test_issue57'), 'El ensayo requiere la configuración del Compose aislado.');
$app = require dirname(__DIR__, 2).'/bootstrap/app.php';
$app->loadEnvironmentFrom('.env.issue57-isolated');
$app->make(Kernel::class)->bootstrap();
config([
    'app.url' => 'http://aula.example.test',
    'app.key' => getenv('ISSUE57_APP_KEY'),
    'database.default' => 'mariadb',
    'database.connections' => ['mariadb' => [
        'driver' => 'mariadb', 'host' => $dockerAislado ? 'db' : '127.0.0.1', 'port' => $dockerAislado ? 3306 : 33357, 'database' => $base,
        'username' => 'root', 'password' => getenv('ISSUE57_DB_PASSWORD'),
        'charset' => 'utf8mb4', 'collation' => 'utf8mb4_unicode_ci', 'strict' => true, 'prefix' => '',
        'isolation_level' => config('database.connections.mariadb.isolation_level'),
    ]],
    'invitaciones.enabled' => true,
    'session.driver' => 'database',
    'mail.mailers.recuperacion' => ['transport' => 'array'],
    'correo_cuentas.entregas_cinco_minutos' => 3,
    'logging.default' => 'null',
]);
DB::purge('mariadb');

function validarServidor(): string
{
    $instancia = DB::selectOne('SELECT VERSION() AS version, @@port AS puerto, @@datadir AS directorio, DATABASE() AS base');
    $directorio = rtrim(str_replace('\\', '/', $instancia->directorio), '/');
    $aislada = getenv('ISSUE57_DOCKER_TEST') === '1'
        ? str_starts_with($instancia->version, '11.8.9-MariaDB') && (int) $instancia->puerto === 3306 && $directorio === '/var/lib/mysql'
        : str_contains($instancia->version, 'MariaDB') && (int) $instancia->puerto === 33357 && str_ends_with($directorio, '/issue57-mariadb');
    comprobar($aislada && $instancia->base === config('database.connections.mariadb.database'), 'La conexión no corresponde a la instancia aislada ('.$instancia->version.', '.$instancia->puerto.', '.$directorio.', '.$instancia->base.').');

    return $instancia->version;
}

function ejecutar(array $datos): bool
{
    $usuarios = app(AdministracionUsuariosService::class);
    $global = app(AdministracionGlobalService::class);
    $servicio = app(InvitacionesCuenta::class);
    $id = $datos['usuario'] ?? 0;
    $actor = isset($datos['actor']) ? User::findOrFail($datos['actor']) : null;

    try {
        switch ($datos['accion']) {
            case 'aceptar':
                return $servicio->aceptar($datos['codigo'], CLAVE_PRUEBA, CLAVE_PRUEBA);
            case 'reenviar':
                $usuarios->reenviarInvitacion($actor, $datos['institucion'], $id);
                break;
            case 'correo':
                $global->editarCuenta($actor, $id, 'Personal de ensayo', 'edicion@example.test');
                break;
            case 'suspension':
                $global->cambiarEstado($actor, $id, false, 'Ensayo de concurrencia');
                break;
            case 'revocar':
                $usuarios->revocarRol($actor, $datos['institucion'], $id, 'coordinador', 'Ensayo de concurrencia');
                break;
            case 'entregar':
                return $servicio->entregar($id, $datos['invitacion'], $datos['codigo']);
            case 'cuota':
                return app(CorreoDeCuenta::class)->reservarEntrega($datos['flujo']);
            default:
                throw new RuntimeException('Operación de ensayo desconocida.');
        }
    } catch (ValidationException $error) {
        comprobar(isset($error->errors()['invitacion']), 'La operación fue rechazada por un motivo inesperado.');

        return false;
    }

    return true;
}

function rutaMarca(string $marca): string
{
    $directorio = getenv('ISSUE57_DOCKER_TEST') === '1' ? sys_get_temp_dir() : storage_path('framework/testing/issue57-mariadb');

    return $directorio.'/'.$marca;
}

/** @return array{Process, int} */
function iniciar(array $datos): array
{
    $marca = 'conexion-'.bin2hex(random_bytes(12));
    $ruta = rutaMarca($marca);
    $proceso = new Process([PHP_BINARY, __FILE__, 'operacion'], __DIR__);
    $proceso->setInput(json_encode($datos + ['marca' => $marca], JSON_THROW_ON_ERROR));
    $proceso->setTimeout(45);
    $proceso->start();
    $limite = microtime(true) + 8;
    try {
        do {
            if (is_file($ruta) && ($id = file_get_contents($ruta)) !== false && ctype_digit($id)) {
                return [$proceso, (int) $id];
            }
            usleep(50000);
            clearstatcache(true, $ruta);
        } while (microtime(true) < $limite);
        throw new RuntimeException('El proceso de ensayo no alcanzó la barrera.');
    } finally {
        if (is_file($ruta)) {
            unlink($ruta);
        }
    }
}

function afirmarBloqueo(int $conexion): void
{
    $observador = DB::build(config('database.connections.mariadb'));
    try {
        $limite = microtime(true) + 8;
        do {
            $trx = $observador->selectOne('SELECT trx_state AS estado FROM information_schema.INNODB_TRX WHERE trx_mysql_thread_id = ?', [$conexion]);
            if ($trx?->estado === 'LOCK WAIT') {
                return;
            }
            usleep(100000);
        } while (microtime(true) < $limite);

        $estado = $observador->selectOne('SELECT COMMAND AS comando, STATE AS estado FROM information_schema.PROCESSLIST WHERE ID = ?', [$conexion]);
        $diagnostico = $estado ? $estado->comando.' / '.$estado->estado.' / '.($trx?->estado ?? 'sin transacción') : 'conexión cerrada';
        throw new RuntimeException('La otra conexión no esperó el bloqueo de InnoDB ('.$diagnostico.').');
    } finally {
        $observador->disconnect();
    }
}

function resultado(Process $proceso): bool
{
    comprobar($proceso->wait() === 0, 'El proceso concurrente terminó con un error.');
    comprobar(preg_match('/resultado=([01])/', $proceso->getOutput(), $salida) === 1, 'Falta el resultado concurrente.');

    return $salida[1] === '1';
}

function probarCarrera(array $primera, array $segunda, bool $esperado = false): void
{
    DB::beginTransaction();
    $proceso = null;
    try {
        comprobar(ejecutar($primera), 'Falló la primera operación.');
        [$proceso, $conexion] = iniciar($segunda);
        afirmarBloqueo($conexion);
        DB::commit();
        comprobar(resultado($proceso) === $esperado, 'Resultado concurrente inesperado después de confirmar.');
    } finally {
        if (DB::transactionLevel() > 0) {
            DB::rollBack();
        }
        $proceso?->stop();
    }
}

function probarCuentasIndependientes(array $primera, array $segunda): void
{
    DB::beginTransaction();
    $proceso = null;
    try {
        comprobar($primera['usuario'] !== $segunda['usuario'] && ejecutar($primera), 'Falló la primera cuenta de ensayo.');
        [$proceso] = iniciar($segunda);
        $limite = microtime(true) + 8;
        while ($proceso->isRunning() && microtime(true) < $limite) {
            usleep(50000);
        }
        comprobar(! $proceso->isRunning(), 'La segunda cuenta quedó bloqueada por la primera.');
        comprobar(resultado($proceso), 'La segunda cuenta no completó su operación.');
        DB::commit();
    } finally {
        if (DB::transactionLevel() > 0) {
            DB::rollBack();
        }
        $proceso?->stop();
    }
}

function codigo(User $usuario): array
{
    $payload = json_decode(DB::table('jobs')->latest('id')->first()->payload, true, flags: JSON_THROW_ON_ERROR);
    $trabajo = unserialize(Crypt::decrypt($payload['data']['command']), ['allowed_classes' => [EnviarInvitacionCuenta::class]]);
    comprobar($trabajo->usuario === $usuario->id, 'El trabajo no corresponde a la cuenta de ensayo.');

    return ['usuario' => $usuario->id, 'invitacion' => $trabajo->invitacion, 'codigo' => new ReflectionProperty($trabajo, 'token')->getValue($trabajo)];
}

function ensayar(): void
{
    comprobar(Schema::getTables(config('database.connections.mariadb.database')) === [], 'El ensayo requiere una base recién creada y vacía.');
    $rutas = glob(database_path('migrations/*.php'));
    $rutasPrevias = array_values(array_filter($rutas, fn (string $ruta) => ! in_array(basename($ruta), [MIGRACION, MIGRACION_DESTINATARIO], true)));
    comprobar(Artisan::call('migrate', ['--path' => $rutasPrevias, '--realpath' => true]) === 0, 'Fallaron las migraciones previas.');
    $cantidad = DB::table('migrations')->count();
    comprobar($cantidad === count($rutasPrevias), 'Faltan migraciones previas.');
    $anterior = User::forceCreate(['name' => 'Cuenta preexistente', 'email' => 'anterior@example.test', 'password' => CLAVE_PRUEBA, 'estado_cuenta' => 'activa']);
    $tokenAnterior = Password::broker('users')->createToken($anterior);
    comprobar(Artisan::call('migrate', ['--path' => 'database/migrations/'.MIGRACION]) === 0, 'Falló la migración aditiva.');
    comprobar(DB::table('migrations')->count() === $cantidad + 1 && ! $anterior->fresh()->activacion_pendiente
        && $anterior->fresh()->password === $anterior->password && $anterior->fresh()->estado_cuenta === 'activa'
        && Password::broker('users')->tokenExists($anterior, $tokenAnterior), 'La migración alteró la cuenta o su recuperación.');
    DB::table('users')->where('id', $anterior->id)->update(['email' => 'luego@example.test']);
    comprobar(! Password::broker('users')->tokenExists($anterior, $tokenAnterior), 'El trigger previo dejó de invalidar recuperación.');
    echo 'Migracion aditiva sobre '.$cantidad." migraciones y trigger de recuperacion OK\n";
    comprobar(Artisan::call('migrate', ['--path' => 'database/migrations/'.MIGRACION_DESTINATARIO]) === 0,
        'Falló la normalización de destinatarios.');

    $institucion = Institucion::forceCreate(['nombre' => 'Institución de ensayo', 'slug' => 'issue57', 'estado' => 'activa']);
    $admin = User::forceCreate(['name' => 'Administrador de ensayo', 'email' => 'admin@example.test', 'password' => CLAVE_PRUEBA, 'estado_cuenta' => 'activa']);
    $rol = Rol::forceCreate(['clave' => 'administrador', 'nombre' => 'Administrador']);
    Rol::forceCreate(['clave' => 'coordinador', 'nombre' => 'Coordinador']);
    $permiso = Permiso::forceCreate(['clave' => AdministracionUsuariosService::PERMISO, 'descripcion' => 'Gestionar usuarios']);
    DB::table('rol_permiso')->insert(['rol_id' => $rol->id, 'permiso_id' => $permiso->id]);
    $admin->asignacionesInstitucionales()->forceCreate(['institucion_id' => $institucion->id, 'rol_id' => $rol->id]);
    $super = app(SuperadministradoresService::class)->inicializar('Superadministrador de ensayo', 'super@example.test', CLAVE_PRUEBA, CLAVE_PRUEBA);
    $usuarios = app(AdministracionUsuariosService::class);

    foreach (['aceptar', 'reenviar', 'correo', 'suspension', 'revocar'] as $accion) {
        $usuario = $usuarios->crearPersonal($admin, $institucion->id, 'Personal de ensayo', "$accion@example.test", 'coordinador');
        $codigo = codigo($usuario);
        $datos = $codigo + ['actor' => in_array($accion, ['correo', 'suspension'], true) ? $super->id : $admin->id, 'institucion' => $institucion->id];
        probarCarrera(['accion' => $accion] + $datos, ['accion' => 'aceptar'] + $codigo);
        $actual = $usuario->fresh();
        comprobar($actual->estado_cuenta === match ($accion) {
            'aceptar' => 'activa', 'suspension' => 'inactiva', default => 'pendiente',
        }, 'Estado final inesperado.');
        $invitacion = $usuario->invitaciones()->findOrFail($codigo['invitacion']);
        comprobar($accion === 'aceptar' ? $invitacion->aceptada_at !== null : $invitacion->revocada_at !== null, 'La invitación inicial siguió disponible.');
        echo 'Carrera '.$accion." / aceptar OK\n";
    }

    $usuario = $usuarios->crearPersonal($admin, $institucion->id, 'Personal de ensayo', 'aceptar-primero@example.test', 'coordinador');
    $codigo = codigo($usuario);
    probarCarrera(['accion' => 'aceptar'] + $codigo, ['accion' => 'reenviar', 'actor' => $admin->id, 'institucion' => $institucion->id] + $codigo);
    comprobar($usuario->invitaciones()->count() === 1, 'El reenvío tardío creó otra invitación.');
    echo "Carrera aceptar / reenviar OK\n";

    $usuario = $usuarios->crearPersonal($admin, $institucion->id, 'Personal de ensayo', 'worker@example.test', 'coordinador');
    $codigo = codigo($usuario);
    probarCarrera(['accion' => 'suspension', 'actor' => $super->id] + $codigo, ['accion' => 'entregar'] + $codigo, true);
    comprobar($usuario->invitaciones()->sole()->enviada_at === null, 'El worker envió una invitación suspendida.');
    echo "Carrera suspension / worker OK\n";

    $global = $usuarios->crearCuentaDesdeGlobal($super, 'Cuenta global de ensayo', 'aceptar-global@example.test');
    $codigoGlobal = codigo($global);
    $personal = $usuarios->crearPersonal($admin, $institucion->id, 'Personal de ensayo', 'aceptar-institucional@example.test', 'coordinador');
    $codigoPersonal = codigo($personal);
    probarCuentasIndependientes(['accion' => 'aceptar'] + $codigoGlobal, ['accion' => 'aceptar'] + $codigoPersonal);
    comprobar($global->fresh()->estado_cuenta === 'activa' && $personal->fresh()->estado_cuenta === 'activa'
        && $global->invitaciones()->sole()->aceptada_at !== null && $personal->invitaciones()->sole()->aceptada_at !== null,
        'Las aceptaciones independientes no conservaron su resultado.');
    echo "Aceptacion simultanea de cuentas distintas OK\n";

    $suspendida = $usuarios->crearPersonal($admin, $institucion->id, 'Personal de ensayo', 'suspender-distinta@example.test', 'coordinador');
    $codigoSuspendida = codigo($suspendida);
    $enviada = $usuarios->crearCuentaDesdeGlobal($super, 'Cuenta global de ensayo', 'enviar-distinta@example.test');
    $codigoEnviada = codigo($enviada);
    probarCuentasIndependientes(['accion' => 'suspension', 'actor' => $super->id] + $codigoSuspendida,
        ['accion' => 'entregar'] + $codigoEnviada);
    $invitacionEnviada = $enviada->invitaciones()->sole();
    comprobar($suspendida->fresh()->estado_cuenta === 'inactiva' && $suspendida->invitaciones()->sole()->revocada_at !== null
        && $enviada->fresh()->estado_cuenta === 'pendiente' && $invitacionEnviada->enviada_at !== null
        && $invitacionEnviada->revocada_at === null, 'La suspensión o el envío afectó a la otra cuenta.');
    echo "Suspension y envio entre cuentas distintas OK\n";

    // El ensayo de presupuesto comienza sin las reservas generadas por los envíos anteriores.
    DB::table('cuotas_recuperacion')->delete();
    $procesos = [];
    DB::beginTransaction();
    try {
        comprobar(ejecutar(['accion' => 'cuota', 'flujo' => 'recuperacion']), 'Falló la primera reserva.');
        for ($i = 0; $i < 7; $i++) {
            [$proceso, $conexion] = iniciar(['accion' => 'cuota', 'flujo' => $i % 2 === 0 ? 'invitaciones' : 'recuperacion']);
            $procesos[] = $proceso;
            afirmarBloqueo($conexion);
        }
        DB::commit();
        comprobar(count(array_filter($procesos, 'resultado')) === 2, 'Los flujos superaron o infrautilizaron el presupuesto de tres envíos.');
    } finally {
        if (DB::transactionLevel() > 0) {
            DB::rollBack();
        }
        foreach ($procesos as $proceso) {
            $proceso->stop();
        }
    }
    echo "Presupuesto compartido: 3 de 8 reservas OK\n";

    $proteccion = false;
    try {
        (require database_path('migrations/'.MIGRACION))->down();
    } catch (RuntimeException $error) {
        $proteccion = str_contains($error->getMessage(), 'Su reversión requiere');
    }
    comprobar($proteccion && Schema::hasTable('invitaciones_cuenta'), 'La reversión permitiría perder historial de activación.');
    echo "Reversion con historial detenida OK\n";
}

try {
    $version = validarServidor();
    if (($argv[1] ?? null) === 'operacion') {
        $datos = json_decode(stream_get_contents(STDIN), true, flags: JSON_THROW_ON_ERROR);
        comprobar(preg_match('/\Aconexion-[a-f0-9]{24}\z/', $datos['marca']) === 1, 'Marcador de ensayo inválido.');
        file_put_contents(rutaMarca($datos['marca']), (string) DB::selectOne('SELECT CONNECTION_ID() AS id')->id);
        echo 'resultado='.(int) ejecutar($datos)."\n";
    } else {
        echo "MariaDB aislada $version\n";
        ensayar();
    }
} catch (Throwable $error) {
    fwrite(STDERR, 'Fallo de ensayo en '.basename($error->getFile()).':'.$error->getLine().' ('.$error::class.")\n");
    if ($error::class === RuntimeException::class) {
        fwrite(STDERR, $error->getMessage()."\n");
    }
    exit(1);
}
