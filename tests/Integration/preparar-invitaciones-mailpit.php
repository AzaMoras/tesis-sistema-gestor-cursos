<?php

use App\Models\Institucion;
use App\Models\Permiso;
use App\Models\Rol;
use App\Models\User;
use App\Services\AdministracionUsuariosService;
use App\Services\SuperadministradoresService;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

if (getenv('APP_ENV') !== 'testing' || getenv('ISSUE57_DOCKER_TEST') !== '1'
    || getenv('DB_HOST') !== 'db' || getenv('DB_DATABASE') !== 'aula_test_issue57'
    || is_file(dirname(__DIR__, 2).'/bootstrap/cache/config.php')) {
    throw new RuntimeException('Se requiere el Compose aislado de la Issue #57.');
}

require dirname(__DIR__, 2).'/vendor/autoload.php';
$app = require dirname(__DIR__, 2).'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
$db = DB::selectOne('SELECT VERSION() AS version, @@datadir AS directorio, DATABASE() AS nombre');
if (! str_starts_with($db->version, '11.8.9-MariaDB') || $db->directorio !== '/var/lib/mysql/'
    || $db->nombre !== 'aula_test_issue57' || config('mail.mailers.recuperacion.host') !== 'mailpit'
    || Schema::getTables($db->nombre) !== []) {
    throw new RuntimeException('El ensayo necesita una base vacía y el SMTP Mailpit aislado.');
}
if (Artisan::call('migrate') !== 0) {
    throw new RuntimeException('Falló la migración del entorno Mailpit.');
}

const CLAVE_FIXTURE = 'PruebaAulaVerde!5726';
$institucion = Institucion::forceCreate(['nombre' => 'Institución virtual de ensayo', 'slug' => 'issue57', 'estado' => 'activa']);
$admin = User::forceCreate(['name' => 'Administración de ensayo', 'email' => 'admin@example.test', 'password' => CLAVE_FIXTURE, 'estado_cuenta' => 'activa']);
$rol = Rol::forceCreate(['clave' => 'administrador', 'nombre' => 'Administrador']);
Rol::forceCreate(['clave' => 'coordinador', 'nombre' => 'Coordinador']);
$permiso = Permiso::forceCreate(['clave' => AdministracionUsuariosService::PERMISO, 'descripcion' => 'Gestionar usuarios']);
DB::table('rol_permiso')->insert(['rol_id' => $rol->id, 'permiso_id' => $permiso->id]);
$admin->asignacionesInstitucionales()->forceCreate(['institucion_id' => $institucion->id, 'rol_id' => $rol->id]);
app(SuperadministradoresService::class)->inicializar('Superadministrador de ensayo', 'super@example.test', CLAVE_FIXTURE, CLAVE_FIXTURE);

echo 'Mailpit aislado en '.$db->version.' con '.DB::table('migrations')->count()." migraciones y cuentas de ensayo.\n";
