<?php

use App\Services\Soporte\MantenimientoRecuperacion;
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
