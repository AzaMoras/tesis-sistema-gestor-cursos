<?php

declare(strict_types=1);

use App\Models\User;
use App\Services\AsignacionInstructorService;
use App\Services\AsistenciaVirtualService;
use App\Services\SesionVirtualService;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Database\Connection;
use Illuminate\Database\QueryException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

require __DIR__.'/check-mariadb.php';

function issue24Fixture(Connection $db): array
{
    $insert = fn (string $tabla, array $datos): int => (int) $db->table($tabla)->insertGetId($datos);
    $usuario = fn (string $nombre): int => $insert('users', [
        'name' => $nombre, 'email' => $nombre.'@example.test',
        'password' => Hash::make(Str::random(40)), 'estado_cuenta' => 'activa',
    ]);
    $institucion = $insert('instituciones', ['nombre' => 'Pruebas Issue 24', 'slug' => 'pruebas-issue24']);
    $admin = $usuario('admin');
    $rol = $insert('roles', ['clave' => 'administrador', 'nombre' => 'Administrador']);
    $db->table('usuario_rol')->insert(['user_id' => $admin, 'rol_id' => $rol, 'institucion_id' => $institucion]);
    $permiso = $insert('permisos', ['clave' => 'cursos.gestionar']);
    $db->table('rol_permiso')->insert(['rol_id' => $rol, 'permiso_id' => $permiso]);
    $rolInstructor = $insert('roles', ['clave' => 'instructor', 'nombre' => 'Instructor']);
    $instructores = [];
    foreach (['mentor-a', 'mentor-b', 'mentor-c'] as $nombre) {
        $cuenta = $usuario($nombre);
        $db->table('usuario_rol')->insert(['user_id' => $cuenta, 'rol_id' => $rolInstructor, 'institucion_id' => $institucion]);
        $instructores[] = $insert('instructores', ['user_id' => $cuenta, 'especialidad' => 'Mentoría', 'estado_validacion' => 'validado']);
    }
    $categoria = $insert('categorias_curso', ['institucion_id' => $institucion, 'nombre' => 'Pruebas', 'slug' => 'pruebas']);
    $curso = $insert('cursos', [
        'institucion_id' => $institucion, 'categoria_id' => $categoria, 'titulo' => 'Curso',
        'descripcion' => 'Prueba de concurrencia', 'estado' => 'publicado',
    ]);
    $grupos = [];
    foreach (range(1, 9) as $numero) {
        $edicion = $insert('ediciones', [
            'curso_id' => $curso, 'clave' => 'ED-'.$numero, 'estado' => 'abierta', 'modalidad' => 'acompanada',
            'fecha_inicio' => today()->subDays(3)->toDateString(), 'fecha_fin' => today()->addDays(30)->toDateString(), 'tipo_vigencia' => 'sin_vencimiento',
        ]);
        $grupos[] = $insert('grupos', ['edicion_id' => $edicion, 'codigo' => 'GR-'.$numero, 'estado' => 'abierta']);
    }
    $participante = $insert('participantes', ['user_id' => $usuario('participante'), 'fecha_alta' => today()->toDateString()]);
    $inscripcion = $insert('inscripciones', [
        'grupo_id' => $grupos[0], 'participante_id' => $participante, 'estado' => 'confirmada',
        'fecha_inscripcion' => now()->subDays(2), 'acceso_inicia_at' => now()->subDay(),
        'acceso_vence_at' => now()->addDay(),
    ]);
    $periodo = [
        'grupo_id' => $grupos[0], 'instructor_id' => $instructores[0],
        'funcion' => 'apoyo', 'fecha_asignacion' => now()->subDay()->toDateTimeString(),
    ];
    $db->table('grupo_instructor')->insert($periodo);
    $sesion = $insert('sesiones', [
        'grupo_id' => $grupos[0], 'titulo' => 'Sesión anterior al cambio', 'estado' => 'realizada',
        'inicio_at' => now()->subHours(3), 'fin_at' => now()->subHours(2),
    ]);
    $asistencia = $insert('asistencias', ['sesion_id' => $sesion, 'inscripcion_id' => $inscripcion, 'estado' => 'presente']);

    return compact('institucion', 'admin', 'rol', 'grupos', 'instructores', 'periodo', 'sesion', 'asistencia', 'inscripcion');
}

function issue24Operation(array $op): void
{
    [$tipo, $usuario, $institucion, $grupo, $id, $extra] = $op;
    $actor = User::query()->findOrFail($usuario);
    match ($tipo) {
        'asignar' => app(AsignacionInstructorService::class)->asignar($actor, $institucion, $grupo, $id),
        'sustituir' => app(AsignacionInstructorService::class)->finalizar($actor, $institucion, $grupo, $id, 'Sustitución de prueba', $extra),
        'transferir' => app(SesionVirtualService::class)->cambiar($actor, $institucion, $grupo, $id, 'transferir', ['instructor_id' => $extra, 'motivo' => 'Transferencia de prueba']),
        'asistencia' => app(AsistenciaVirtualService::class)->guardar($actor, $institucion, $grupo, $id, $extra, 'presente', null, false),
        'programar' => app(SesionVirtualService::class)->cambiar($actor, $institucion, $grupo, null, 'programar', [
            'instructor_id' => $id, 'titulo' => 'Prueba simultánea',
            'inicio_at' => \Carbon\CarbonImmutable::parse($extra, 'UTC'),
            'fin_at' => \Carbon\CarbonImmutable::parse($extra, 'UTC')->addHour(),
        ]),
    };
}

function issue24Worker(string $argument): void
{
    $app = require dirname(__DIR__).'/bootstrap/app.php';
    if ($app->configurationIsCached()) {
        throw new MariaDbCheckFailed('El proceso concurrente no admite caché de configuración.');
    }
    $app->make(Kernel::class)->bootstrap();
    $db = DB::connection();
    if (! $app->environment('testing') || $db->getDriverName() !== 'mariadb'
        || $db->getConfig('host') !== 'db' || $db->getDatabaseName() !== 'aula_test_compatibilidad'
        || $db->getConfig('username') !== 'aula_app' || $db->getConfig('unix_socket') || $db->getConfig('url')) {
        throw new MariaDbCheckFailed('Proceso concurrente fuera del entorno aislado.');
    }
    $servidor = $db->selectOne('SELECT DATABASE() AS nombre, CURRENT_USER() AS cuenta, VERSION() AS version');
    if ($servidor->nombre !== 'aula_test_compatibilidad' || $servidor->cuenta !== 'aula_app@%'
        || ! str_contains($servidor->version, 'MariaDB')) {
        throw new MariaDbCheckFailed('Servidor concurrente inesperado.');
    }
    assertDatabaseGrants($db, 'aula_test_compatibilidad');
    $db->statement('SET SESSION innodb_lock_wait_timeout = 10');
    echo json_encode(['conexion' => (int) $db->scalar('SELECT CONNECTION_ID()')], JSON_THROW_ON_ERROR)."\n";
    if (trim((string) fgets(STDIN)) !== 'ejecutar') {
        throw new MariaDbCheckFailed('Falta la señal del escenario concurrente.');
    }
    try {
        issue24Operation(json_decode($argument, true, flags: JSON_THROW_ON_ERROR));
        $resultado = ['resultado' => 'aceptada'];
    } catch (ValidationException $error) {
        $resultado = ['resultado' => 'rechazada', 'errores' => $error->errors()];
    }
    echo json_encode($resultado, JSON_THROW_ON_ERROR)."\n";
}

function issue24Race(Connection $db, string $etiqueta, array $a, array $b, array $bloqueo, array $rechazo, int $aceptadas = 1): void
{
    $procesos = [];
    try {
        $conexiones = [];
        foreach ([$a, $b] as $op) {
            $pipes = [];
            $proc = proc_open([PHP_BINARY, __FILE__, '--worker', json_encode($op, JSON_THROW_ON_ERROR)],
                [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['file', '/dev/null', 'a']], $pipes);
            if (! is_resource($proc)) {
                throw new MariaDbCheckFailed('No se pudo iniciar el proceso concurrente.');
            }
            stream_set_timeout($pipes[1], 30);
            $procesos[] = ['proc' => $proc, 'pipes' => $pipes, 'salida' => '', 'codigo' => null];
            $listo = json_decode(trim((string) fgets($pipes[1])), true);
            issue24Assert(is_int($listo['conexion'] ?? null) && $listo['conexion'] > 0, "$etiqueta: barrera de inicio");
            $conexiones[] = $listo['conexion'];
            stream_set_blocking($pipes[1], false);
        }
        issue24Assert(count(array_unique([...$conexiones, (int) $db->scalar('SELECT CONNECTION_ID()')])) === 3,
            "$etiqueta: conexiones independientes");
        $db->beginTransaction();
        try {
            [$tabla, $id] = $bloqueo;
            issue24Assert($db->table($tabla)->where('id', $id)->lockForUpdate()->first() !== null, "$etiqueta: fila de barrera");
            foreach ($procesos as ['pipes' => $pipes]) {
                issue24Assert(fwrite($pipes[0], "ejecutar\n") === 9 && fflush($pipes[0]), "$etiqueta: señal de inicio");
            }
            issue24EsperarContencion($db, $etiqueta, $tabla, $conexiones);
        } finally {
            $db->rollBack();
        }

        $resultados = [];
        $limite = hrtime(true) + 30_000_000_000;
        do {
            foreach ($procesos as &$proceso) {
                if ($proceso['codigo'] !== null) {
                    continue;
                }
                $proceso['salida'] .= stream_get_contents($proceso['pipes'][1]);
                $estado = proc_get_status($proceso['proc']);
                if (! $estado['running']) {
                    $proceso['codigo'] = $estado['exitcode'];
                    $proceso['salida'] .= stream_get_contents($proceso['pipes'][1]);
                }
            }
            unset($proceso);
            $pendientes = array_column($procesos, 'codigo');
            if (! in_array(null, $pendientes, true)) {
                break;
            }
            usleep(20_000);
        } while (hrtime(true) < $limite);

        foreach ($procesos as $indice => $proceso) {
            $codigo = $proceso['codigo'];
            issue24Assert($codigo === 0, "$etiqueta: proceso ".($indice + 1).' terminó con '.($codigo ?? 'plazo agotado'));
            $mensaje = json_decode(trim($proceso['salida']), true);
            if ($mensaje === ['resultado' => 'aceptada']) {
                $resultados[] = 'aceptada';
            } else {
                issue24Assert($mensaje === ['resultado' => 'rechazada', 'errores' => $rechazo],
                    "$etiqueta: causa de rechazo inesperada en proceso ".($indice + 1));
                $resultados[] = 'rechazada';
            }
        }
        sort($resultados);
        issue24Assert($resultados === [...array_fill(0, $aceptadas, 'aceptada'), ...array_fill(0, 2 - $aceptadas, 'rechazada')], $etiqueta);
        echo "{$etiqueta}: ".implode(', ', $resultados)." (salidas 0, 0; contención observada)\n";
    } finally {
        foreach ($procesos as ['proc' => $proc, 'pipes' => $pipes, 'codigo' => $codigo]) {
            foreach ($pipes as $pipe) {
                fclose($pipe);
            }
            if ($codigo === null && proc_get_status($proc)['running']) {
                proc_terminate($proc, 9);
            }
            proc_close($proc);
        }
    }
}

function issue24EsperarContencion(Connection $db, string $etiqueta, string $tabla, array $conexiones): void
{
    // La cuenta de pruebas puede ver sus propias conexiones sin el privilegio global PROCESS.
    $limite = hrtime(true) + 5_000_000_000;
    do {
        $observadas = [];
        foreach ($db->select('SHOW FULL PROCESSLIST', [], false) as $fila) {
            $consulta = strtolower((string) $fila->Info);
            if (in_array((int) $fila->Id, $conexiones, true)
                && str_contains($consulta, 'from `'.$tabla.'`') && str_contains($consulta, 'for update')) {
                $observadas[] = (int) $fila->Id;
            }
        }
        if (count($observadas) === count($conexiones)) {
            return;
        }
        usleep(20_000);
    } while (hrtime(true) < $limite);

    throw new MariaDbCheckFailed("$etiqueta: ambas conexiones deben alcanzar la lectura de bloqueo antes de liberar la fila.");
}

function issue24Assert(bool $condicion, string $mensaje): void
{
    if (! $condicion) {
        throw new MariaDbCheckFailed('Falló Issue 24: '.$mensaje);
    }
}

function issue24Verify(Connection $db, array $fixture): void
{
    ['institucion' => $institucion, 'admin' => $admin, 'rol' => $rol, 'grupos' => $grupos, 'instructores' => [$a, $b, $c]] = $fixture;
    $legado = $db->table('grupo_instructor')->sole();
    foreach ($fixture['periodo'] as $campo => $valor) {
        issue24Assert((string) $legado->$campo === (string) $valor, 'se conserva '.$campo.' del período anterior');
    }
    issue24Assert($legado->id > 0 && $legado->finalizada_at === null
        && $db->table('sesiones')->find($fixture['sesion'])->instructor_id === null
        && (int) $db->table('asistencias')->find($fixture['asistencia'])->sesion_id === $fixture['sesion'],
        'se conservan sesión, período y asistencia anteriores');
    $db->table('rol_permiso')->insert(['rol_id' => $rol, 'permiso_id' => $db->table('permisos')->where('clave', 'asistencias.registrar')->value('id')]);
    $op = fn (string $tipo, int $grupo, int $id, mixed $extra = null): array => [$tipo, $admin, $institucion, $grupo, $id, $extra];
    $bloqueoGrupo = fn (int $grupo): array => ['ediciones', $db->table('grupos')->find($grupo)->edicion_id];
    $eventos = fn (string $accion) => $db->table('bitacora')->where('institucion_id', $institucion)
        ->where('usuario_id', $admin)->where('accion', $accion);
    $mismo = $op('asignar', $grupos[1], $a);
    issue24Race($db, 'Asignación duplicada', $mismo, $mismo, $bloqueoGrupo($grupos[1]),
        ['instructor_id' => ['El instructor ya está asignado a este grupo.']]);
    $periodoActivo = $db->table('grupo_instructor')->where('grupo_id', $grupos[1])->sole();
    issue24Assert((int) $periodoActivo->instructor_id === $a && $periodoActivo->finalizada_at === null
        && $eventos('instructores.asignar')->where('registro_id', $periodoActivo->id)->count() === 1, 'una única asignación auditada');
    try {
        $db->table('grupo_instructor')->insert(['grupo_id' => $grupos[1], 'instructor_id' => $a]);
        issue24Assert(false, 'índice único de período abierto');
    } catch (UniqueConstraintViolationException) {
        echo "Índice único de período vigente: verificado\n";
    }
    $db->table('grupo_instructor')->insert(['grupo_id' => $grupos[2], 'instructor_id' => $a, 'fecha_asignacion' => now()->subDay(), 'finalizada_at' => now()->addDay()]);
    $mismo = $op('asignar', $grupos[2], $a);
    issue24Race($db, 'Período superpuesto', $mismo, $mismo, $bloqueoGrupo($grupos[2]),
        ['instructor_id' => ['La nueva asignación se superpone con un período anterior.']], 0);
    issue24Assert($db->table('grupo_instructor')->where('grupo_id', $grupos[2])->count() === 1
        && $eventos('instructores.asignar')->count() === 1, 'los rechazos de períodos no escriben datos ni bitácora');

    foreach ([$grupos[3], $grupos[4], $grupos[5]] as $grupo) {
        issue24Operation($op('asignar', $grupo, $a));
    }
    $inicio = now()->addDays(2)->startOfHour()->toDateTimeString();
    $mismo = $op('programar', $grupos[3], $a, $inicio);
    $cruce = ['inicio_at' => ['El horario se superpone con otra sesión del grupo o del instructor.']];
    issue24Race($db, 'Cruce del mismo grupo', $mismo, $mismo, $bloqueoGrupo($grupos[3]), $cruce);
    $inicioDistinto = now()->addDays(3)->startOfHour()->toDateTimeString();
    issue24Race($db, 'Cruce del mismo instructor entre ediciones', $op('programar', $grupos[4], $a, $inicioDistinto),
        $op('programar', $grupos[5], $a, $inicioDistinto), ['instructores', $a], $cruce);
    $programadas = $db->table('sesiones')->where('instructor_id', $a)->where('estado', 'programada')->get();
    issue24Assert($programadas->where('grupo_id', $grupos[3])->count() === 1
        && $programadas->whereIn('grupo_id', [$grupos[4], $grupos[5]])->count() === 1
        && $eventos('sesiones.programar')->pluck('registro_id')->sort()->values()->all() === $programadas->pluck('id')->sort()->values()->all(),
        'se guardó y auditó una sesión por carrera de programación');

    issue24Operation($op('asignar', $grupos[3], $b));
    $sesion = (int) $db->table('sesiones')->where('grupo_id', $grupos[3])->value('id');
    $mismo = $op('transferir', $grupos[3], $sesion, $b);
    issue24Race($db, 'Transferencia concurrente', $mismo, $mismo, $bloqueoGrupo($grupos[3]),
        ['instructor_id' => ['Selecciona un instructor diferente.']]);
    issue24Assert((int) $db->table('sesiones')->find($sesion)->instructor_id === $b
        && $eventos('sesiones.transferir')->where('registro_id', $sesion)->count() === 1, 'una única transferencia auditada');
    issue24Race($db, 'Sustitución concurrente', $op('sustituir', $grupos[1], $periodoActivo->id, $b),
        $op('sustituir', $grupos[1], $periodoActivo->id, $c), $bloqueoGrupo($grupos[1]),
        ['motivo_finalizacion' => ['Solo se puede finalizar un período vigente.']]);
    $periodos = $db->table('grupo_instructor')->where('grupo_id', $grupos[1])->get();
    $reemplazo = $periodos->whereNull('finalizada_at')->sole();
    $sustitucion = $eventos('instructores.sustituir')->where('registro_id', $periodoActivo->id)->sole();
    issue24Assert($periodos->count() === 2 && $periodos->firstWhere('id', $periodoActivo->id)->finalizada_at !== null
        && in_array((int) $reemplazo->instructor_id, [$b, $c], true)
        && (int) json_decode($sustitucion->detalles_json, true)['periodo_sustituto_id'] === (int) $reemplazo->id
        && $eventos('instructores.asignar')->where('registro_id', $reemplazo->id)->count() === 1, 'una única sustitución auditada');

    $otraSesion = (int) $db->table('sesiones')->insertGetId([
        'grupo_id' => $grupos[0], 'instructor_id' => $a, 'titulo' => 'Asistencia simultánea',
        'estado' => 'realizada', 'inicio_at' => now()->subHour(), 'fin_at' => now()->subMinutes(15),
    ]);
    $mismo = $op('asistencia', $grupos[0], $otraSesion, $fixture['inscripcion']);
    issue24Race($db, 'Asistencia duplicada', $mismo, $mismo, $bloqueoGrupo($grupos[0]),
        ['inscripcion_id' => ['Esta inscripción ya tiene asistencia registrada.']]);
    $asistencia = $db->table('asistencias')->where('sesion_id', $otraSesion)->sole();
    issue24Assert((int) $asistencia->inscripcion_id === $fixture['inscripcion'] && $asistencia->estado === 'presente'
        && (int) $asistencia->registrado_por === $admin
        && $eventos('asistencias.registrar')->where('registro_id', $asistencia->id)->count() === 1, 'una única asistencia auditada');

    try {
        $db->table('sesiones')->where('id', $fixture['sesion'])->update(['instructor_id' => max($fixture['instructores']) + 100]);
        issue24Assert(false, 'FK de sesiones a instructores');
    } catch (QueryException $error) {
        issue24Assert((int) ($error->errorInfo[1] ?? 0) === 1452, 'MariaDB rechazó un responsable inexistente');
    }
    $indices = $db->table('information_schema.STATISTICS')->whereRaw('TABLE_SCHEMA = DATABASE()')
        ->whereIn('INDEX_NAME', ['gi_periodo_vigente_uq', 'sesiones_instructor_inicio_idx'])->distinct()->pluck('INDEX_NAME');
    issue24Assert($indices->count() === 2, 'índices académicos presentes');
    $foraneas = $db->table('information_schema.KEY_COLUMN_USAGE')->whereRaw('TABLE_SCHEMA = DATABASE()')
        ->where('TABLE_NAME', 'grupo_instructor')->whereNotNull('REFERENCED_TABLE_NAME')
        ->pluck('REFERENCED_TABLE_NAME', 'COLUMN_NAME')->all();
    issue24Assert(($foraneas['grupo_id'] ?? null) === 'grupos'
        && ($foraneas['instructor_id'] ?? null) === 'instructores'
        && ($foraneas['finalizada_por'] ?? null) === 'users', 'claves foráneas del pivote conservadas');
    echo "Migración con datos, claves e índices Issue 24: verificados\n";
}

try {
    if (($argv[1] ?? null) === '--worker' && count($argv) === 3) {
        issue24Worker($argv[2]);
        exit(0);
    }
    if (array_slice($argv, 1) !== ['--migrate-isolated', 'aula_test_compatibilidad']) {
        throw new MariaDbCheckFailed('Usa scripts/mariadb-migration-test.ps1 -Issue24.');
    }
    exit(checkMariaDb(array_slice($argv, 1), static function (Connection $db, ?array $fixture = null): array {
        if ($fixture === null) {
            return issue24Fixture($db);
        }
        issue24Verify($db, $fixture);

        return [];
    }));
} catch (MariaDbCheckFailed $error) {
    fwrite(STDERR, $error->getMessage()."\n");
    exit(1);
} catch (Throwable $error) {
    fwrite(STDERR, 'Falló la comprobación Issue 24 ('.$error::class.").\n");
    exit(1);
}
