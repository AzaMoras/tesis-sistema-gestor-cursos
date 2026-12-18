<?php

use App\Http\Controllers\AgendaInstructorController;
use App\Http\Controllers\ActividadesAcademicasController;
use App\Http\Controllers\AulaVirtualController;
use App\Http\Controllers\AvisosAcademicosController;
use App\Http\Controllers\CancelacionInscripcionController;
use App\Http\Controllers\CatalogoCursosController;
use App\Http\Controllers\CuentaController;
use App\Http\Controllers\InicioController;
use App\Http\Controllers\InscripcionGratuitaController;
use App\Http\Controllers\InvitacionCuentaController;
use App\Http\Controllers\MisCursosController;
use App\Http\Controllers\ListaEsperaController;
use App\Http\Controllers\PagoSimuladoController;
use App\Http\Controllers\RecuperacionContrasenaController;
use App\Http\Controllers\RegistroController;
use App\Http\Controllers\RequisitoInscripcionController;
use App\Http\Controllers\SesionController;
use App\Http\Controllers\SesionVirtualController;
use App\Http\Controllers\VigenciaAcademicaController;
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
    Route::get('/mis-cursos/avisos', [AvisosAcademicosController::class, 'index'])->name('avisos.index');
    Route::post('/mis-cursos/avisos/{aviso}', [AvisosAcademicosController::class, 'leer'])->whereUuid('aviso')->name('avisos.leer');
    Route::get('/cursos/{curso}/requisitos-de-inscripcion', [RequisitoInscripcionController::class, 'propios'])
        ->whereNumber('curso')->name('requisitos.propios');
    Route::post('/cursos/{curso}/requisitos-de-inscripcion/{requisito}', [RequisitoInscripcionController::class, 'entregar'])
        ->whereNumber(['curso', 'requisito'])->middleware('throttle:inscripcion-gratuita')->name('requisitos.entregar');
    Route::get('/mis-cursos/lista-espera', [ListaEsperaController::class, 'index'])->name('lista-espera.index');
    Route::post('/cursos/{curso}/grupos/{grupo}/lista-espera', [ListaEsperaController::class, 'solicitar'])
        ->whereNumber(['curso', 'grupo'])->middleware('throttle:inscripcion-gratuita')->name('lista-espera.solicitar');
    Route::post('/mis-cursos/lista-espera/{solicitud}', [ListaEsperaController::class, 'decidir'])
        ->whereNumber('solicitud')->middleware('throttle:inscripcion-gratuita')->name('lista-espera.decidir');
    Route::post('/cursos/{curso}/grupos/{grupo}/reserva-pago', [PagoSimuladoController::class, 'reservar'])
        ->whereNumber(['curso', 'grupo'])->middleware('throttle:inscripcion-gratuita')->name('pagos.simulados.reservar');
    Route::get('/mis-cursos/{inscripcion}/pago-simulado', [PagoSimuladoController::class, 'mostrar'])
        ->whereNumber('inscripcion')->name('pagos.simulados.mostrar');
    Route::post('/mis-cursos/{inscripcion}/pago-simulado', [PagoSimuladoController::class, 'registrar'])
        ->whereNumber('inscripcion')->middleware('throttle:inscripcion-gratuita')->name('pagos.simulados.registrar');
    Route::get('/mis-cursos/{inscripcion}/aula', AulaVirtualController::class)
        ->whereNumber('inscripcion')->name('aula.show');
    Route::post('/aula/{inscripcion}/prorroga', [VigenciaAcademicaController::class, 'prorrogar'])
        ->whereNumber('inscripcion')->name('aula.prorrogar');
    Route::prefix('/aula/{inscripcion}')->whereNumber('inscripcion')->controller(ActividadesAcademicasController::class)->group(function (): void {
        Route::get('/actividades', 'participante')->name('aula.actividades');
        Route::post('/actividades/{actividad}', 'entregar')->whereNumber('actividad')->name('aula.actividades.entregar');
        Route::post('/actividades/{actividad}/iniciar', 'iniciarFinal')->whereNumber('actividad')->name('aula.actividades.iniciar');
        Route::get('/entregas/{entrega}/archivo', 'descargarPropia')->whereNumber('entrega')->name('aula.entregas.archivo');
        Route::get('/constancia', 'constancia')->name('aula.constancia');
    });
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
Route::middleware(['auth:web', 'cuenta.activa'])->group(function (): void {
    Route::prefix('/academico/{institucion}/grupos/{grupo}/actividades')->whereNumber(['institucion', 'grupo'])
        ->name('academico.')->controller(ActividadesAcademicasController::class)->group(function (): void {
            Route::get('/', 'gestion')->name('actividades');
            Route::post('/', 'guardar')->name('actividades.crear');
            Route::put('/{actividad}', 'guardar')->whereNumber('actividad')->name('actividades.editar');
            Route::post('/{actividad}/{accion}', 'cambiar')->whereNumber('actividad')
                ->whereIn('accion', ['publicar', 'archivar'])->name('actividades.estado');
            Route::get('/{actividad}/entregas', 'entregas')->whereNumber('actividad')->name('entregas');
            Route::post('/{actividad}/entregas/{entrega}', 'calificar')->whereNumber(['actividad', 'entrega'])->name('entregas.calificar');
            Route::get('/{actividad}/entregas/{entrega}/archivo', 'descargarPersonal')->whereNumber(['actividad', 'entrega'])->name('entregas.archivo');
        });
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
    Route::post('/email/verify', [VerificacionCorreoController::class, 'confirmar'])
        ->middleware('throttle:verificacion')->name('verification.confirmar');
    Route::get('/email/verify/{id}/{hash}', [VerificacionCorreoController::class, 'verify'])
        ->middleware(['signed', 'throttle:verificacion'])->name('verification.verify');
    Route::post('/email/verification-notification', [VerificacionCorreoController::class, 'send'])
        ->middleware('throttle:verificacion')->name('verification.send');
});

require __DIR__.'/tesis_vistas_demo.php';
require __DIR__.'/gestion.php';
require __DIR__.'/contenido.php';
require __DIR__.'/superadministracion.php';
