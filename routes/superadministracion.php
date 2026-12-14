<?php

use App\Http\Controllers\AdministracionGlobalController;
use App\Http\Middleware\ReautenticacionGlobalReciente;
use App\Services\AdministracionUsuariosService;
use Illuminate\Support\Facades\Route;

Route::prefix('administracion-global')->name('superadministracion.')
    ->middleware(['auth:web', 'cuenta.activa', 'can:superadministracion.acceder'])
    ->controller(AdministracionGlobalController::class)->group(function (): void {
        Route::post('reautenticar', 'reautenticar')->middleware('throttle:superadministracion-reautenticar')->name('reautenticar');

        Route::middleware(ReautenticacionGlobalReciente::class)->group(function (): void {
            Route::post('cuentas', 'crearCuenta')->name('cuentas.crear');
            Route::patch('cuentas/{usuario}', 'editarCuenta')->whereNumber('usuario')->name('cuentas.editar');
            Route::post('cuentas/{usuario}/activar', 'cambiarEstado')->whereNumber('usuario')->name('cuentas.activar');
            Route::post('cuentas/{usuario}/desactivar', 'cambiarEstado')->whereNumber('usuario')->name('cuentas.desactivar');
            Route::post('instituciones', 'guardarInstitucion')->name('instituciones.crear');
            Route::patch('instituciones/{institucion}', 'guardarInstitucion')->whereNumber('institucion')->name('instituciones.editar');
            Route::post('cuentas/{usuario}/roles/superadministrador', 'cambiarRolGlobal')->whereNumber('usuario')->name('roles.global.asignar');
            Route::delete('cuentas/{usuario}/roles/superadministrador', 'cambiarRolGlobal')->whereNumber('usuario')->name('roles.global.revocar');

            $roles = ['administrador', ...AdministracionUsuariosService::ROLES_GESTIONABLES];
            Route::prefix('instituciones/{institucion}/usuarios/{usuario}/roles/{rol}')
                ->whereNumber(['institucion', 'usuario'])->whereIn('rol', $roles)->name('roles.institucional.')->group(function (): void {
                    Route::post('/', 'cambiarRolInstitucional')->name('asignar');
                    Route::delete('/', 'cambiarRolInstitucional')->name('revocar');
                });
        });
    });
