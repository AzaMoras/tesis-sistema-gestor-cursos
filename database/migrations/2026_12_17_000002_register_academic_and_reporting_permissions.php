<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::table('permisos')->insertOrIgnore([
            ['clave' => 'actividades.gestionar', 'descripcion' => 'Gestionar actividades de grupos asignados'],
            ['clave' => 'evaluaciones.calificar', 'descripcion' => 'Revisar y calificar entregas autorizadas'],
            ['clave' => 'constancias.emitir', 'descripcion' => 'Emitir constancias internas autorizadas'],
            ['clave' => 'pagos.verificar', 'descripcion' => 'Revisar pagos simulados'],
            ['clave' => 'requisitos.revisar', 'descripcion' => 'Revisar evidencias de prerrequisitos'],
            ['clave' => 'reportes.consultar', 'descripcion' => 'Consultar los reportes institucionales'],
        ]);
    }

    public function down(): void
    {
        throw new LogicException('La reversión podría eliminar permisos asignados por la institución.');
    }
};
