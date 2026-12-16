<?php

use App\Http\Controllers\AulaVirtualController;
use App\Http\Controllers\CancelacionInscripcionController;
use App\Http\Controllers\CatalogoCursosController;
use App\Http\Controllers\CuentaController;
use App\Http\Controllers\InicioController;
use App\Http\Controllers\InscripcionGratuitaController;
use App\Http\Controllers\InvitacionCuentaController;
use App\Http\Controllers\MisCursosController;
use App\Http\Controllers\RecuperacionContrasenaController;
use App\Http\Controllers\RegistroController;
use App\Http\Controllers\SesionController;
use App\Http\Controllers\VerificacionCorreoController;
use App\Http\Middleware\ProtegerInvitacion;
use App\Http\Middleware\ProtegerRecuperacion;
use App\Http\Middleware\VerificacionCorreoHabilitada;
use Illuminate\Support\Facades\Route;

Route::get('/', InicioController::class)->name('inicio');
Route::get('/aviso-de-privacidad', function () {
    abort_unless(config('institucional.privacidad.habilitado') === true, 404);

    return view('publico.privacidad');
})->name('privacidad');
Route::get('/cursos', [CatalogoCursosController::class, 'index'])->name('cursos.index');
Route::get('/cursos/{curso}', [CatalogoCursosController::class, 'show'])->whereNumber('curso')->name('cursos.show');
Route::get('/cursos/{curso}/acceso', [CatalogoCursosController::class, 'acceso'])->whereNumber('curso')->name('cursos.acceso');

Route::middleware(['auth:web', 'cuenta.activa', 'verified'])->group(function (): void {
    Route::post('/cursos/{curso}/grupos/{grupo}/inscripcion', [InscripcionGratuitaController::class, 'store'])
        ->whereNumber(['curso', 'grupo'])->middleware('throttle:inscripcion-gratuita')->name('inscripciones.gratuitas.store');
    Route::get('/mis-cursos', MisCursosController::class)->name('mis-cursos');
    Route::get('/mis-cursos/{inscripcion}/aula', AulaVirtualController::class)
        ->whereNumber('inscripcion')->name('aula.show');
    Route::controller(CancelacionInscripcionController::class)->prefix('mis-cursos/{inscripcion}/cancelar')
        ->whereNumber('inscripcion')->group(function (): void {
            Route::get('/', 'confirmar')->name('inscripciones.cancelar');
            Route::post('/', 'guardar')->name('inscripciones.cancelar.store');
        });
});

Route::middleware('guest:web')->group(function (): void {
    Route::get('/register', [RegistroController::class, 'create'])->name('register');
    Route::post('/register', [RegistroController::class, 'store'])->middleware('throttle:registro')->name('register.store');
    Route::get('/login', [SesionController::class, 'create'])->name('login');
    Route::post('/login', [SesionController::class, 'store'])->middleware('throttle:login')->name('login.store');

    Route::middleware(ProtegerInvitacion::class)->controller(InvitacionCuentaController::class)->group(function (): void {
        Route::get('/activar-cuenta', 'formulario')->name('invitaciones.aceptar');
        Route::post('/activar-cuenta', 'aceptar')->name('invitaciones.confirmar');
    });

    Route::middleware(ProtegerRecuperacion::class)->controller(RecuperacionContrasenaController::class)->group(function (): void {
        Route::get('/olvide-mi-contrasena', 'solicitar')->name('password.request');
        Route::post('/olvide-mi-contrasena', 'enviar')->name('password.email');
        Route::get('/restablecer-contrasena', 'nuevaContrasena')->name('password.reset');
        Route::post('/restablecer-contrasena', 'restablecer')->name('password.update');
    });
});

Route::post('/logout', [SesionController::class, 'destroy'])->middleware('auth:web')->name('logout');
Route::get('/mi-cuenta', CuentaController::class)->middleware(['auth:web', 'cuenta.activa'])->name('cuenta');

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
require __DIR__.'/superadministracion.php';
