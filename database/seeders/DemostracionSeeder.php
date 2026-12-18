<?php

namespace Database\Seeders;

use App\Models\GrupoInstructor;
use App\Models\Institucion;
use App\Models\Permiso;
use App\Models\Rol;
use App\Models\User;
use App\Models\UsuarioRol;
use App\Services\AdministracionUsuariosService;
use App\Services\ContenidoCursoService;
use App\Services\GestionOfertaService;
use App\Services\InscripcionService;
use App\Services\RegistroParticipanteService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use RuntimeException;

final class DemostracionSeeder extends Seeder
{
    public const CENTRO = 'centro-capacitacion-aula-verde-seeder';

    public const SEGUNDO_CENTRO = 'centro-virtual-horizonte-seeder';

    public const DOMINIO = '@aula-verde-seeder.example.test';

    private const CUENTAS = ['admin', 'admin-horizonte', 'coordinacion', 'instructor1', 'instructor2',
        'participante1', 'participante2', 'participante3', 'participante4'];

    private array $clavesPrivadas = [];

    public function run(
        GestionOfertaService $oferta,
        ContenidoCursoService $contenido,
        InscripcionService $inscripciones,
        RegistroParticipanteService $registro,
        AdministracionUsuariosService $usuarios,
    ): void {
        $this->comprobarDestino();
        if (app()->environment('production')) {
            $this->clavesPrivadas = $this->leerClavesPrivadas();
        }
        $archivo = __DIR__.'/data/oferta-demostracion.json';
        $plan = json_decode(file_get_contents($archivo), true, flags: JSON_THROW_ON_ERROR);

        $creado = DB::transaction(function () use ($oferta, $contenido, $inscripciones, $registro, $usuarios, $plan): bool {
            // La migración global garantiza esta fila, incluso en una base sin usuarios.
            // El bloqueo serializa la inicialización con otra carga o un alta global.
            Rol::where('clave', Rol::SUPERADMINISTRADOR)->lockForUpdate()->sole(['id']);
            if (Institucion::where('slug', self::CENTRO)->exists()
                && Institucion::where('slug', self::SEGUNDO_CENTRO)->exists()
                && User::where('email', 'admin'.self::DOMINIO)->exists()) {
                return false;
            }
            if (User::withTrashed()->exists() || Institucion::withTrashed()->exists()
                || DB::table('usuario_rol_global')->exists() || DB::table('rol_permiso')->exists()) {
                throw new RuntimeException('El Seeder requiere una base aislada sin usuarios, instituciones ni permisos asignados.');
            }

            $institucion = Institucion::forceCreate([
                'slug' => self::CENTRO, 'nombre' => 'Centro de Capacitación Aula Verde (demostración)', 'estado' => 'activa',
            ]);
            $segunda = Institucion::forceCreate([
                'slug' => self::SEGUNDO_CENTRO, 'nombre' => 'Centro Virtual Horizonte (demostración)', 'estado' => 'activa',
            ]);
            $roles = $this->prepararRoles();
            $admin = $this->crearPersonal('admin', 'Administración Aula Verde Demo', $institucion, $roles['administrador']);
            $this->crearPersonal('admin-horizonte', 'Administración Horizonte Demo', $segunda, $roles['administrador']);
            $this->crearPersonal('coordinacion', 'Coordinación Académica Demo', $institucion, $roles['coordinador']);

            $docentes = [];
            foreach (['instructor1' => 'Infraestructura digital', 'instructor2' => 'Sostenibilidad'] as $alias => $especialidad) {
                $docente = $this->crearPersonal($alias, 'Docencia Demo de '.$especialidad, $institucion, $roles['instructor']);
                $perfil = $docente->instructor()->create(['especialidad' => $especialidad]);
                $usuarios->asignarRol($admin, $institucion->id, $docente->id, 'instructor');
                $docentes[$alias] = $perfil->id;
            }
            $participantes = [];
            for ($numero = 1; $numero <= 4; $numero++) {
                $participantes[$numero] = $registro->registrar(
                    'Participante Demo '.$numero,
                    'participante'.$numero.self::DOMINIO,
                    $this->claveFicticia('participante'.$numero),
                );
            }

            $grupos = $this->publicarOferta($oferta, $contenido, $admin, $institucion, $plan, $docentes);
            [$curso, $grupo] = $grupos['RED'];
            $cancelada = $inscripciones->inscribirGratuita($participantes[2], $curso, $grupo);
            $inscripciones->cancelar($admin, $institucion->id, $cancelada->id, 'Demostración de cancelación y liberación del cupo.');
            $inscripciones->inscribirGratuita($participantes[3], $curso, $grupo);
            [$curso, $grupo] = $grupos['WEB'];
            $inscripciones->inscribirGratuita($participantes[1], $curso, $grupo);

            return true;
        }, attempts: 3);

        $this->command?->info($creado ? 'Escenario ficticio creado.' : 'Escenario ficticio existente. No se modificaron sus registros.');
    }

    private function comprobarDestino(): void
    {
        $conexion = DB::connection();
        $directorioDb = database_path('aula-verde-seeder.sqlite');
        $destino = $conexion->getDatabaseName();
        $sqlite = $conexion->getDriverName() === 'sqlite'
            && (app()->environment('testing') && $destino === ':memory:'
                || is_file($directorioDb) && realpath($destino) === realpath($directorioDb));
        $maria = $conexion->getDriverName() === 'mariadb' && $destino === 'aula_demo_seeder';
        $demoAislada = app()->environment('production') && $maria
            && $conexion->getConfig('username') === 'aula_demo'
            && config('mail.default') === 'array'
            && ! config('auth.verification.enabled')
            && ! config('recuperacion.enabled')
            && ! config('invitaciones.enabled')
            && getenv('AULA_VERDE_DEMO_STANDALONE') === '1';
        $ensayo = app()->environment('local', 'testing') && ($sqlite || $maria);
        if ((! $ensayo && ! $demoAislada) || app()->configurationIsCached()
            || getenv('AULA_VERDE_DEMO_SEED') !== '1' || filled($conexion->getConfig('url'))) {
            throw new RuntimeException('Autorice el Seeder con AULA_VERDE_DEMO_SEED=1 y seleccione una base aislada de demostración.');
        }
        if ($maria && $conexion->scalar('SELECT DATABASE()') !== 'aula_demo_seeder') {
            throw new RuntimeException('La conexión efectiva de MariaDB no corresponde al Seeder.');
        }
        if ($demoAislada && explode('@', $conexion->scalar('SELECT CURRENT_USER()'), 2)[0] !== 'aula_demo') {
            throw new RuntimeException('La cuenta efectiva de MariaDB no corresponde a la demostración.');
        }
        if (! Schema::hasTable('migrations') || DB::table('migrations')->count() !== count(glob(database_path('migrations/*.php')))) {
            throw new RuntimeException('Aplique primero todas las migraciones en la base aislada.');
        }
    }

    private function prepararRoles(): array
    {
        $roles = [];
        foreach ([
            'administrador' => ['Administración institucional', ['usuarios.gestionar', 'cursos.gestionar', 'inscripciones.gestionar', 'asistencias.registrar', 'pagos.verificar', 'requisitos.revisar', 'reportes.consultar', 'evaluaciones.calificar', 'constancias.emitir']],
            'coordinador' => ['Coordinación académica', ['cursos.gestionar', 'asistencias.registrar', 'reportes.consultar']],
            'instructor' => ['Instructor', ['sesiones.gestionar', 'asistencias.registrar', 'evaluaciones.calificar', 'actividades.gestionar']],
            'participante' => ['Participante', []],
        ] as $clave => [$nombre, $permisos]) {
            $rol = Rol::where('clave', $clave)->first() ?? Rol::forceCreate(['clave' => $clave, 'nombre' => $nombre]);
            foreach ($permisos as $permiso) {
                $registro = Permiso::where('clave', $permiso)->first()
                    ?? Permiso::forceCreate(['clave' => $permiso, 'descripcion' => $permiso]);
                DB::table('rol_permiso')->insert(['rol_id' => $rol->id, 'permiso_id' => $registro->id]);
            }
            $roles[$clave] = $rol;
        }

        return $roles;
    }

    private function crearPersonal(string $alias, string $nombre, Institucion $institucion, Rol $rol): User
    {
        $usuario = User::forceCreate([
            'email' => $alias.self::DOMINIO, 'name' => $nombre, 'password' => $this->claveFicticia($alias), 'estado_cuenta' => 'activa',
        ]);
        UsuarioRol::forceCreate(['user_id' => $usuario->id, 'institucion_id' => $institucion->id, 'rol_id' => $rol->id]);

        return $usuario;
    }

    private function leerClavesPrivadas(): array
    {
        // Entrada redirigida por el operador y acotada. Evita argumentos, variables y salida con contraseñas.
        $entrada = stream_get_contents(STDIN, 4097);
        $claves = is_string($entrada) && strlen($entrada) <= 4096 ? json_decode($entrada, true) : null;
        if (! is_array($claves) || count($claves) !== count(self::CUENTAS)) {
            throw new RuntimeException('Se requiere un mapa privado de contraseñas ficticias por cuenta.');
        }
        foreach (self::CUENTAS as $alias) {
            $clave = $claves[$alias] ?? null;
            if (! is_string($clave) || strlen($clave) < 24 || strlen($clave) > 72 || str_contains($clave, "\0")) {
                throw new RuntimeException('Cada cuenta requiere una contraseña ficticia válida de 24 a 72 bytes.');
            }
        }
        if (count(array_unique($claves)) !== count(self::CUENTAS)) {
            throw new RuntimeException('Usa una contraseña distinta por cuenta de demostración.');
        }

        return $claves;
    }

    private function claveFicticia(string $alias): string
    {
        if ($this->clavesPrivadas !== []) {
            return $this->clavesPrivadas[$alias];
        }
        $clave = getenv('AULA_VERDE_DEMO_PASSWORD');
        if ($clave === false || $clave === '') {
            return Str::password(32);
        }
        if (strlen($clave) < 12 || strlen($clave) > 72 || str_contains($clave, "\0")) {
            throw new RuntimeException('La clave ficticia debe tener entre 12 y 72 bytes.');
        }

        return $clave;
    }

    private function publicarOferta(
        GestionOfertaService $oferta,
        ContenidoCursoService $contenido,
        User $actor,
        Institucion $institucion,
        array $plan,
        array $docentes,
    ): array {
        $categorias = [];
        $grupos = [];
        foreach ($plan as $item) {
            $categoria = $categorias[$item['categoria']] ??= $oferta->guardar($actor, $institucion->id, 'categorias', null, [
                'nombre' => $item['categoria'], 'slug' => Str::slug($item['categoria']),
            ]);
            $curso = $oferta->guardar($actor, $institucion->id, 'cursos', null, [
                'categoria_id' => $categoria->id, 'titulo' => $item['titulo'],
                'descripcion' => $item['descripcion'], 'objetivos' => $item['objetivos'],
            ]);
            $edicion = $oferta->guardar($actor, $institucion->id, 'ediciones', null, [
                'curso_id' => $curso->id, 'clave' => $item['clave'].'-01', 'modalidad' => $item['modalidad'],
                'fecha_inicio' => today()->toDateString(), 'fecha_fin' => today()->addWeeks(6)->toDateString(),
                'cierre_inscripciones_at' => today()->addWeeks(4)->setTime(18, 0)->format('Y-m-d\TH:i'),
                'precio' => $item['precio'], 'moneda' => 'MXN',
            ]);
            $grupo = $oferta->guardar($actor, $institucion->id, 'grupos', null, [
                'edicion_id' => $edicion->id, 'codigo' => $item['clave'].'-G01', 'cupo_maximo' => $item['cupo'],
            ]);
            if (isset($item['instructor'])) {
                GrupoInstructor::forceCreate([
                    'grupo_id' => $grupo->id, 'instructor_id' => $docentes[$item['instructor']],
                    'funcion' => 'titular', 'fecha_asignacion' => today(),
                ]);
            }
            foreach ($item['modulos'] as $indice => [$titulo, $descripcion, $url]) {
                $modulo = $contenido->guardarModulo($actor, $institucion->id, $curso->id, null, [
                    'titulo' => $titulo, 'descripcion' => $descripcion, 'orden' => $indice + 1, 'obligatorio' => true,
                ]);
                $material = $contenido->guardarMaterial($actor, $institucion->id, $curso->id, $modulo->id, null, [
                    'titulo' => 'Lectura: '.$titulo, 'tipo' => 'enlace', 'url_externa' => $url, 'orden' => 1,
                ]);
                $contenido->publicarMaterial($actor, $institucion->id, $curso->id, $modulo->id, $material->id, true);
            }
            foreach (['cursos' => $curso, 'ediciones' => $edicion, 'grupos' => $grupo] as $tipo => $registro) {
                $oferta->publicar($actor, $institucion->id, $tipo, $registro->id);
            }
            $grupos[$item['clave']] = [$curso->id, $grupo->id];
        }

        return $grupos;
    }
}
