<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $this->verificarDestinatarios();
        $this->cambiarEsquema(function (): void {
            $this->retirarDisparadores();
            $this->usuarioDirectoNullable(true);
            DB::table('invitaciones_cuenta')->whereNotNull('asignacion_id')->whereNotNull('user_id')->update(['user_id' => null]);
            $this->protegerDestinatarios();
            $this->protegerCambiosDeCuenta(normalizado: true);
        });
    }

    public function down(): void
    {
        $this->verificarDestinatarios();
        $this->cambiarEsquema(function (): void {
            $this->retirarDisparadores();
            DB::table('invitaciones_cuenta')->whereNull('user_id')->update([
                'user_id' => DB::table('usuario_rol')->select('user_id')->whereColumn('usuario_rol.id', 'invitaciones_cuenta.asignacion_id'),
            ]);
            $this->usuarioDirectoNullable(false);
            $this->protegerCambiosDeCuenta(normalizado: false);
        });
    }

    private function verificarDestinatarios(): void
    {
        $discrepancias = DB::table('invitaciones_cuenta as i')
            ->leftJoin('usuario_rol as a', 'a.id', '=', 'i.asignacion_id')
            ->leftJoin('users as u', 'u.id', '=', DB::raw('COALESCE(a.user_id, i.user_id)'))
            ->whereRaw('u.id IS NULL
                OR (i.asignacion_id IS NOT NULL AND (a.id IS NULL OR a.user_id <> i.user_id))')
            ->count();

        if ($discrepancias !== 0) {
            throw new RuntimeException("Normalización de invitaciones detenida: {$discrepancias} destinatarios inconsistentes.");
        }
    }

    private function usuarioDirectoNullable(bool $nullable): void
    {
        $columna = collect(Schema::getColumns('invitaciones_cuenta'))->firstWhere('name', 'user_id');
        if ($columna['nullable'] === $nullable) {
            return;
        }

        if (! $this->sqlite()) {
            DB::statement('ALTER TABLE invitaciones_cuenta MODIFY COLUMN user_id BIGINT UNSIGNED '.($nullable ? 'NULL' : 'NOT NULL'));

            return;
        }

        Schema::table('invitaciones_cuenta', fn (Blueprint $table) => $table->foreignId('user_id')->nullable($nullable)->change());
    }

    private function cambiarEsquema(Closure $cambio): void
    {
        if ($this->sqlite()) {
            Schema::withoutForeignKeyConstraints(fn () => DB::transaction($cambio));

            return;
        }

        $cambio();
    }

    private function protegerDestinatarios(): void
    {
        $ambiguo = '(NEW.user_id IS NULL) = (NEW.asignacion_id IS NULL)';
        $this->rechazar('invitacion_destinatario_insert', 'invitaciones_cuenta', 'INSERT', $ambiguo);
        $cambio = $this->sqlite()
            ? '(OLD.user_id IS NOT NEW.user_id OR OLD.asignacion_id IS NOT NEW.asignacion_id)'
            : 'NOT (OLD.user_id <=> NEW.user_id AND OLD.asignacion_id <=> NEW.asignacion_id)';
        $this->rechazar('invitacion_destinatario_update', 'invitaciones_cuenta', 'UPDATE', $ambiguo.' OR '.$cambio);

        $bloqueo = $this->sqlite() ? '' : ' LOCK IN SHARE MODE';
        $this->rechazar('asignacion_origen_invitacion', 'usuario_rol', 'UPDATE',
            '(OLD.user_id <> NEW.user_id OR OLD.institucion_id <> NEW.institucion_id OR OLD.rol_id <> NEW.rol_id)
            AND EXISTS (SELECT 1 FROM invitaciones_cuenta WHERE asignacion_id = OLD.id'.$bloqueo.')');
    }

    private function rechazar(string $nombre, string $tabla, string $evento, string $condicion): void
    {
        $mensaje = 'La invitación requiere un destinatario único y conserva su origen.';
        $inicio = "CREATE TRIGGER {$nombre} BEFORE {$evento} ON {$tabla} FOR EACH ROW";
        if ($this->sqlite()) {
            DB::unprepared("{$inicio} WHEN {$condicion} BEGIN SELECT RAISE(ABORT, '{$mensaje}'); END");

            return;
        }

        DB::unprepared("{$inicio} BEGIN
            IF {$condicion} THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = '{$mensaje}'; END IF;
        END");
    }

    private function protegerCambiosDeCuenta(bool $normalizado): void
    {
        $actualizar = 'UPDATE invitaciones_cuenta SET revocada_at = CURRENT_TIMESTAMP
            WHERE user_id = OLD.id AND aceptada_at IS NULL AND revocada_at IS NULL;';
        if ($normalizado) {
            $actualizar .= $this->sqlite()
                ? ' UPDATE invitaciones_cuenta SET revocada_at = CURRENT_TIMESTAMP
                    WHERE asignacion_id IN (SELECT id FROM usuario_rol WHERE user_id = OLD.id)
                    AND aceptada_at IS NULL AND revocada_at IS NULL;'
                : ' UPDATE invitaciones_cuenta AS i JOIN usuario_rol AS a ON a.id = i.asignacion_id
                    SET i.revocada_at = CURRENT_TIMESTAMP
                    WHERE a.user_id = OLD.id AND i.aceptada_at IS NULL AND i.revocada_at IS NULL;';
        }
        if ($this->sqlite()) {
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

    private function retirarDisparadores(): void
    {
        foreach (['invitacion_usuario_actualizado', 'invitacion_destinatario_insert',
            'invitacion_destinatario_update', 'asignacion_origen_invitacion'] as $nombre) {
            DB::unprepared('DROP TRIGGER IF EXISTS '.$nombre);
        }
    }

    private function sqlite(): bool
    {
        return DB::getDriverName() === 'sqlite';
    }
};
