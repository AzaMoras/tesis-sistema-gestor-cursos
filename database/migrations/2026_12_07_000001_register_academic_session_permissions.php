<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::table('permisos')->insertOrIgnore([
            ['clave' => 'sesiones.gestionar', 'descripcion' => 'Gestionar sesiones propias de grupos asignados'],
            ['clave' => 'asistencias.registrar', 'descripcion' => 'Registrar y corregir asistencia dentro del ámbito académico autorizado'],
        ]);
    }

    public function down(): void
    {
        throw new LogicException('La reversión podría eliminar permisos asignados por la institución.');
    }
};
