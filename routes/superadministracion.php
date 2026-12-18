<?php

use App\Http\Controllers\AdministracionGlobalController;
use App\Http\Controllers\PanelGlobalController;
use App\Http\Controllers\ReportesInstitucionalesController;
use App\Http\Controllers\ExportacionReportesController;
use App\Http\Middleware\ReautenticacionGlobalReciente;
use App\Services\AdministracionUsuariosService;
use Illuminate\Support\Facades\Route;

Route::prefix('administracion-global')->name('superadministracion.')
    ->middleware(['auth:web', 'cuenta.activa', 'can:superadministracion.acceder'])
    ->controller(AdministracionGlobalController::class)->group(function (): void {
        $roles = ['administrador', ...AdministracionUsuariosService::ROLES_GESTIONABLES];
        Route::get('/', [PanelGlobalController::class, 'inicio'])->name('inicio');
        Route::get('reportes', ReportesInstitucionalesController::class)->name('reportes');
        Route::get('reportes/inscripciones.csv', [ExportacionReportesController::class, 'inscripciones'])->name('reportes.csv');
        Route::get('reportes/ocupacion.json', [ExportacionReportesController::class, 'ocupacion'])->name('reportes.ocupacion');
        Route::get('cuentas', [PanelGlobalController::class, 'cuentas'])->name('cuentas.index');
        Route::get('cuentas/nueva', [PanelGlobalController::class, 'formularioCuenta'])->name('cuentas.nueva');
        Route::get('cuentas/{usuario}', [PanelGlobalController::class, 'detalleCuenta'])->whereNumber('usuario')->name('cuentas.detalle');
        Route::get('cuentas/{usuario}/editar', [PanelGlobalController::class, 'formularioCuenta'])->whereNumber('usuario')->name('cuentas.formulario');
        Route::get('cuentas/{usuario}/confirmar/{operacion}', [PanelGlobalController::class, 'confirmarCuenta'])
            ->whereNumber('usuario')->whereIn('operacion', ['activar', 'desactivar', 'asignar-global', 'revocar-global', 'reenviar-invitacion'])->name('cuentas.confirmar');
        Route::get('cuentas/{usuario}/asignar-rol', [PanelGlobalController::class, 'prepararRol'])->whereNumber('usuario')->name('roles.preparar');
        Route::get('instituciones', [PanelGlobalController::class, 'instituciones'])->name('instituciones.index');
        Route::get('instituciones/nueva', [PanelGlobalController::class, 'formularioInstitucion'])->name('instituciones.nueva');
        Route::get('instituciones/{institucion}', [PanelGlobalController::class, 'detalleInstitucion'])->whereNumber('institucion')->name('instituciones.detalle');
        Route::get('instituciones/{institucion}/editar', [PanelGlobalController::class, 'formularioInstitucion'])->whereNumber('institucion')->name('instituciones.formulario');
        Route::get('instituciones/{institucion}/usuarios/{usuario}/roles/{rol}/{operacion}', [PanelGlobalController::class, 'confirmarRol'])
            ->whereNumber(['institucion', 'usuario'])->whereIn('rol', $roles)->whereIn('operacion', ['asignar', 'revocar'])->name('roles.institucional.confirmar');
        Route::get('historial', [PanelGlobalController::class, 'historial'])->name('historial');
        Route::post('reautenticar', 'reautenticar')->middleware('throttle:superadministracion-reautenticar')->name('reautenticar');

        Route::middleware(ReautenticacionGlobalReciente::class)->group(function () use ($roles): void {
            Route::post('cuentas', 'crearCuenta')->name('cuentas.crear');
            Route::patch('cuentas/{usuario}', 'editarCuenta')->whereNumber('usuario')->name('cuentas.editar');
            Route::post('cuentas/{usuario}/activar', 'cambiarEstado')->whereNumber('usuario')->name('cuentas.activar');
            Route::post('cuentas/{usuario}/desactivar', 'cambiarEstado')->whereNumber('usuario')->name('cuentas.desactivar');
            Route::post('cuentas/{usuario}/reenviar-invitacion', 'reenviarInvitacion')->whereNumber('usuario')->name('cuentas.reenviar-invitacion');
            Route::post('instituciones', 'guardarInstitucion')->name('instituciones.crear');
            Route::patch('instituciones/{institucion}', 'guardarInstitucion')->whereNumber('institucion')->name('instituciones.editar');
            Route::post('cuentas/{usuario}/roles/superadministrador', 'cambiarRolGlobal')->whereNumber('usuario')->name('roles.global.asignar');
            Route::delete('cuentas/{usuario}/roles/superadministrador', 'cambiarRolGlobal')->whereNumber('usuario')->name('roles.global.revocar');

            Route::prefix('instituciones/{institucion}/usuarios/{usuario}/roles/{rol}')
                ->whereNumber(['institucion', 'usuario'])->whereIn('rol', $roles)->name('roles.institucional.')->group(function (): void {
                    Route::post('/', 'cambiarRolInstitucional')->name('asignar');
                    Route::delete('/', 'cambiarRolInstitucional')->name('revocar');
                });
        });
    });
