<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $tablaTokens = DB::connection()->getQueryGrammar()->wrapTable(config('auth.passwords.users.table'));
        Schema::create('cuotas_recuperacion', function (Blueprint $table): void {
            $table->string('clave', 64)->primary();
            $table->text('intentos');
            $table->unsignedBigInteger('vence')->nullable()->index();
        });

        if (DB::connection()->getDriverName() === 'sqlite') {
            DB::unprepared("
                CREATE TRIGGER recuperar_usuario_actualizado AFTER UPDATE OF email, estado_cuenta, deleted_at ON users
                WHEN OLD.email IS NOT NEW.email OR OLD.estado_cuenta IS NOT NEW.estado_cuenta
                    OR OLD.deleted_at IS NOT NEW.deleted_at
                BEGIN
                    DELETE FROM {$tablaTokens} WHERE email IN (OLD.email, NEW.email);
                END
            ");
            DB::unprepared("
                CREATE TRIGGER recuperar_usuario_eliminado AFTER DELETE ON users
                BEGIN
                    DELETE FROM {$tablaTokens} WHERE email = OLD.email;
                END
            ");

            return;
        }

        DB::unprepared("
            CREATE TRIGGER recuperar_usuario_actualizado AFTER UPDATE ON users FOR EACH ROW
            BEGIN
                IF NOT (BINARY OLD.email <=> BINARY NEW.email)
                    OR NOT (OLD.estado_cuenta <=> NEW.estado_cuenta)
                    OR NOT (OLD.deleted_at <=> NEW.deleted_at) THEN
                    DELETE FROM {$tablaTokens} WHERE email IN (OLD.email, NEW.email);
                END IF;
            END
        ");
        DB::unprepared("
            CREATE TRIGGER recuperar_usuario_eliminado AFTER DELETE ON users FOR EACH ROW
                DELETE FROM {$tablaTokens} WHERE email = OLD.email
        ");
    }

    public function down(): void
    {
        DB::unprepared('DROP TRIGGER IF EXISTS recuperar_usuario_actualizado');
        DB::unprepared('DROP TRIGGER IF EXISTS recuperar_usuario_eliminado');
        Schema::dropIfExists('cuotas_recuperacion');
    }
};
