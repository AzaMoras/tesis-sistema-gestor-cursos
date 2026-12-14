<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const ROL = 'superadministrador';

    public function up(): void
    {
        if (DB::table('roles')->where('clave', self::ROL)->exists()) {
            throw new RuntimeException('Ya existe la clave reservada superadministrador. Revisa su origen antes de migrar.');
        }

        Schema::table('roles', function (Blueprint $table): void {
            $table->timestamp('inicializado_global_at')->nullable();
        });

        Schema::create('usuario_rol_global', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('rol_id')->constrained('roles')->restrictOnDelete();
            $table->foreignId('asignado_por')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('revocado_at')->nullable();
            $table->timestamps();
            $table->unique(['user_id', 'rol_id']);
            $table->index(['rol_id', 'revocado_at']);
        });

        DB::table('roles')->insert([
            'clave' => self::ROL,
            'nombre' => 'Superadministrador',
            'descripcion' => 'Administración global de Aula Verde.',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function down(): void
    {
        $rol = DB::table('roles')->where('clave', self::ROL)->first();
        if ($rol?->inicializado_global_at !== null
            || DB::table('usuario_rol_global')->exists()
            || ($rol && (DB::table('usuario_rol')->where('rol_id', $rol->id)->exists()
                || DB::table('rol_permiso')->where('rol_id', $rol->id)->exists()))) {
            throw new RuntimeException('La superadministración tiene historial o vínculos. Su reversión requiere un procedimiento de recuperación revisado.');
        }

        DB::table('roles')->where('clave', self::ROL)->delete();
        Schema::dropIfExists('usuario_rol_global');
        Schema::table('roles', function (Blueprint $table): void {
            $table->dropColumn('inicializado_global_at');
        });
    }
};
