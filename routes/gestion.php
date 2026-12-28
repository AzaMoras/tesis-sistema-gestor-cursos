<?php

use App\Http\Controllers\CancelacionInscripcionController;
use App\Http\Controllers\ActividadesAcademicasController;
use App\Http\Controllers\GestionOfertaController;
use App\Http\Controllers\GestionUsuariosController;
use App\Http\Controllers\VigenciaAcademicaController;
use App\Http\Controllers\PanelInstitucionalController;
use App\Http\Middleware\GestionUsuariosMiddleware;
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\PagoSimuladoController;
use App\Http\Controllers\RequisitoInscripcionController;
use App\Http\Controllers\ReportesInstitucionalesController;
use App\Http\Controllers\ExportacionReportesController;

Route::middleware(['auth:web', 'cuenta.activa'])->group(function (): void {
    Route::post('/gestion/{institucion}/grupos/{grupo}/inscripciones/{inscripcion}/constancia', [ActividadesAcademicasController::class, 'emitir'])
        ->whereNumber(['institucion', 'grupo', 'inscripcion'])->name('gestion.inscripciones.constancia');
    Route::post('/gestion/{institucion}/grupos/{grupo}/inscripciones/{inscripcion}/activar-acceso', [VigenciaAcademicaController::class, 'activar'])
        ->whereNumber(['institucion', 'grupo', 'inscripcion'])
        ->middleware(['rol:administrador,coordinador', 'permiso:inscripciones.gestionar'])
        ->name('gestion.inscripciones.activar-acceso');
    Route::get('/gestion/{institucion}/pagos-simulados', [PagoSimuladoController::class, 'revisarListado'])
        ->whereNumber('institucion')->name('gestion.pagos-simulados');
    Route::post('/gestion/{institucion}/pagos-simulados/{pago}/revision', [PagoSimuladoController::class, 'revisar'])
        ->whereNumber(['institucion', 'pago'])->name('gestion.pagos-simulados.revisar');
    Route::prefix('/gestion/{institucion}')->whereNumber('institucion')->name('gestion.requisitos.')
        ->controller(RequisitoInscripcionController::class)->group(function (): void {
            Route::get('/cursos/{curso}/requisitos', 'configurar')->whereNumber('curso')->name('curso');
            Route::post('/cursos/{curso}/requisitos', 'agregar')->whereNumber('curso')->name('agregar');
            Route::post('/cursos/{curso}/requisitos/{requisito}/alternativas', 'agregarAlternativa')
                ->whereNumber(['curso', 'requisito'])->name('alternativas.agregar');
            Route::post('/cursos/{curso}/requisitos/{requisito}/alternativas/{alternativa}/versiones', 'autorizarRevisiones')
                ->whereNumber(['curso', 'requisito', 'alternativa'])->name('alternativas.versiones');
            Route::get('/evidencias-requisitos', 'revisarListado')->name('evidencias');
            Route::get('/evidencias-requisitos/{evidencia}/archivo', 'descargar')->whereNumber('evidencia')->name('archivo');
            Route::post('/evidencias-requisitos/{evidencia}/revision', 'revisar')->whereNumber('evidencia')->name('revision');
        });
    Route::get('/gestion/{institucion}/reportes', ReportesInstitucionalesController::class)
        ->whereNumber('institucion')->name('gestion.reportes');
    Route::get('/gestion/{institucion}/reportes/inscripciones.csv', [ExportacionReportesController::class, 'inscripciones'])
        ->whereNumber('institucion')->name('gestion.reportes.csv');
    Route::get('/gestion/{institucion}/reportes/ocupacion.json', [ExportacionReportesController::class, 'ocupacion'])
        ->whereNumber('institucion')->name('gestion.reportes.ocupacion');
    Route::get('/gestion', [PanelInstitucionalController::class, 'instituciones'])->name('gestion.instituciones');
    Route::get('/gestion/{institucion}/panel', [PanelInstitucionalController::class, 'mostrar'])
        ->whereNumber('institucion')->middleware('rol:administrador,coordinador')->name('gestion.panel');
    Route::prefix('gestion/{institucion}')->whereNumber('institucion')->middleware(GestionUsuariosMiddleware::class)
        ->controller(GestionUsuariosController::class)->name('gestion.')->group(function (): void {
            Route::get('historial', 'historial')->name('historial');
            Route::get('usuarios', 'index')->name('usuarios.index');
            Route::get('usuarios/crear', 'crear')->name('usuarios.create');
            Route::post('usuarios', 'guardar')->name('usuarios.store');
            Route::get('usuarios/{usuario}', 'mostrar')->whereNumber('usuario')->name('usuarios.show');
            Route::prefix('usuarios/{usuario}/acciones/{accion}')->whereNumber('usuario')
                ->whereIn('accion', array_keys(GestionUsuariosController::ACCIONES))->group(function (): void {
                    Route::get('/', 'confirmar')->name('usuarios.confirmar');
                    Route::post('/', 'operar')->name('usuarios.operar');
                });
        });
    Route::prefix('gestion/{institucion}')->whereNumber('institucion')
        ->middleware(['rol:administrador,coordinador', 'permiso:cursos.gestionar'])
        ->group(function (): void {
            Route::controller(CancelacionInscripcionController::class)->prefix('grupos/{registro}/inscripciones/{inscripcion}/cancelar')
                ->whereNumber(['registro', 'inscripcion'])->middleware('permiso:inscripciones.gestionar')
                ->name('gestion.grupos.inscripciones.cancelar')->group(function (): void {
                    Route::get('/', 'confirmar');
                    Route::post('/', 'guardar')->name('.store');
                });

            Route::post('grupos/{registro}/instructores', [GestionOfertaController::class, 'asignarInstructor'])
                ->whereNumber('registro')->name('gestion.grupos.instructores.store');
            Route::post('grupos/{registro}/instructores/{periodo}/finalizar', [GestionOfertaController::class, 'finalizarInstructor'])
                ->whereNumber(['registro', 'periodo'])->name('gestion.grupos.instructores.finalizar');
            Route::post('grupos/{registro}/instructores/{periodo}/sustituir', [GestionOfertaController::class, 'finalizarInstructor'])
                ->whereNumber(['registro', 'periodo'])->name('gestion.grupos.instructores.sustituir');

            foreach (['categorias', 'cursos', 'ediciones', 'grupos'] as $tipo) {
                Route::get($tipo, [GestionOfertaController::class, 'index'])->defaults('tipo', $tipo)->name('gestion.'.$tipo.'.index');
                Route::get($tipo.'/crear', [GestionOfertaController::class, 'formulario'])->defaults('tipo', $tipo)->name('gestion.'.$tipo.'.create');
                Route::post($tipo, [GestionOfertaController::class, 'guardar'])->defaults('tipo', $tipo)->name('gestion.'.$tipo.'.store');
                Route::get($tipo.'/{registro}/editar', [GestionOfertaController::class, 'formulario'])->whereNumber('registro')->defaults('tipo', $tipo)->name('gestion.'.$tipo.'.edit');
                Route::put($tipo.'/{registro}', [GestionOfertaController::class, 'guardar'])->whereNumber('registro')->defaults('tipo', $tipo)->name('gestion.'.$tipo.'.update');
                Route::post($tipo.'/{registro}/desactivar', [GestionOfertaController::class, 'desactivar'])->whereNumber('registro')->defaults('tipo', $tipo)->name('gestion.'.$tipo.'.deactivate');
                Route::get($tipo.'/{registro}', [GestionOfertaController::class, 'formulario'])->whereNumber('registro')
                    ->defaults('tipo', $tipo)->defaults('solo_lectura', true)->name('gestion.'.$tipo.'.show');
                if ($tipo !== 'categorias') {
                    Route::post($tipo.'/{registro}/publicar', [GestionOfertaController::class, 'publicar'])->whereNumber('registro')->defaults('tipo', $tipo)->name('gestion.'.$tipo.'.publish');
                }
            }
        });
});
