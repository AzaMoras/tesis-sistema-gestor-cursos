<?php

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Foundation\Bootstrap\LoadConfiguration;
use Illuminate\Foundation\Vite;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Symfony\Component\Console\Output\ConsoleOutput;

$raiz = dirname(__DIR__);
$directorio = getenv('ISSUE24_VISUAL_DIR');
$temporal = realpath(sys_get_temp_dir());
$base = $directorio.'/visual.sqlite';
$servidor = PHP_SAPI === 'cli-server';

if (! $directorio || realpath($directorio) !== $directorio || dirname($directorio) !== $temporal
    || ! preg_match('/^aula-issue24-[a-f0-9]{32}$/D', basename($directorio))
    || realpath($base) !== $directorio.DIRECTORY_SEPARATOR.'visual.sqlite'
    || ! is_file($base) || stat($base)['nlink'] !== 1
    || getenv('APP_CONFIG_CACHE') !== $directorio.DIRECTORY_SEPARATOR.'config.php'
    || file_exists($directorio.'/config.php') || file_exists($directorio.'/.env')
    || file_exists($directorio.'/.env.testing') || getenv('APP_ENV') !== 'testing'
    || strlen(base64_decode(getenv('ISSUE24_VISUAL_KEY') ?: '', true) ?: '') !== 32
    || ($servidor && ($_SERVER['SERVER_NAME'] !== '127.0.0.1' || ! is_file($directorio.'/listo')))) {
    if ($servidor) {
        http_response_code(503);
    }
    echo "Entorno visual aislado inválido.\n";
    exit(1);
}

if ($servidor) {
    $ruta = rawurldecode(parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH) ?? '');
    $publico = realpath($raiz.'/public');
    $recurso = realpath($publico.$ruta);
    if ($recurso && str_starts_with($recurso, $publico.DIRECTORY_SEPARATOR)
        && is_file($recurso) && preg_match('/\.(css|js|png|jpe?g|webp|svg|ico|woff2?)$/iD', $recurso)) {
        return false;
    }
}

require $raiz.'/vendor/autoload.php';
$app = require $raiz.'/bootstrap/app.php';
$app->addAbsoluteCachePathPrefix($directorio.DIRECTORY_SEPARATOR);
$app->useEnvironmentPath($directorio);
$app->useStoragePath($directorio.'/storage');
$compiladas = $directorio.'/storage/framework/views';
if (! is_dir($compiladas)) {
    mkdir($compiladas, 0700, true);
}

$app->afterBootstrapping(LoadConfiguration::class, function ($app) use ($base, $compiladas): void {
    $sqlite = [
        'driver' => 'sqlite', 'database' => $base, 'url' => null,
        'prefix' => '', 'foreign_key_constraints' => true,
    ];
    $app['config']->set([
        'app.env' => 'testing', 'app.debug' => false, 'app.url' => 'http://127.0.0.1:8024',
        'app.key' => 'base64:'.getenv('ISSUE24_VISUAL_KEY'), 'app.previous_keys' => [],
        'app.maintenance.driver' => 'file',
        'database.default' => 'sqlite', 'database.connections' => ['sqlite' => $sqlite],
        'database.redis' => [],
        'session.driver' => 'database', 'session.connection' => 'sqlite',
        'session.table' => 'sessions', 'session.domain' => null, 'session.secure' => false,
        'session.path' => '/', 'session.cookie' => basename(dirname($base)),
        'cache.default' => 'array', 'queue.default' => 'sync', 'mail.default' => 'array',
        'logging.default' => 'single', 'logging.deprecations.channel' => 'null',
        'view.compiled' => $compiladas, 'auth.verification.enabled' => false,
    ]);
});

$kernel = $app->make(Kernel::class);
$kernel->bootstrap();
$app->make(Vite::class)->useHotFile($directorio.'/vite-hot-inactivo');
$pdo = DB::connection()->getPdo();
$bases = $pdo->query('PRAGMA database_list')->fetchAll(PDO::FETCH_ASSOC);
if (! $app->environment('testing') || array_keys(config('database.connections')) !== ['sqlite']
    || config('database.redis') !== [] || config('database.default') !== 'sqlite'
    || config('database.connections.sqlite.url') !== null || config('session.connection') !== 'sqlite'
    || $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) !== 'sqlite'
    || count($bases) !== 1 || $bases[0]['name'] !== 'main'
    || realpath($bases[0]['file']) !== realpath($base)
    || (int) $pdo->query('PRAGMA foreign_keys')->fetchColumn() !== 1) {
    throw new RuntimeException('La conexión efectiva no está aislada.');
}

if ($servidor) {
    define('LARAVEL_START', microtime(true));
    $app->handleRequest(Request::capture());

    return;
}

if ((int) $pdo->query('SELECT count(*) FROM sqlite_schema')->fetchColumn() !== 0) {
    throw new RuntimeException('La base visual debe estar vacía antes de migrar.');
}
echo "Aislamiento verificado: testing, PDO sqlite, solo main, FK activas, esquema vacío.\n";
echo realpath($base).PHP_EOL;

if ($kernel->call('migrate', ['--no-interaction' => true], new ConsoleOutput) !== 0) {
    throw new RuntimeException('Falló la migración de la base visual.');
}

DB::transaction(function (): void {
    $ahora = now()->utc()->startOfMinute();
    $hoy = $ahora->copy()->setTimezone('America/Mexico_City')->startOfDay();
    $institucion = DB::table('instituciones')->insertGetId([
        'nombre' => 'Institución ficticia Issue 24', 'slug' => 'visual-issue24', 'estado' => 'activa',
    ]);
    $categoria = DB::table('categorias_curso')->insertGetId([
        'institucion_id' => $institucion, 'nombre' => 'Revisión visual', 'slug' => 'revision-visual',
    ]);
    $curso = DB::table('cursos')->insertGetId([
        'institucion_id' => $institucion, 'categoria_id' => $categoria, 'titulo' => 'Curso virtual de prueba',
        'descripcion' => 'Datos ficticios para la revisión visual.', 'estado' => 'publicado',
    ]);

    $grupos = [];
    foreach (['A', 'B', 'AUTO'] as $codigo) {
        $edicion = DB::table('ediciones')->insertGetId([
            'curso_id' => $curso, 'clave' => 'VISUAL-'.$codigo, 'fecha_inicio' => $hoy->copy()->subDays(7)->toDateString(),
            'fecha_fin' => $hoy->copy()->addDays(30)->toDateString(), 'cierre_inscripciones_at' => $ahora->copy()->addDays(7),
            'estado' => 'abierta', 'precio' => 0, 'moneda' => 'MXN',
            'modalidad' => $codigo === 'AUTO' ? 'autogestionado' : 'acompanada',
            'tipo_vigencia' => 'con_vencimiento', 'duracion_acceso_dias' => 30,
        ]);
        $grupos[$codigo] = DB::table('grupos')->insertGetId([
            'edicion_id' => $edicion, 'codigo' => 'VISUAL-'.$codigo, 'cupo_maximo' => 20, 'estado' => 'abierta',
        ]);
    }

    $roles = [];
    foreach ([
        'coordinador' => ['cursos.gestionar', 'asistencias.registrar'],
        'instructor' => ['sesiones.gestionar', 'asistencias.registrar'],
        'participante' => [],
    ] as $clave => $permisos) {
        $rol = DB::table('roles')->insertGetId(['clave' => $clave, 'nombre' => ucfirst($clave)]);
        $roles[$clave] = $rol;
        foreach ($permisos as $permiso) {
            $id = DB::table('permisos')->where('clave', $permiso)->value('id')
                ?? DB::table('permisos')->insertGetId(['clave' => $permiso]);
            DB::table('rol_permiso')->insert(['rol_id' => $rol, 'permiso_id' => $id]);
        }
    }

    $hash = Hash::make('Visual24!SoloLocal');
    $crearUsuario = function (string $cuenta, string $nombre, string $rol) use ($hash, $roles, $institucion): int {
        $usuario = DB::table('users')->insertGetId([
            'name' => $nombre, 'email' => $cuenta.'@example.test', 'password' => $hash, 'estado_cuenta' => 'activa',
        ]);
        DB::table('usuario_rol')->insert([
            'user_id' => $usuario, 'rol_id' => $roles[$rol], 'institucion_id' => $institucion,
        ]);

        return $usuario;
    };
    $coordinador = $crearUsuario('coordinador', 'Coordinación Visual', 'coordinador');
    $instructores = [];
    foreach (['titular' => 'Instructora Titular', 'relevo' => 'Instructor Relevo', 'sustituto' => 'Instructora Sustituta'] as $cuenta => $nombre) {
        $instructores[$cuenta] = DB::table('instructores')->insertGetId([
            'user_id' => $crearUsuario($cuenta, $nombre, 'instructor'),
            'estado_validacion' => 'validado', 'especialidad' => 'Capacitación virtual',
        ]);
    }
    foreach (['A' => ['titular', 'relevo'], 'B' => ['relevo']] as $grupo => $cuentas) {
        foreach ($cuentas as $cuenta) {
            DB::table('grupo_instructor')->insert([
                'grupo_id' => $grupos[$grupo], 'instructor_id' => $instructores[$cuenta],
                'fecha_asignacion' => $ahora->copy()->subDays(2),
            ]);
        }
    }
    DB::table('grupo_instructor')->insert([
        'grupo_id' => $grupos['A'], 'instructor_id' => $instructores['titular'],
        'fecha_asignacion' => $ahora->copy()->subDays(6), 'finalizada_at' => $ahora->copy()->subDays(3),
        'finalizada_por' => $coordinador, 'motivo_finalizacion' => 'Cierre del período ficticio anterior.',
    ]);

    $inscripciones = [];
    foreach ([
        'vigente' => ['Participante Vigente', 'A', $ahora->copy()->addDays(20)],
        'vencida' => ['Participante Vencida', 'A', $ahora->copy()->subHour()],
        'otro-grupo' => ['Participante Otro Grupo', 'B', $ahora->copy()->addDays(20)],
        'legada' => ['Participante Legada', 'A', null],
    ] as $cuenta => [$nombre, $grupo, $vence]) {
        $perfil = DB::table('participantes')->insertGetId([
            'user_id' => $crearUsuario($cuenta, $nombre, 'participante'), 'fecha_alta' => $hoy->copy()->subDays(5)->toDateString(),
        ]);
        $inscripciones[$cuenta] = DB::table('inscripciones')->insertGetId([
            'grupo_id' => $grupos[$grupo], 'participante_id' => $perfil, 'estado' => 'confirmada',
            'precio_acordado' => 0, 'fecha_inscripcion' => $ahora->copy()->subDays(5),
            'acceso_inicia_at' => $ahora->copy()->subDays(4), 'acceso_vence_at' => $vence,
        ]);
    }

    $futura = $hoy->copy()->addDays(2)->setTime(10, 0)->utc();
    $sesiones = [];
    foreach ([
        ['A', 'titular', 'Sesión para asistencia', $ahora->copy()->subHours(3), $ahora->copy()->subHours(2)],
        ['A', 'titular', 'Sesión para transferir', $futura, $futura->copy()->addHour()],
        ['B', 'relevo', 'Cruce de transferencia', $futura, $futura->copy()->addHour()],
    ] as [$grupo, $cuenta, $titulo, $inicio, $fin]) {
        $sesiones[] = DB::table('sesiones')->insertGetId([
            'grupo_id' => $grupos[$grupo], 'instructor_id' => $instructores[$cuenta], 'titulo' => $titulo,
            'inicio_at' => $inicio, 'fin_at' => $fin, 'estado' => 'programada',
            'enlace_virtual' => 'https://example.com/issue24-'.strtolower($grupo),
        ]);
    }

    echo "Institución: $institucion. Grupos A/B/AUTO: ".implode('/', $grupos).PHP_EOL;
    echo 'Sesiones asistencia/transferencia/cruce: '.implode('/', $sesiones).PHP_EOL;
    echo 'Inscripciones vigente/vencida/otro-grupo/legada: '.implode('/', $inscripciones).PHP_EOL;
    echo 'Horario del cruce (Ciudad de México): '.$futura->copy()->setTimezone('America/Mexico_City')->format('Y-m-d H:i').PHP_EOL;
});

echo 'Migraciones registradas: '.DB::table('migrations')->count().PHP_EOL;
file_put_contents($directorio.'/listo', "Issue 24\n");
