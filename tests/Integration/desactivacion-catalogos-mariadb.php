<?php

declare(strict_types=1);

use App\Models\Bitacora;
use App\Models\CategoriaCurso;
use App\Models\Curso;
use App\Models\Edicion;
use App\Models\Institucion;
use App\Models\Participante;
use App\Models\Permiso;
use App\Models\Rol;
use App\Models\RolPermiso;
use App\Models\User;
use App\Models\UsuarioRol;
use App\Services\GestionOfertaService;
use App\Services\InscripcionService;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\Process\Process;

require dirname(__DIR__, 2).'/vendor/autoload.php';

const BASE_ENSAYO = 'aula_test_issue66';

function comprobar(bool $condicion, string $mensaje): void
{
    if (! $condicion) {
        throw new RuntimeException($mensaje);
    }
}

function conectar(): void
{
    $directorio = realpath((string) getenv('AULA66_DATADIR'));
    $puerto = filter_var(getenv('AULA66_PUERTO'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1024, 'max_range' => 65535]]);
    $clave = getenv('AULA66_CLAVE');
    comprobar($directorio !== false && basename($directorio) === 'data'
        && preg_match('/^aula66-[a-f0-9]{32}$/D', basename(dirname($directorio))) === 1
        && $puerto !== false && $puerto !== 3306 && is_string($clave) && $clave !== '', 'Configura una instancia desechable de la Issue #66.');
    $aislado = dirname($directorio);
    $_SERVER['APP_ENV'] = $_ENV['APP_ENV'] = 'testing';
    $_SERVER['APP_CONFIG_CACHE'] = $_ENV['APP_CONFIG_CACHE'] = $aislado.'/config.php';
    $app = require dirname(__DIR__, 2).'/bootstrap/app.php';
    $app->useEnvironmentPath($aislado)->loadEnvironmentFrom('.env.testing');
    comprobar(! $app->configurationIsCached(), 'El ensayo requiere configuración sin caché.');
    $app->make(Kernel::class)->bootstrap();
    set_exception_handler(static function (Throwable $error): never {
        fwrite(STDERR, $error->getMessage().PHP_EOL);
        exit(1);
    });
    config([
        'database.default' => 'mariadb',
        'database.connections' => ['mariadb' => [
            'driver' => 'mariadb', 'host' => '127.0.0.1', 'port' => $puerto, 'database' => BASE_ENSAYO,
            'username' => 'aula66', 'password' => $clave, 'prefix' => '', 'charset' => 'utf8mb4',
            'collation' => 'utf8mb4_nopad_bin', 'timezone' => '+00:00', 'strict' => true,
            'engine' => 'InnoDB', 'isolation_level' => config('database.connections.mariadb.isolation_level'),
        ]],
        'cache.default' => 'array',
        'mail.default' => 'array',
        'queue.default' => 'sync',
        'session.driver' => 'array',
    ]);
    $instancia = DB::selectOne('SELECT @@datadir AS ruta, @@port AS puerto, @@tx_isolation AS aislamiento, DATABASE() AS esquema, VERSION() AS version');
    comprobar($app->environment('testing') && realpath($instancia->ruta) === $directorio
        && (int) $instancia->puerto === $puerto && $instancia->esquema === BASE_ENSAYO
        && $instancia->aislamiento === 'READ-COMMITTED' && str_contains($instancia->version, 'MariaDB'), 'La conexión no corresponde a la instancia aislada.');
    DB::statement('SET SESSION innodb_lock_wait_timeout = 20');
}

function desactivar(User $actor, int $institucion, int $grupo): void
{
    app(GestionOfertaService::class)->desactivar($actor, $institucion, 'grupos', $grupo, 'Ensayo de concurrencia.');
}

function trabajador(string $operacion, int $usuario, int $referencia, int $grupo): void
{
    $actor = User::findOrFail($usuario);
    fwrite(STDOUT, DB::scalar('SELECT CONNECTION_ID()')."\n");
    fflush(STDOUT);
    try {
        if ($operacion === 'inscribir') {
            app(InscripcionService::class)->inscribirGratuita($actor, $referencia, $grupo);
        } else {
            comprobar($operacion === 'desactivar', 'Operación de ensayo desconocida.');
            desactivar($actor, $referencia, $grupo);
        }
    } catch (ValidationException $error) {
        fwrite(STDOUT, collect($error->errors())->flatten()->first()."\n");

        return;
    }
    throw new RuntimeException('La segunda operación modificó el grupo cuando debía ser rechazada.');
}

function verificarConcurrencia(callable $primera, array $segunda, string $rechazo): void
{
    $proceso = new Process([PHP_BINARY, __FILE__, ...$segunda], dirname((string) getenv('AULA66_DATADIR')), timeout: 35);
    try {
        DB::transaction(function () use ($primera, $proceso): void {
            $primera();
            $proceso->start();
            $limite = microtime(true) + 12;
            do {
                comprobar($proceso->isRunning(), 'El trabajador terminó antes de alcanzar el bloqueo.');
                $id = (int) strtok($proceso->getOutput(), "\r\n");
                // MariaDB cachea la vista de transacciones por intervalos cortos.
                if ($id > 0 && DB::scalar('SELECT COUNT(*) FROM information_schema.INNODB_TRX WHERE trx_mysql_thread_id = ? AND trx_state = ?', [$id, 'LOCK WAIT'])) {
                    return;
                }
                usleep(100_000);
            } while (microtime(true) < $limite);

            throw new RuntimeException('No se observó al trabajador esperando un bloqueo InnoDB.');
        });
        comprobar($proceso->wait() === 0, 'Falló el trabajador: '.$proceso->getErrorOutput());
        $salida = preg_split('/\R/', trim($proceso->getOutput()), 2);
        comprobar(($salida[1] ?? null) === $rechazo, 'La segunda operación fue rechazada por un motivo inesperado.');
    } finally {
        $proceso->stop();
    }
}

conectar();
if ($argc > 1) {
    trabajador($argv[1], (int) $argv[2], (int) $argv[3], (int) $argv[4]);
    exit;
}

comprobar(DB::select('SHOW TABLES') === [], 'La base del ensayo debe estar vacía.');
comprobar(Artisan::call('migrate', ['--force' => true]) === 0, 'Fallaron las migraciones del esquema desechable.');
$institucion = Institucion::forceCreate(['nombre' => 'Ensayo 66', 'slug' => 'ensayo-66', 'estado' => 'activa']);
$categoria = CategoriaCurso::forceCreate(['institucion_id' => $institucion->id, 'nombre' => 'Ensayo', 'slug' => 'ensayo']);
$curso = Curso::forceCreate(['categoria_id' => $categoria->id, 'titulo' => 'Curso de ensayo', 'descripcion' => 'Curso virtual.', 'estado' => 'publicado']);
$edicion = Edicion::forceCreate([
    'curso_id' => $curso->id, 'clave' => 'ED-66', 'fecha_inicio' => today(), 'fecha_fin' => today()->addMonth(),
    'estado' => 'abierta', 'precio' => '0.00', 'moneda' => 'MXN', 'modalidad' => 'acompanada',
]);
$primero = $edicion->grupos()->forceCreate(['codigo' => 'PRIMERO', 'cupo_maximo' => 1, 'estado' => 'abierta']);
$segundo = $edicion->grupos()->forceCreate(['codigo' => 'SEGUNDO', 'cupo_maximo' => 1, 'estado' => 'abierta']);
[$admin, $usuario] = User::factory()->count(2)->create(['estado_cuenta' => 'activa'])->all();
$rol = Rol::forceCreate(['clave' => 'administrador', 'nombre' => 'Administrador']);
Rol::forceCreate(['clave' => 'participante', 'nombre' => 'Participante']);
$permiso = Permiso::forceCreate(['clave' => 'cursos.gestionar']);
RolPermiso::forceCreate(['rol_id' => $rol->id, 'permiso_id' => $permiso->id]);
UsuarioRol::forceCreate(['user_id' => $admin->id, 'rol_id' => $rol->id, 'institucion_id' => $institucion->id]);
Participante::forceCreate(['user_id' => $usuario->id, 'fecha_alta' => today()]);

verificarConcurrencia(
    fn () => app(InscripcionService::class)->inscribirGratuita($usuario, $curso->id, $primero->id),
    ['desactivar', (string) $admin->id, (string) $institucion->id, (string) $primero->id],
    'El grupo tiene inscripciones confirmadas y su edición acompañada aún no termina.',
);
comprobar($primero->fresh()->estado === 'abierta' && $primero->inscripciones()->sole()->estado === 'confirmada',
    'La inscripción confirmada y el grupo abierto deben conservarse.');
echo "OK: inscripción confirmada primero, desactivación rechazada.\n";

verificarConcurrencia(
    fn () => desactivar($admin, $institucion->id, $segundo->id),
    ['inscribir', (string) $usuario->id, (string) $curso->id, (string) $segundo->id],
    'El estado de grupo no permite esta inscripción.',
);
comprobar($segundo->fresh()->estado === 'inactiva' && $segundo->inscripciones()->doesntExist(),
    'El grupo inactivo no debe admitir la inscripción simultánea.');
comprobar(Bitacora::where('accion', 'grupos.desactivar')->sole()->registro_id === $segundo->id
    && Bitacora::where('accion', 'inscripciones.crear')->count() === 1, 'La bitácora debe reflejar solo las operaciones confirmadas.');
echo "OK: desactivación primero, inscripción rechazada, bitácora consistente.\n";
