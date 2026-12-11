<?php

use App\Http\Controllers\CancelacionInscripcionController;
use App\Http\Controllers\GestionOfertaController;
use App\Http\Controllers\GestionUsuariosController;
use App\Http\Controllers\PanelInstitucionalController;
use App\Http\Middleware\GestionUsuariosMiddleware;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth:web', 'cuenta.activa'])->group(function (): void {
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

            foreach (['categorias', 'cursos', 'ediciones', 'grupos'] as $tipo) {
                Route::get($tipo, [GestionOfertaController::class, 'index'])->defaults('tipo', $tipo)->name('gestion.'.$tipo.'.index');
                Route::get($tipo.'/crear', [GestionOfertaController::class, 'formulario'])->defaults('tipo', $tipo)->name('gestion.'.$tipo.'.create');
                Route::post($tipo, [GestionOfertaController::class, 'guardar'])->defaults('tipo', $tipo)->name('gestion.'.$tipo.'.store');
                Route::get($tipo.'/{registro}/editar', [GestionOfertaController::class, 'formulario'])->whereNumber('registro')->defaults('tipo', $tipo)->name('gestion.'.$tipo.'.edit');
                Route::put($tipo.'/{registro}', [GestionOfertaController::class, 'guardar'])->whereNumber('registro')->defaults('tipo', $tipo)->name('gestion.'.$tipo.'.update');
                Route::get($tipo.'/{registro}', [GestionOfertaController::class, 'formulario'])->whereNumber('registro')
                    ->defaults('tipo', $tipo)->defaults('solo_lectura', true)->name('gestion.'.$tipo.'.show');
                if ($tipo !== 'categorias') {
                    Route::post($tipo.'/{registro}/publicar', [GestionOfertaController::class, 'publicar'])->whereNumber('registro')->defaults('tipo', $tipo)->name('gestion.'.$tipo.'.publish');
                }
            }
        });
});
