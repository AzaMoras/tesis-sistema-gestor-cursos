<?php

use App\Http\Controllers\AgendaInstructorController;
use App\Http\Controllers\AulaVirtualController;
use App\Http\Controllers\CatalogoCursosController;
use App\Http\Controllers\CuentaController;
use App\Http\Controllers\InicioController;
use App\Http\Controllers\InscripcionGratuitaController;
use App\Http\Controllers\MisCursosController;
use App\Http\Controllers\RegistroController;
use App\Http\Controllers\SesionController;
use App\Http\Controllers\SesionVirtualController;
use App\Http\Controllers\VerificacionCorreoController;
use App\Http\Middleware\VerificacionCorreoHabilitada;
use Illuminate\Support\Facades\Route;

Route::get('/', InicioController::class)->name('inicio');
Route::get('/cursos', [CatalogoCursosController::class, 'index'])->name('cursos.index');
Route::get('/cursos/{curso}', [CatalogoCursosController::class, 'show'])->whereNumber('curso')->name('cursos.show');
Route::get('/cursos/{curso}/acceso', [CatalogoCursosController::class, 'acceso'])->whereNumber('curso')->name('cursos.acceso');

Route::middleware(['auth:web', 'cuenta.activa', 'verified'])->group(function (): void {
    Route::post('/cursos/{curso}/grupos/{grupo}/inscripcion', [InscripcionGratuitaController::class, 'store'])
        ->whereNumber(['curso', 'grupo'])->middleware('throttle:inscripcion-gratuita')->name('inscripciones.gratuitas.store');
    Route::get('/mis-cursos', MisCursosController::class)->name('mis-cursos');
    Route::get('/mis-cursos/{inscripcion}/aula', AulaVirtualController::class)
        ->whereNumber('inscripcion')->name('aula.show');
});

Route::middleware('guest:web')->group(function (): void {
    Route::get('/register', [RegistroController::class, 'create'])->name('register');
    Route::post('/register', [RegistroController::class, 'store'])->middleware('throttle:registro')->name('register.store');
    Route::get('/login', [SesionController::class, 'create'])->name('login');
    Route::post('/login', [SesionController::class, 'store'])->middleware('throttle:login')->name('login.store');
});

Route::post('/logout', [SesionController::class, 'destroy'])->middleware('auth:web')->name('logout');
Route::get('/mi-cuenta', CuentaController::class)->middleware(['auth:web', 'cuenta.activa'])->name('cuenta');
Route::middleware(['auth:web', 'cuenta.activa'])->group(function (): void {
    Route::get('/academico/asistencia', [SesionVirtualController::class, 'directorioAsistencia'])->name('asistencia.institucional');
    Route::get('/agenda-instructor', [AgendaInstructorController::class, 'instituciones'])->name('agenda.instituciones');
    Route::get('/agenda-instructor/{institucion}', [AgendaInstructorController::class, 'mostrar'])
        ->whereNumber('institucion')->middleware('instructor')->name('agenda.show');
    Route::prefix('/academico/{institucion}/grupos/{grupo}/sesiones')->whereNumber(['institucion', 'grupo'])
        ->middleware('rol:administrador,coordinador,instructor')->name('sesiones.')->group(function (): void {
            Route::get('/', [SesionVirtualController::class, 'index'])->name('index');
            Route::get('/{sesion}', [SesionVirtualController::class, 'detalle'])->whereNumber('sesion')->name('detalle');
            Route::post('/', [SesionVirtualController::class, 'guardar'])->defaults('accion', 'programar')->name('programar');
            foreach (['editar', 'transferir', 'cancelar', 'realizar'] as $accion) {
                Route::post('/{sesion}/'.$accion, [SesionVirtualController::class, 'guardar'])
                    ->whereNumber('sesion')->defaults('accion', $accion)->name($accion);
            }
            Route::post('/{sesion}/asistencia', [SesionVirtualController::class, 'asistencia'])->whereNumber('sesion')->name('asistencia');
            Route::post('/{sesion}/asistencia/corregir', [SesionVirtualController::class, 'asistencia'])->whereNumber('sesion')->name('asistencia.corregir');
        });
});

Route::middleware(['auth:web', 'cuenta.activa', VerificacionCorreoHabilitada::class])->group(function (): void {
    Route::get('/email/verify', [VerificacionCorreoController::class, 'notice'])->name('verification.notice');
    Route::get('/email/verify/{id}/{hash}', [VerificacionCorreoController::class, 'verify'])
        ->middleware(['signed', 'throttle:verificacion'])->name('verification.verify');
    Route::post('/email/verification-notification', [VerificacionCorreoController::class, 'send'])
        ->middleware('throttle:verificacion')->name('verification.send');
});

require __DIR__.'/tesis_vistas_demo.php';
require __DIR__.'/gestion.php';
require __DIR__.'/contenido.php';
