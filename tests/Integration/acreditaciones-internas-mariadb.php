<?php

declare(strict_types=1);

use App\Models\Actividad;
use App\Models\ActividadVersion;
use App\Models\Bitacora;
use App\Models\CategoriaCurso;
use App\Models\Curso;
use App\Models\Edicion;
use App\Models\Entrega;
use App\Models\Evaluacion;
use App\Models\EvidenciaRequisito;
use App\Models\Grupo;
use App\Models\Inscripcion;
use App\Models\Institucion;
use App\Models\ModuloCurso;
use App\Models\Permiso;
use App\Models\Requisito;
use App\Models\Rol;
use App\Models\User;
use App\Models\UsuarioRol;
use App\Services\EvaluacionService;
use App\Services\InscripcionService;
use App\Services\RegistroParticipanteService;
use App\Services\RequisitosInscripcionService;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\Console\Output\BufferedOutput;
use Symfony\Component\Process\Process;

require dirname(__DIR__, 2).'/scripts/check-mariadb.php';

const BASE_TA06 = 'aula_test_ta06';
const MIGRACION_TA06 = '2026_12_27_000001_create_requisitos_internos.php';

function verificar(bool $condicion, string $mensaje): void
{
    if (! $condicion) {
        throw new RuntimeException($mensaje);
    }
}

function inventarioPrevio(): array
{
    $nuevas = ['migrations', 'requisitos_internos', 'requisito_interno_versiones'];
    $tablas = DB::table('information_schema.TABLES')->whereRaw('TABLE_SCHEMA = DATABASE()')
        ->whereNotIn('TABLE_NAME', $nuevas)->orderBy('TABLE_NAME')->pluck('TABLE_NAME');
    $inventario = [];
    foreach ($tablas as $tabla) {
        $filas = DB::table($tabla)->get()->map(fn ($fila) => json_encode($fila, JSON_THROW_ON_ERROR))->sort()->values()->all();
        $inventario[$tabla] = [array_values((array) DB::selectOne("SHOW CREATE TABLE `{$tabla}`"))[1], hash('sha256', implode("\n", $filas))];
    }

    return $inventario;
}

function grupoPrueba(Institucion $institucion, string $clave): Grupo
{
    $categoria = CategoriaCurso::forceCreate(['institucion_id' => $institucion->id, 'nombre' => $clave, 'slug' => $clave]);
    $curso = Curso::forceCreate(['categoria_id' => $categoria->id, 'titulo' => $clave, 'descripcion' => 'Curso ficticio', 'estado' => 'publicado']);
    $edicion = Edicion::forceCreate(['curso_id' => $curso->id, 'clave' => $clave, 'modalidad' => 'autogestionado',
        'fecha_inicio' => now()->addDays(2)->toDateString(), 'fecha_fin' => now()->addDays(30)->toDateString(),
        'cierre_inscripciones_at' => now()->addDay(), 'calificacion_minima' => 70, 'precio' => '0.00', 'moneda' => 'MXN', 'estado' => 'abierta']);

    return Grupo::forceCreate(['edicion_id' => $edicion->id, 'codigo' => $clave, 'cupo_maximo' => 3, 'estado' => 'abierta']);
}

try {
    $app = require dirname(__DIR__, 2).'/bootstrap/app.php';
    verificar(! $app->configurationIsCached(), 'La configuración no debe estar cacheada.');
    $kernel = $app->make(Kernel::class);
    $kernel->bootstrap();
    $db = DB::connection();
    verificar($app->environment('testing') && $db->getDriverName() === 'mariadb' && $db->getConfig('host') === 'db'
        && $db->getDatabaseName() === BASE_TA06 && empty($db->getConfig('url')), 'Destino de prueba inválido.');
    $servidor = DB::selectOne('SELECT DATABASE() AS nombre, VERSION() AS version, @@foreign_key_checks AS fks');
    verificar($servidor->nombre === BASE_TA06 && str_starts_with($servidor->version, '11.8.9-MariaDB') && (int) $servidor->fks === 1,
        'Identidad de servidor o restricciones inválidas.');
    assertDatabaseGrants($db, BASE_TA06);

    if (count($argv) === 4 && $argv[1] === '--confirmar') {
        $actor = User::findOrFail((int) $argv[2]);
        $grupo = Grupo::findOrFail((int) $argv[3]);
        echo "Confirmación iniciada.\n";
        $inscripcion = app(InscripcionService::class)->inscribirGratuita($actor, $grupo->edicion->curso_id, $grupo->id);
        verificar($inscripcion->estado === 'confirmada', 'Resultado inesperado de la confirmación concurrente.');
        echo "Inscripción confirmada.\n";
        exit(0);
    }
    verificar(array_slice($argv, 1) === ['--migrate-isolated', BASE_TA06]
        && (int) DB::scalar('SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE()') === 0,
        'Se exige autorización explícita y un esquema nuevo y vacío.');

    $carpeta = database_path('migrations');
    $archivo = $carpeta.'/'.MIGRACION_TA06;
    $previas = array_values(array_filter(glob($carpeta.'/*.php'), fn ($ruta) => basename($ruta) < MIGRACION_TA06));
    $ejecutar = function (string $comando, array $opciones = []) use ($kernel): void {
        $salida = new BufferedOutput;
        verificar($kernel->call($comando, $opciones + ['--no-interaction' => true], $salida) === 0, $salida->fetch());
    };
    $ejecutar('migrate', ['--path' => $previas, '--realpath' => true]);
    verificar(DB::table('migrations')->count() === count($previas), 'Registro de migraciones de la base previa incompleto.');
    echo 'Migraciones anteriores: '.count($previas).".\n";

    $sede = Institucion::forceCreate(['nombre' => 'Institución de ensayo', 'slug' => 'ensayo-ta06', 'estado' => 'activa']);
    $origen = grupoPrueba($sede, 'origen');
    $destino = grupoPrueba($sede, 'destino');
    $gestor = User::factory()->create(['estado_cuenta' => 'activa']);
    Rol::forceCreate(['clave' => 'participante', 'nombre' => 'Participante']);
    $rol = Rol::forceCreate(['clave' => 'coordinador', 'nombre' => 'Coordinador']);
    UsuarioRol::forceCreate(['user_id' => $gestor->id, 'rol_id' => $rol->id, 'institucion_id' => $sede->id]);
    foreach (['cursos.gestionar', 'evaluaciones.calificar'] as $clave) {
        $permiso = Permiso::where('clave', $clave)->first() ?? Permiso::forceCreate(['clave' => $clave, 'descripcion' => 'Ensayo']);
        DB::table('rol_permiso')->insert(['rol_id' => $rol->id, 'permiso_id' => $permiso->id]);
    }
    $usuario = app(RegistroParticipanteService::class)->registrar('Participante de ensayo', 'ta06@example.test', bin2hex(random_bytes(16)));
    $inscripcion = Inscripcion::forceCreate(['participante_id' => $usuario->participante->id, 'grupo_id' => $origen->id,
        'estado' => 'confirmada', 'fecha_inscripcion' => now()->subDays(7), 'precio_acordado' => '0.00']);
    $rolParticipante = Rol::where('clave', 'participante')->sole();
    UsuarioRol::forceCreate(['user_id' => $usuario->id, 'rol_id' => $rolParticipante->id, 'institucion_id' => $sede->id]);
    $modulo = ModuloCurso::forceCreate(['curso_id' => $origen->edicion->curso_id, 'titulo' => 'Módulo de origen', 'orden' => 1, 'obligatorio' => true]);
    $actividad = Actividad::forceCreate(['grupo_id' => $origen->id, 'modulo_id' => $modulo->id, 'tipo' => 'final', 'titulo' => 'Final', 'estado' => 'publicada']);
    $version = ActividadVersion::forceCreate(['actividad_id' => $actividad->id, 'titulo' => 'Final', 'instrucciones' => 'Resuelve',
        'formato' => 'texto', 'obligatoria' => true, 'puntaje_maximo' => 100, 'ponderacion' => 0, 'intentos_maximos' => 3, 'minutos' => 10, 'publicada_at' => now()->subDays(5)]);
    $entregas = ['inscripcion_id' => $inscripcion->id, 'actividad_id' => $actividad->id, 'estado' => 'enviada', 'fecha_entrega' => now()->subDays(2)];
    $legada = Entrega::forceCreate($entregas + ['numero_intento' => 1, 'respuestas_json' => ['ficticia' => true]]);
    Evaluacion::forceCreate(['entrega_id' => $legada->id, 'calificado_por' => $gestor->id, 'calificacion' => 100,
        'tipo_calificacion' => 'manual', 'fecha_evaluacion' => now()->subDay()]);
    $entrega = Entrega::forceCreate($entregas + ['numero_intento' => 2, 'actividad_version_id' => $version->id]);
    $documental = Requisito::forceCreate(['institucion_id' => $sede->id, 'nombre' => 'Documento histórico', 'requiere_documento' => true]);
    DB::table('curso_requisito')->insert(['requisito_id' => $documental->id, 'curso_id' => $origen->edicion->curso_id, 'obligatorio' => true]);
    $evidencia = EvidenciaRequisito::forceCreate(['participante_id' => $usuario->participante->id, 'curso_id' => $origen->edicion->curso_id,
        'requisito_id' => $documental->id, 'ruta' => 'ensayo/historica.pdf', 'formato' => 'pdf', 'bytes' => 10, 'estado' => 'rechazado']);
    DB::table('participante_requisito')->insert(['requisito_id' => $documental->id, 'participante_id' => $usuario->participante->id,
        'estado' => 'rechazado', 'ruta_evidencia' => $evidencia->ruta, 'revisado_por' => $gestor->id]);

    $inv = inventarioPrevio();
    $migrar = ['--path' => [$archivo], '--realpath' => true];
    $ejecutar('migrate', $migrar);
    verificar(inventarioPrevio() === $inv, 'La actualización modificó el esquema o filas previas.');
    $fks = DB::table('information_schema.REFERENTIAL_CONSTRAINTS')->whereRaw('CONSTRAINT_SCHEMA = DATABASE()')
        ->whereIn('TABLE_NAME', ['requisitos_internos', 'requisito_interno_versiones'])->orderBy('CONSTRAINT_NAME')
        ->pluck('DELETE_RULE', 'CONSTRAINT_NAME')->all();
    $esperadas = array_fill_keys(['ri_grupo_fk', 'ri_modulo_fk', 'ri_requisito_fk', 'riv_actividad_version_fk', 'riv_interno_fk'], 'RESTRICT');
    ksort($fks, SORT_STRING);
    verificar($fks === $esperadas, 'El esquema nuevo no tiene exactamente las cinco referencias RESTRICT esperadas.');
    echo 'Actualización con datos previos: '.count($inv)." tablas cotejadas por esquema y contenido; 5 claves foráneas RESTRICT.\n";
    $ejecutar('migrate:rollback', $migrar + ['--step' => 1]);
    verificar(inventarioPrevio() === $inv && ! $db->getSchemaBuilder()->hasTable('requisitos_internos')
        && ! $db->getSchemaBuilder()->hasTable('requisito_interno_versiones'), 'La reversión en vacío no conservó la base previa.');
    $ejecutar('migrate', $migrar);
    verificar(inventarioPrevio() === $inv, 'La reaplicación modificó la base previa.');
    echo "Reversión en vacío y reaplicación verificadas.\n";

    $requisito = app(RequisitosInscripcionService::class)->agregar($gestor, $sede->id, $destino->edicion->curso_id, [
        'nombre' => 'Acreditación previa', 'descripcion' => 'Curso previo', 'obligatorio' => true,
        'requiere_documento' => false, 'grupo_origen_id' => $origen->id, 'modulo_origen_id' => null,
    ]);
    try {
        $requisito->internos()->sole()->versiones()->attach($version->id + 10000);
        throw new RuntimeException('MariaDB admitió una revisión inexistente.');
    } catch (QueryException $error) {
        verificar((int) $error->errorInfo[1] === 1452, 'Error distinto de clave foránea.');
    }
    try {
        app(InscripcionService::class)->inscribirGratuita($usuario, $destino->edicion->curso_id, $destino->id);
        throw new RuntimeException('La entrega sin versión permitió inscribir.');
    } catch (ValidationException $error) {
        verificar(isset($error->errors()['requisitos']), 'El bloqueo no correspondió al requisito.');
    }
    $salida = new BufferedOutput;
    try {
        $codigo = $kernel->call('migrate:rollback', $migrar + ['--step' => 1, '--no-interaction' => true], $salida);
        verificar($codigo !== 0 && str_contains($salida->fetch(), 'La reversión perdería prerrequisitos internos'), 'La reversión poblada no fue bloqueada.');
    } catch (RuntimeException $error) {
        verificar(str_contains($error->getMessage(), 'La reversión perdería prerrequisitos internos'), $error->getMessage());
    }
    verificar($requisito->internos()->sole()->versiones()->count() === 1, 'El bloqueo de reversión retiró datos.');
    echo "Referencia inexistente, versión histórica desconocida y reversión con datos rechazadas.\n";

    $proceso = new Process([PHP_BINARY, __FILE__, '--confirmar', (string) $usuario->id, (string) $destino->id], timeout: 15);
    DB::beginTransaction();
    try {
        app(EvaluacionService::class)->registrar($gestor, $sede->id, $entrega->id, '90');
        $proceso->start();
        verificar($proceso->waitUntil(fn ($tipo, $texto) => str_contains($texto, 'Confirmación iniciada.')), 'No se inició la confirmación concurrente.');
        usleep(250000);
        verificar($proceso->isRunning(), 'La confirmación terminó antes de consolidar la evaluación.');
        DB::commit();
        verificar($proceso->wait() === 0, $proceso->getErrorOutput().$proceso->getOutput());
        verificar($destino->inscripciones()->where('participante_id', $usuario->participante->id)->where('estado', 'confirmada')->count() === 1,
            'La confirmación concurrente no produjo exactamente una inscripción.');
    } finally {
        if (DB::transactionLevel() > 0) {
            DB::rollBack();
        }
        if ($proceso->isRunning()) {
            $proceso->stop();
        }
    }
    echo "Confirmación concurrente con evaluación verificada; una inscripción y ningún duplicado.\n";
    $inscripcionHistorica = $destino->inscripciones()->sole()->getAttributes();
    $grupoB = Grupo::forceCreate(['edicion_id' => $origen->edicion_id, 'codigo' => 'GRUPO-B', 'cupo_maximo' => 3, 'estado' => 'abierta']);
    $actividadB = Actividad::forceCreate(['grupo_id' => $grupoB->id, 'modulo_id' => $modulo->id,
        'tipo' => 'final', 'titulo' => 'Final del grupo B', 'estado' => 'publicada']);
    $datosRevision = $version->only(['titulo', 'instrucciones', 'formato', 'obligatoria', 'puntaje_maximo', 'ponderacion', 'intentos_maximos', 'minutos']);
    $anteriorB = ActividadVersion::forceCreate($datosRevision + ['actividad_id' => $actividadB->id, 'publicada_at' => now()->subDays(5)]);
    $actualB = ActividadVersion::forceCreate($datosRevision + ['actividad_id' => $actividadB->id, 'publicada_at' => now()->subDays(4)]);
    $otraPersona = app(RegistroParticipanteService::class)->registrar('Otra persona de ensayo', 'grupo-b@example.test', bin2hex(random_bytes(16)));
    $inscripcionB = Inscripcion::forceCreate(['participante_id' => $otraPersona->participante->id, 'grupo_id' => $grupoB->id,
        'estado' => 'confirmada', 'fecha_inscripcion' => now()->subDays(6), 'precio_acordado' => '0.00']);
    $entregaB = Entrega::forceCreate(['inscripcion_id' => $inscripcionB->id, 'actividad_id' => $actividadB->id,
        'actividad_version_id' => $anteriorB->id, 'estado' => 'enviada', 'fecha_entrega' => now()->subDays(2), 'numero_intento' => 1]);
    Evaluacion::forceCreate(['entrega_id' => $entregaB->id, 'calificado_por' => $gestor->id,
        'calificacion' => 90, 'tipo_calificacion' => 'manual', 'fecha_evaluacion' => now()->subDay()]);
    $inscribir = fn () => app(InscripcionService::class)->inscribirGratuita($otraPersona, $destino->edicion->curso_id, $destino->id);
    $rechazar = function () use ($inscribir): void {
        try {
            $inscribir();
            throw new RuntimeException('Se confirmó sin una alternativa completa y autorizada.');
        } catch (ValidationException $error) {
            verificar(isset($error->errors()['requisitos']), 'El bloqueo no correspondió al requisito.');
        }
    };
    $rechazar();
    $servicio = app(RequisitosInscripcionService::class);
    $servicio->agregarAlternativa($gestor, $sede->id, $destino->edicion->curso_id, $requisito->id, [
        'grupo_origen_id' => $grupoB->id, 'motivo' => 'Mismo programa en un grupo alternativo',
    ]);
    $alternativa = $requisito->internos()->where('grupo_origen_id', $grupoB->id)->sole();
    $rechazar();
    $servicio->autorizarRevisiones($gestor, $sede->id, $destino->edicion->curso_id, $requisito->id, $alternativa->id, [
        'actividad_version_ids' => [$anteriorB->id], 'motivo' => 'La revisión previa acredita los mismos resultados',
    ]);
    $confirmadaB = $inscribir();
    $prueba = Bitacora::where('accion', 'inscripciones.crear')->where('registro_id', $confirmadaB->id)->sole()
        ->detalles_json['acreditaciones_internas'][0];
    verificar($confirmadaB->estado === 'confirmada' && $prueba['inscripcion_origen_id'] === $inscripcionB->id
        && $prueba['actividad_version_ids'] === [$anteriorB->id]
        && $alternativa->versiones()->count() === 2 && $alternativa->versiones()->whereKey($actualB->id)->exists(),
        'La nueva alternativa no conserva criterios o no identifica la revisión utilizada.');
    verificar(Inscripcion::findOrFail($inscripcionHistorica['id'])->getAttributes() === $inscripcionHistorica
        && Bitacora::where('accion', 'requisitos.agregar_alternativa')->count() === 1
        && Bitacora::where('accion', 'requisitos.autorizar_revisiones')->count() === 1,
        'La ampliación alteró una inscripción histórica o faltó su bitácora.');
    echo "Ampliación posterior al primer ingreso: grupo alternativo, revisión histórica explícita y bitácora comprobados.\n";
    exit(0);
} catch (Throwable $error) {
    fwrite(STDERR, $error->getMessage().PHP_EOL);
    exit(1);
}
