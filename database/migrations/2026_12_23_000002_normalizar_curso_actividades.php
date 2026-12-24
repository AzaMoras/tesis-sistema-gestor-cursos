<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $this->verificarPertenencia();
        $this->cambiarEsquema(function (): void {
            $this->cursoDirectoNullable(true);
            DB::table('actividades')->whereNotNull('curso_id')
                ->where(fn ($query) => $query->whereNotNull('modulo_id')->orWhereNotNull('grupo_id'))
                ->update(['curso_id' => null]);
            $this->protegerPertenencia();
        });
    }

    public function down(): void
    {
        $this->verificarPertenencia();
        $this->cambiarEsquema(function (): void {
            foreach (['actividades_curso_insert', 'actividades_curso_update', 'modulos_actividad_curso',
                'grupos_actividad_edicion', 'ediciones_actividad_curso'] as $disparador) {
                DB::unprepared('DROP TRIGGER IF EXISTS '.$disparador);
            }

            DB::table('actividades')->whereNull('curso_id')->update([
                'curso_id' => DB::raw('COALESCE(
                    (SELECT m.curso_id FROM modulos_curso m WHERE m.id = actividades.modulo_id),
                    (SELECT e.curso_id FROM grupos g JOIN ediciones e ON e.id = g.edicion_id WHERE g.id = actividades.grupo_id)
                )'),
            ]);
            $this->cursoDirectoNullable(false);
        });
    }

    private function verificarPertenencia(): void
    {
        // Incluye cursos, actividades, módulos, grupos y ediciones dados de baja.
        $discrepancias = DB::table('actividades as a')
            ->leftJoin('cursos as c', 'c.id', '=', 'a.curso_id')
            ->leftJoin('modulos_curso as m', 'm.id', '=', 'a.modulo_id')
            ->leftJoin('grupos as g', 'g.id', '=', 'a.grupo_id')
            ->leftJoin('ediciones as e', 'e.id', '=', 'g.edicion_id')
            ->whereRaw('(a.curso_id IS NULL AND a.modulo_id IS NULL AND a.grupo_id IS NULL)
                OR (a.curso_id IS NOT NULL AND c.id IS NULL)
                OR (a.modulo_id IS NOT NULL AND (m.id IS NULL OR m.curso_id <> a.curso_id))
                OR (a.grupo_id IS NOT NULL AND (e.id IS NULL OR e.curso_id <> a.curso_id))
                OR m.curso_id <> e.curso_id')
            ->count();

        if ($discrepancias !== 0) {
            throw new RuntimeException("Normalización de actividades detenida: {$discrepancias} registros con pertenencia inconsistente.");
        }
    }

    private function cursoDirectoNullable(bool $nullable): void
    {
        $columna = collect(Schema::getColumns('actividades'))->firstWhere('name', 'curso_id');
        if ($columna['nullable'] === $nullable) {
            return;
        }

        if (DB::getDriverName() !== 'sqlite') {
            DB::statement('ALTER TABLE actividades MODIFY COLUMN curso_id BIGINT UNSIGNED '.($nullable ? 'NULL' : 'NOT NULL'));

            return;
        }

        Schema::table('actividades', fn (Blueprint $table) => $table->foreignId('curso_id')->nullable($nullable)->change());
    }

    private function cambiarEsquema(Closure $cambio): void
    {
        if (DB::getDriverName() === 'sqlite') {
            Schema::withoutForeignKeyConstraints(fn () => DB::transaction($cambio));

            return;
        }

        $cambio();
    }

    private function protegerPertenencia(): void
    {
        // MariaDB usa lecturas actuales al validar filas vinculadas dentro de una transacción.
        $bloqueo = DB::getDriverName() === 'sqlite' ? '' : ' LOCK IN SHARE MODE';
        $invalida = '(NEW.curso_id IS NULL AND NEW.modulo_id IS NULL AND NEW.grupo_id IS NULL)
            OR (NEW.curso_id IS NOT NULL AND (NEW.modulo_id IS NOT NULL OR NEW.grupo_id IS NOT NULL))
            OR (NEW.grupo_id IS NOT NULL AND NOT EXISTS (
                SELECT 1 FROM grupos g JOIN ediciones e ON e.id = g.edicion_id
                WHERE g.id = NEW.grupo_id AND (NEW.modulo_id IS NULL OR EXISTS (
                    SELECT 1 FROM modulos_curso m WHERE m.id = NEW.modulo_id AND m.curso_id = e.curso_id'.$bloqueo.'
                ))'.$bloqueo.'
            ))';
        $this->proteger('actividades_curso_insert', 'actividades', 'INSERT', $invalida);
        $this->proteger('actividades_curso_update', 'actividades', 'UPDATE', $invalida);

        // Conserva la pertenencia histórica y evita inconsistencias por cambios en los padres.
        $this->proteger('modulos_actividad_curso', 'modulos_curso', 'UPDATE',
            'OLD.curso_id <> NEW.curso_id AND EXISTS (SELECT 1 FROM actividades WHERE modulo_id = OLD.id'.$bloqueo.')');
        $this->proteger('grupos_actividad_edicion', 'grupos', 'UPDATE',
            'OLD.edicion_id <> NEW.edicion_id AND EXISTS (SELECT 1 FROM actividades WHERE grupo_id = OLD.id'.$bloqueo.')');
        $this->proteger('ediciones_actividad_curso', 'ediciones', 'UPDATE',
            'OLD.curso_id <> NEW.curso_id AND EXISTS (
                SELECT 1 FROM grupos g JOIN actividades a ON a.grupo_id = g.id WHERE g.edicion_id = OLD.id'.$bloqueo.'
            )');
    }

    private function proteger(string $nombre, string $tabla, string $evento, string $condicion): void
    {
        $mensaje = 'La pertenencia de la actividad o de su contexto es inconsistente.';
        $inicio = "CREATE TRIGGER IF NOT EXISTS {$nombre} BEFORE {$evento} ON {$tabla} FOR EACH ROW";
        if (DB::getDriverName() === 'sqlite') {
            DB::unprepared("{$inicio} WHEN {$condicion} BEGIN SELECT RAISE(ABORT, '{$mensaje}'); END");

            return;
        }

        DB::unprepared("{$inicio} BEGIN
            IF {$condicion} THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = '{$mensaje}'; END IF;
        END");
    }
};
