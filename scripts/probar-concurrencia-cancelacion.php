<?php

declare(strict_types=1);

use App\Models\Actividad;
use App\Models\Bitacora;
use App\Models\CategoriaCurso;
use App\Models\Curso;
use App\Models\Edicion;
use App\Models\Entrega;
use App\Models\Grupo;
use App\Models\Inscripcion;
use App\Models\Institucion;
use App\Models\ListaEspera;
use App\Models\Participante;
use App\Models\Rol;
use App\Models\User;
use App\Services\InscripcionService;
use App\Services\ListaEsperaService;
use App\Services\Soporte\AutorizacionInstitucional;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\Process\Process;

require dirname(__DIR__).'/vendor/autoload.php';

const IMAGEN_CANCELACION = 'mariadb:11.8.9-noble';
const BASE_CANCELACION = 'aula_test_cancelacion';
const USUARIO_CANCELACION = 'aula_test';

function comprobar(bool $condicion, string $mensaje): void
{
    if (! $condicion) {
        throw new RuntimeException($mensaje);
    }
}

function docker(array $argumentos, array $entorno = []): string
{
    return trim((new Process(['docker', ...$argumentos], dirname(__DIR__), $entorno))->mustRun()->getOutput());
}

function conectar(string $servidor, string $puerto, string $clave): void
{
    comprobar((bool) preg_match('/^aula-cancelacion-[a-f0-9]{16}$/D', $servidor), 'Identificador de pruebas inválido.');
    $puerto = filter_var($puerto, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1024, 'max_range' => 65535]]);
    comprobar($puerto !== false, 'Puerto de pruebas inválido.');
    $fin = microtime(true) + 40;
    do {
        try {
            $pdo = new PDO('mysql:host=127.0.0.1;port='.$puerto.';dbname='.BASE_CANCELACION, USUARIO_CANCELACION, $clave);
            break;
        } catch (PDOException) {
            usleep(250_000);
        }
    } while (microtime(true) < $fin);
    comprobar(isset($pdo), 'MariaDB de pruebas no aceptó conexiones a tiempo.');
    $identidad = $pdo->query('SELECT @@hostname AS nombre, VERSION() AS version, DATABASE() AS bd')->fetch(PDO::FETCH_ASSOC);
    comprobar($identidad['nombre'] === $servidor && $identidad['bd'] === BASE_CANCELACION
        && str_starts_with($identidad['version'], '11.8.9-MariaDB'), 'La conexión no corresponde al contenedor aislado MariaDB 11.8.9.');

    $_SERVER['APP_ENV'] = $_ENV['APP_ENV'] = 'testing';
    $_SERVER['APP_CONFIG_CACHE'] = $_ENV['APP_CONFIG_CACHE'] = sys_get_temp_dir().'/'.$servidor.'-config.php';
    $app = require dirname(__DIR__).'/bootstrap/app.php';
    $app->useEnvironmentPath(sys_get_temp_dir())->loadEnvironmentFrom('.env.'.$servidor);
    comprobar(! $app->configurationIsCached(), 'La prueba requiere configuración sin caché.');
    $app->make(Kernel::class)->bootstrap();
    config([
        'database.default' => 'mariadb',
        'database.connections' => ['mariadb' => [
            'driver' => 'mariadb', 'host' => '127.0.0.1', 'port' => $puerto, 'database' => BASE_CANCELACION,
            'username' => USUARIO_CANCELACION, 'password' => $clave, 'prefix' => '', 'charset' => 'utf8mb4',
            'collation' => 'utf8mb4_nopad_bin', 'timezone' => '+00:00', 'strict' => true, 'engine' => 'InnoDB',
            'isolation_level' => config('database.connections.mariadb.isolation_level'),
        ]],
        'cache.default' => 'array',
        'mail.default' => 'array',
        'queue.default' => 'sync',
        'operacion.lista_espera' => getenv('AULA_CANCELACION_ESPERA') === '1',
    ]);
    comprobar($app->environment('testing') && DB::scalar('SELECT @@hostname') === $servidor
        && DB::scalar('SELECT DATABASE()') === BASE_CANCELACION
        && DB::scalar('SELECT @@tx_isolation') === 'READ-COMMITTED', 'Configuración efectiva de pruebas inválida.');
    DB::statement('SET SESSION innodb_lock_wait_timeout = 25');
}

function iniciarTrabajador(array $entorno, string $operacion, User $usuario, int $institucionId, int $registroId, int $grupoId): Process
{
    $proceso = new Process([
        PHP_BINARY, __FILE__, $operacion, (string) $usuario->id, (string) $institucionId, (string) $registroId, (string) $grupoId,
    ], dirname(__DIR__), $entorno, timeout: 50);
    $proceso->start();

    return $proceso;
}

function esperarBloqueos(array $trabajadores, string $tabla = 'ediciones'): void
{
    $fin = microtime(true) + 20;
    do {
        foreach ($trabajadores as $proceso) {
            comprobar($proceso->isRunning(), 'Un trabajador terminó antes de alcanzar el bloqueo.');
        }
        $esperando = array_filter(DB::select('SHOW FULL PROCESSLIST'), static function (object $proceso) use ($tabla): bool {
            $sql = strtolower($proceso->Info ?? '');

            return str_contains($sql, 'from `'.$tabla.'`') && str_contains($sql, 'for update');
        });
        if (count($esperando) === count($trabajadores)) {
            return;
        }
        usleep(50_000);
    } while (microtime(true) < $fin);

    throw new RuntimeException('Los trabajadores no alcanzaron simultáneamente el bloqueo de '.$tabla.'.');
}

function resultado(Process $proceso): string
{
    comprobar($proceso->wait() === 0, 'Falló un trabajador de concurrencia: '.$proceso->getErrorOutput());

    return trim($proceso->getOutput());
}

function probar(array $entorno): void
{
    comprobar(DB::select('SHOW TABLES') === [], 'Se esperaba una base de pruebas nueva y vacía.');
    comprobar(Artisan::call('migrate', ['--force' => true]) === 0, 'Fallaron las migraciones en la base desechable.');
    $institucion = Institucion::forceCreate(['nombre' => 'Prueba aislada', 'slug' => 'prueba-issue-39', 'estado' => 'activa']);
    $categoria = CategoriaCurso::forceCreate(['institucion_id' => $institucion->id, 'nombre' => 'Prueba', 'slug' => 'prueba']);
    $curso = Curso::forceCreate(['categoria_id' => $categoria->id,
        'titulo' => 'Prueba', 'descripcion' => 'Prueba', 'estado' => 'publicado']);
    $edicion = Edicion::forceCreate(['curso_id' => $curso->id, 'clave' => 'E-39', 'fecha_inicio' => today(),
        'fecha_fin' => today()->addMonth(), 'estado' => 'abierta', 'precio' => '0.00', 'moneda' => 'MXN', 'modalidad' => 'autogestionado']);
    $grupo = Grupo::forceCreate(['edicion_id' => $edicion->id, 'codigo' => 'G-39', 'cupo_maximo' => 1, 'estado' => 'abierta']);
    Rol::forceCreate(['clave' => 'participante', 'nombre' => 'Participante']);
    $usuarios = User::factory()->count(3)->create(['estado_cuenta' => 'activa']);
    foreach ($usuarios as $usuario) {
        Participante::forceCreate(['user_id' => $usuario->id, 'fecha_alta' => today()]);
    }
    [$propietario, $primero, $segundo] = $usuarios->all();
    $servicio = app(InscripcionService::class);
    $inscripcion = $servicio->inscribirGratuita($propietario, $curso->id, $grupo->id);

    $trabajadores = DB::transaction(function () use ($entorno, $servicio, $propietario, $primero, $segundo, $institucion, $inscripcion, $grupo, $curso): array {
        $servicio->cancelar($propietario, $institucion->id, $inscripcion->id, 'Motivo original.');
        $trabajadores = [
            iniciarTrabajador($entorno, 'cancelar', $propietario, $institucion->id, $inscripcion->id, $grupo->id),
            iniciarTrabajador($entorno, 'inscribir', $primero, $institucion->id, $curso->id, $grupo->id),
            iniciarTrabajador($entorno, 'inscribir', $segundo, $institucion->id, $curso->id, $grupo->id),
        ];
        esperarBloqueos($trabajadores);

        return $trabajadores;
    });
    [$duplicado, $primerIntento, $segundoIntento] = array_map(resultado(...), $trabajadores);
    $altas = [$primerIntento, $segundoIntento];
    sort($altas);
    comprobar(str_contains($duplicado, 'ya tiene una cancelación'), 'La cancelación concurrente duplicada no fue rechazada.');
    comprobar($altas[0] === 'confirmada' && str_starts_with($altas[1], 'cupo:'), 'El último cupo no se asignó exactamente una vez.');
    $auditoria = Bitacora::where('accion', 'inscripciones.cancelar')->sole();
    comprobar($auditoria->detalles_json['motivo'] === 'Motivo original.' && Inscripcion::count() === 2, 'Se repitieron efectos de la cancelación.');
    echo "OK MariaDB 11.8.9: una cancelación auditada y una de dos altas concurrentes ocupó el cupo.\n";

    $ocupada = Inscripcion::where('estado', 'confirmada')->sole();
    $actividad = Actividad::forceCreate(['grupo_id' => $grupo->id,
        'titulo' => 'Prueba', 'tipo' => 'tarea', 'estado' => 'publicada']);
    $trabajador = DB::transaction(function () use ($entorno, $institucion, $ocupada, $grupo, $actividad): Process {
        app(AutorizacionInstitucional::class)->inscripcion($institucion->id, $ocupada->id, true);
        Entrega::forceCreate(['inscripcion_id' => $ocupada->id, 'actividad_id' => $actividad->id,
            'numero_intento' => 1, 'fecha_entrega' => now(), 'estado' => 'enviada']);
        $trabajador = iniciarTrabajador($entorno, 'cancelar', $ocupada->participante->usuario, $institucion->id, $ocupada->id, $grupo->id);
        esperarBloqueos([$trabajador]);

        return $trabajador;
    });
    comprobar(str_contains(resultado($trabajador), 'historial académico'), 'La cancelación no leyó la entrega confirmada mientras esperaba.');
    comprobar($ocupada->fresh()->estado === 'confirmada' && Entrega::count() === 1
        && Bitacora::where('accion', 'inscripciones.cancelar')->count() === 1, 'La cancelación alteró el historial o el cupo.');
    echo "OK MariaDB 11.8.9: la entrega concurrente impidió cancelar y conservó la ocupación.\n";
}

/** Una solicitud válida no debe fallar porque otras personas se inscriban al mismo tiempo. */
function probarSolicitudesSimultaneas(array $entorno): void
{
    $entorno['AULA_CANCELACION_ESPERA'] = '1';
    $curso = Curso::sole();
    $institucion = Institucion::sole();
    $crearGrupo = static function (string $clave, int $cupo) use ($curso): Grupo {
        $edicion = Edicion::forceCreate(['curso_id' => $curso->id, 'clave' => $clave, 'fecha_inicio' => today(),
            'fecha_fin' => today()->addMonth(), 'estado' => 'abierta', 'precio' => '0.00', 'moneda' => 'MXN', 'modalidad' => 'autogestionado']);

        return Grupo::forceCreate(['edicion_id' => $edicion->id, 'codigo' => $clave, 'cupo_maximo' => $cupo, 'estado' => 'abierta']);
    };
    $crearUsuarios = static function (int $cantidad): array {
        $usuarios = User::factory()->count($cantidad)->create(['estado_cuenta' => 'activa']);
        $usuarios->each(fn (User $usuario) => Participante::forceCreate(['user_id' => $usuario->id, 'fecha_alta' => today()]));

        return $usuarios->all();
    };
    // Todas las solicitudes esperan el mismo bloqueo antes de que se libere.
    $enviar = static function (array $solicitudes, string $operacion, Closure $bloquear, string $tabla = 'ediciones') use ($entorno, $curso, $institucion): array {
        $trabajadores = DB::transaction(function () use ($solicitudes, $operacion, $bloquear, $tabla, $entorno, $curso, $institucion): array {
            $bloquear();
            $trabajadores = array_map(static fn (array $solicitud): Process => iniciarTrabajador(
                $entorno, $operacion, $solicitud[0], $institucion->id, $curso->id, $solicitud[1]->id), $solicitudes);
            esperarBloqueos($trabajadores, $tabla);

            return $trabajadores;
        });

        return array_count_values(array_map(resultado(...), $trabajadores));
    };
    $bloquearEdiciones = static fn (Grupo ...$grupos): Closure => static fn () => Edicion::query()
        ->whereKey(array_map(static fn (Grupo $grupo): int => $grupo->edicion_id, $grupos))->lockForUpdate()->get();
    $comprobarAltas = static function (array $respuestas, int $esperadas, array $rechazos, Grupo ...$grupos): void {
        $ids = Inscripcion::whereIn('grupo_id', array_column($grupos, 'id'))->where('estado', 'confirmada')->pluck('id');
        ksort($respuestas);
        $previstas = ['confirmada' => $esperadas] + $rechazos;
        ksort($previstas);
        comprobar($respuestas === $previstas, 'Respuestas inesperadas: '.json_encode($respuestas, JSON_UNESCAPED_UNICODE));
        comprobar($ids->count() === $esperadas, 'Las inscripciones guardadas no coinciden con las respuestas.');
        comprobar(Bitacora::where('accion', 'inscripciones.crear')->whereIn('registro_id', $ids)->count() === $esperadas,
            'Las inscripciones y la bitácora no coinciden.');
    };
    $sinCupo = 'cupo: El grupo ya no tiene lugares disponibles.';

    foreach ([['SUFICIENTE', 20, 8], ['INSUFICIENTE', 5, 5]] as [$clave, $cupo, $esperadas]) {
        $grupo = $crearGrupo($clave, $cupo);
        $solicitudes = array_map(static fn (User $usuario): array => [$usuario, $grupo], $crearUsuarios(8));
        $respuestas = $enviar($solicitudes, 'inscribir', $bloquearEdiciones($grupo));
        $comprobarAltas($respuestas, $esperadas, $esperadas === 8 ? [] : [$sinCupo => 8 - $esperadas], $grupo);
        echo "OK MariaDB 11.8.9: 8 solicitudes simultáneas para {$cupo} lugares, {$esperadas} inscritas y ningún error.\n";
    }

    $grupos = [$crearGrupo('CURSO-A', 20), $crearGrupo('CURSO-B', 20)];
    $solicitudes = array_map(static fn (User $usuario, int $indice): array => [$usuario, $grupos[$indice % 2]], $crearUsuarios(8), range(0, 7));
    $comprobarAltas($enviar($solicitudes, 'inscribir', $bloquearEdiciones(...$grupos)), 8, [], ...$grupos);
    echo "OK MariaDB 11.8.9: 8 solicitudes simultáneas en dos ediciones, 8 inscritas y ningún error.\n";

    $grupo = $crearGrupo('REPETIDA', 20);
    [$usuario] = $crearUsuarios(1);
    $respuestas = $enviar(array_fill(0, 4, [$usuario, $grupo]), 'inscribir',
        static fn () => User::query()->whereKey($usuario->id)->lockForUpdate()->firstOrFail(), 'users');
    $comprobarAltas($respuestas, 1, ['inscripcion: Ya existe una inscripción de este participante al grupo, incluso si fue cancelada.' => 3], $grupo);
    echo "OK MariaDB 11.8.9: 4 solicitudes simultáneas de la misma persona, una sola inscripción.\n";

    $grupo = $crearGrupo('ESPERA', 1);
    $usuarios = $crearUsuarios(9);
    app(InscripcionService::class)->inscribirGratuita(array_pop($usuarios), $curso->id, $grupo->id);
    $solicitudes = array_map(static fn (User $usuario): array => [$usuario, $grupo], $usuarios);
    $respuestas = $enviar($solicitudes, 'esperar', $bloquearEdiciones($grupo));
    $posiciones = ListaEspera::where('grupo_id', $grupo->id)->orderBy('posicion')->pluck('posicion')->map(fn ($posicion) => (int) $posicion)->all();
    comprobar($respuestas === [ListaEspera::ESPERANDO => 8] && $posiciones === range(1, 8), 'La lista de espera perdió solicitudes o repitió lugares.');
    echo "OK MariaDB 11.8.9: 8 solicitudes simultáneas a la lista de espera, 8 lugares consecutivos.\n";
}

$contenedor = null;
$salida = 0;
try {
    if ($argc > 1) {
        comprobar($argc === 6 && in_array($argv[1], ['cancelar', 'inscribir', 'esperar'], true), 'Operación de prueba inválida.');
        conectar((string) getenv('AULA_CANCELACION_SERVIDOR'), (string) getenv('AULA_CANCELACION_PUERTO'), (string) getenv('AULA_CANCELACION_CLAVE'));
        $actor = User::findOrFail((int) $argv[2]);
        $servicio = app(InscripcionService::class);
        try {
            $resultado = match ($argv[1]) {
                'cancelar' => $servicio->cancelar($actor, (int) $argv[3], (int) $argv[4], 'Motivo del trabajador.'),
                'inscribir' => $servicio->inscribirGratuita($actor, (int) $argv[4], (int) $argv[5]),
                'esperar' => app(ListaEsperaService::class)->solicitar($actor, (int) $argv[4], (int) $argv[5]),
            };
            echo $resultado->estado;
        } catch (ValidationException $error) {
            $errores = $error->errors();
            echo array_key_first($errores).': '.reset($errores)[0];
        }
    } else {
        $servidor = 'aula-cancelacion-'.bin2hex(random_bytes(8));
        $clave = bin2hex(random_bytes(24));
        $contenedor = docker([
            'run', '--detach', '--rm', '--name', $servidor, '--hostname', $servidor,
            '--tmpfs', '/var/lib/mysql', '--publish', '127.0.0.1::3306',
            '--env', 'MARIADB_DATABASE='.BASE_CANCELACION, '--env', 'MARIADB_USER='.USUARIO_CANCELACION,
            '--env', 'MARIADB_PASSWORD', '--env', 'MARIADB_RANDOM_ROOT_PASSWORD=1', '--env', 'MARIADB_ROOT_HOST=localhost',
            IMAGEN_CANCELACION, '--character-set-server=utf8mb4', '--collation-server=utf8mb4_nopad_bin',
        ], ['MARIADB_PASSWORD' => $clave]);
        $publicacion = docker(['port', $contenedor, '3306/tcp']);
        comprobar((bool) preg_match('/^127\.0\.0\.1:(\d+)$/D', $publicacion, $direccion), 'Docker no publicó el puerto exclusivamente en loopback.');
        $puerto = $direccion[1];
        conectar($servidor, $puerto, $clave);
        $entorno = [
            'AULA_CANCELACION_SERVIDOR' => $servidor, 'AULA_CANCELACION_PUERTO' => $puerto, 'AULA_CANCELACION_CLAVE' => $clave,
        ];
        probar($entorno);
        probarSolicitudesSimultaneas($entorno);
    }
} catch (Throwable $error) {
    fwrite(STDERR, $error->getMessage().PHP_EOL);
    $salida = 1;
} finally {
    if ($contenedor !== null) {
        try {
            docker(['stop', $contenedor]);
        } catch (Throwable) {
            fwrite(STDERR, 'No se pudo detener el contenedor de pruebas '.$contenedor.'.'.PHP_EOL);
            $salida = 1;
        }
    }
}
exit($salida);
