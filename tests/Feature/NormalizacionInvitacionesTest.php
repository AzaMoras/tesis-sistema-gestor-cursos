<?php

namespace Tests\Feature;

use App\Models\InvitacionCuenta;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;
use Tests\TestCase;

class NormalizacionInvitacionesTest extends TestCase
{
    private const MIGRACION = 'database/migrations/2026_12_23_000003_normalizar_destinatario_invitaciones.php';

    public function test_normaliza_y_revierte_destinatarios_sin_perder_historial_ni_invalidacion(): void
    {
        $nombre = pathinfo(self::MIGRACION, PATHINFO_FILENAME);
        $anteriores = array_filter(glob(database_path('migrations/*.php')), fn (string $ruta) => basename($ruta, '.php') < $nombre);
        self::assertSame(0, Artisan::call('migrate', ['--path' => array_values($anteriores), '--realpath' => true]));

        $global = User::factory()->create();
        $personal = User::factory()->create();
        $institucion = DB::table('instituciones')->insertGetId(['nombre' => 'Centro', 'slug' => 'centro']);
        $rol = DB::table('roles')->insertGetId(['clave' => 'coordinador', 'nombre' => 'Coordinador']);
        $asignacion = DB::table('usuario_rol')->insertGetId(['user_id' => $personal->id, 'institucion_id' => $institucion, 'rol_id' => $rol]);
        $mismatched = $this->insertar($global->id, $asignacion);
        try {
            Artisan::call('migrate', ['--path' => self::MIGRACION]);
            self::fail('La asignación de otro usuario debe detener la migración antes de cambiar datos.');
        } catch (RuntimeException $error) {
            self::assertStringContainsString('1 destinatarios inconsistentes', $error->getMessage());
        }
        $this->assertDatabaseHas('invitaciones_cuenta', ['id' => $mismatched, 'user_id' => $global->id, 'asignacion_id' => $asignacion]);
        DB::table('invitaciones_cuenta')->where('id', $mismatched)->update(['user_id' => $personal->id]);

        $destinatarios = [$mismatched => $personal->id];
        $vigentes = [];
        $aceptadas = [];
        foreach ([[$global->id, null], [$personal->id, $asignacion]] as [$usuario, $origen]) {
            $vigente = $this->insertar($usuario, $origen);
            $vigentes[] = $vigente;
            $destinatarios[$vigente] = $usuario;
            $aceptada = $this->insertar($usuario, $origen, ['aceptada_at' => now()->subHour()]);
            $aceptadas[] = $aceptada;
            $destinatarios[$aceptada] = $usuario;
            $destinatarios[$this->insertar($usuario, $origen, [
                'emitida_en' => now()->subDay()->timestamp, 'expira_en' => now()->subHours(12)->timestamp,
            ])] = $usuario;
            $destinatarios[$this->insertar($usuario, $origen, ['revocada_at' => now()->subHour()])] = $usuario;
        }
        $historial = $this->historial();

        self::assertSame(0, Artisan::call('migrate', ['--path' => self::MIGRACION]));
        self::assertSame($historial, $this->historial());
        self::assertSame(5, DB::table('invitaciones_cuenta')->whereNotNull('asignacion_id')->whereNull('user_id')->count());
        self::assertSame($destinatarios, InvitacionCuenta::consultaConDestinatario()->orderBy('invitaciones_cuenta.id')
            ->pluck('destinatario_id', 'invitaciones_cuenta.id')->all());
        self::assertSame(3, InvitacionCuenta::all()->filter->disponible()->count());
        $this->rechaza(fn () => $this->insertar(null, null));
        $this->rechaza(fn () => $this->insertar($global->id, $asignacion));
        $this->rechaza(fn () => DB::table('usuario_rol')->where('id', $asignacion)->update(['user_id' => $global->id]));

        $nuevaGlobal = $this->insertar($personal->id, null);
        $nuevaInstitucional = $this->insertar(null, $asignacion);
        $destinatarios[$nuevaGlobal] = $personal->id;
        $destinatarios[$nuevaInstitucional] = $personal->id;
        $cargado = $personal->fresh('ultimaInvitacion');
        self::assertSame($nuevaInstitucional, $cargado->ultimaInvitacion->id);
        self::assertSame(7, $personal->invitaciones()->count());
        self::assertFalse($global->invitaciones()->whereKey($nuevaInstitucional)->exists());

        DB::table('users')->whereIn('id', [$global->id, $personal->id])->update(['estado_cuenta' => 'inactiva']);
        self::assertSame(0, DB::table('invitaciones_cuenta')->whereIn('id', [...$vigentes, $nuevaGlobal, $nuevaInstitucional])->whereNull('revocada_at')->count());
        self::assertSame(0, DB::table('invitaciones_cuenta')->whereIn('id', $aceptadas)->whereNotNull('revocada_at')->count());
        $historial = $this->historial();

        $lote = DB::table('migrations')->where('migration', $nombre)->value('batch');
        self::assertNotNull($lote);
        self::assertSame(0, Artisan::call('migrate:rollback', ['--path' => self::MIGRACION, '--batch' => $lote]));
        $this->assertDatabaseMissing('migrations', ['migration' => $nombre]);
        self::assertSame($historial, $this->historial());
        self::assertSame($destinatarios, DB::table('invitaciones_cuenta')->orderBy('id')->pluck('user_id', 'id')->all());
        self::assertEmpty(DB::select('PRAGMA foreign_key_check'));
        $legada = $this->insertar($personal->id, $asignacion);
        DB::table('users')->where('id', $personal->id)->update(['email' => 'tras-revertir@example.test']);
        self::assertNotNull(DB::table('invitaciones_cuenta')->where('id', $legada)->value('revocada_at'));
    }

    private function insertar(?int $usuario, ?int $asignacion, array $estado = []): int
    {
        return DB::table('invitaciones_cuenta')->insertGetId($estado + [
            'user_id' => $usuario, 'asignacion_id' => $asignacion,
            'token_hash' => hash('sha256', (string) Str::uuid()), 'correo_hash' => hash('sha256', 'cuenta@example.test'),
            'emitida_en' => now()->timestamp, 'expira_en' => now()->addHours(12)->timestamp,
        ]);
    }

    private function historial(): array
    {
        return DB::table('invitaciones_cuenta')->orderBy('id')
            ->get(['id', 'asignacion_id', 'emitida_en', 'expira_en', 'aceptada_at', 'revocada_at', 'enviada_at'])
            ->map(fn (object $invitacion) => (array) $invitacion)->all();
    }

    private function rechaza(callable $operacion): void
    {
        try {
            $operacion();
            self::fail('La base debe rechazar un destinatario inválido o un cambio de origen.');
        } catch (QueryException $error) {
            self::assertStringContainsString('La invitación requiere un destinatario único y conserva su origen.', $error->getMessage());
        }
    }
}
