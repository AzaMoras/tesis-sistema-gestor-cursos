<?php

use App\Services\Soporte\MantenimientoRecuperacion;
use App\Services\ListaEsperaService;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Artisan::command('recuperacion:limpiar', function (MantenimientoRecuperacion $mantenimiento): void {
    $resultado = $mantenimiento->limpiar();
    if ($resultado === false) {
        $this->info('El mantenimiento de recuperación ya está en curso.');

        return;
    }

    $this->info(sprintf(
        'Limpieza de recuperación completada. Cuotas: %d. Trabajos pendientes: %d. Trabajos fallidos: %d.',
        $resultado['cuotas'], $resultado['pendientes'], $resultado['fallidos'],
    ));
})->purpose('Limpiar los registros vencidos de recuperación');

Schedule::command('recuperacion:limpiar')->everyFifteenMinutes();

Artisan::command('lista-espera:procesar', function (ListaEsperaService $servicio): void {
    $servicio->procesarPendientes();
    $this->info('Se revisaron los vencimientos y los cupos disponibles.');
})->purpose('Vencer ofertas y reasignar cupos según la posición en lista de espera');

Schedule::useCache('database');
Schedule::command('lista-espera:procesar')->everyMinute()->withoutOverlapping()
    ->when(fn () => config('operacion.lista_espera') || config('operacion.pagos_simulados'));
