<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->boolean('activacion_pendiente')->default(false);
        });

        Schema::create('invitaciones_cuenta', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('asignacion_id')->nullable()->constrained('usuario_rol')->restrictOnDelete();
            $table->char('token_hash', 64)->unique();
            $table->char('correo_hash', 64);
            $table->unsignedBigInteger('emitida_en');
            $table->unsignedBigInteger('expira_en');
            $table->timestamp('aceptada_at')->nullable();
            $table->timestamp('revocada_at')->nullable();
            $table->timestamp('enviada_at')->nullable();
            $table->index(['user_id', 'id']);
        });

        // Protege también las actualizaciones masivas, incluso si se restablece el valor anterior.
        $actualizar = 'UPDATE invitaciones_cuenta SET revocada_at = CURRENT_TIMESTAMP
            WHERE user_id = OLD.id AND aceptada_at IS NULL AND revocada_at IS NULL;';
        if (DB::connection()->getDriverName() === 'sqlite') {
            DB::unprepared("CREATE TRIGGER invitacion_usuario_actualizado
                AFTER UPDATE OF email, estado_cuenta, activacion_pendiente, deleted_at ON users
                WHEN OLD.email IS NOT NEW.email OR OLD.estado_cuenta IS NOT NEW.estado_cuenta
                    OR OLD.activacion_pendiente IS NOT NEW.activacion_pendiente OR OLD.deleted_at IS NOT NEW.deleted_at
                BEGIN {$actualizar} END");

            return;
        }

        DB::unprepared("CREATE TRIGGER invitacion_usuario_actualizado AFTER UPDATE ON users FOR EACH ROW
            BEGIN
                IF NOT (BINARY OLD.email <=> BINARY NEW.email) OR NOT (OLD.estado_cuenta <=> NEW.estado_cuenta)
                    OR NOT (OLD.activacion_pendiente <=> NEW.activacion_pendiente) OR NOT (OLD.deleted_at <=> NEW.deleted_at) THEN
                    {$actualizar}
                END IF;
            END");
    }

    public function down(): void
    {
        if (DB::table('invitaciones_cuenta')->exists() || DB::table('users')->where('activacion_pendiente', true)->exists()) {
            throw new RuntimeException('La activación tiene historial o cuentas pendientes. Su reversión requiere un procedimiento de recuperación revisado.');
        }

        DB::unprepared('DROP TRIGGER IF EXISTS invitacion_usuario_actualizado');
        Schema::dropIfExists('invitaciones_cuenta');
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn('activacion_pendiente'));
    }
};
