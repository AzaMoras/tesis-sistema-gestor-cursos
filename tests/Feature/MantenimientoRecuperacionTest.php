<?php

namespace Tests\Feature;

use App\Jobs\EnviarRecuperacion;
use App\Jobs\PrepararRecuperacion;
use App\Services\Soporte\MantenimientoRecuperacion;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

final class MantenimientoRecuperacionTest extends TestCase
{
    use RefreshDatabase;

    public function test_limpia_tokens_cuotas_y_trabajos_vencidos_sin_tocar_las_reservas_ni_otras_colas(): void
    {
        $ahora = now()->timestamp;
        DB::table('password_reset_tokens')->insert([
            ['email' => 'vencido@example.test', 'token' => 'hash-de-prueba', 'created_at' => now()->subMinutes(31)],
            ['email' => 'vigente@example.test', 'token' => 'hash-de-prueba', 'created_at' => now()->subMinute()],
        ]);
        DB::table('cuotas_recuperacion')->insert([
            ['clave' => 'vencida', 'intentos' => '[]', 'vence' => $ahora],
            ['clave' => 'vigente', 'intentos' => '[]', 'vence' => $ahora + 60],
            ['clave' => 'bloqueo', 'intentos' => '[]', 'vence' => null],
        ]);

        $cola = Queue::connection('mail');
        $vencido = $cola->push((new PrepararRecuperacion('fixture@example.test', $ahora))->beforeCommit());
        $vigente = $cola->push((new PrepararRecuperacion('fixture@example.test', $ahora + 120))->beforeCommit());
        $reservado = $cola->push((new EnviarRecuperacion(1, 'fixture@example.test', 'token-fixture', 'codigo-fixture', $ahora - 1))->beforeCommit());
        $tomadoDuranteLimpieza = $cola->push((new PrepararRecuperacion('fixture@example.test', $ahora - 1))->beforeCommit());
        DB::table('jobs')->where('id', $reservado)->update(['reserved_at' => $ahora]);
        $otraCola = $cola->push((new PrepararRecuperacion('fixture@example.test', $ahora - 1))->beforeCommit(), '', 'otra');
        $pendientes = DB::table('jobs');
        $payload = json_decode((clone $pendientes)->where('id', $vencido)->value('payload'), true, flags: JSON_THROW_ON_ERROR);
        $this->assertSame($ahora, $payload['recuperacion_caduca']);
        $this->assertFalse(str_contains(json_encode($payload), 'fixture@example.test'));
        $anterior = $payload;
        unset($anterior['recuperacion_caduca']);
        $legado = $pendientes->insertGetId(['queue' => 'mail', 'payload' => json_encode($anterior),
            'attempts' => 0, 'available_at' => $ahora, 'created_at' => $ahora - 3600]);

        DB::listen(static function ($consulta) use ($tomadoDuranteLimpieza, $ahora): void {
            if (str_starts_with($consulta->sql, 'select "id", "payload" from "jobs"')) {
                DB::table('jobs')->where('id', $tomadoDuranteLimpieza)->update(['reserved_at' => $ahora]);
            }
        });
        $this->assertSame(0, Artisan::call('recuperacion:limpiar'));

        $this->assertDatabaseMissing('password_reset_tokens', ['email' => 'vencido@example.test']);
        $this->assertDatabaseHas('password_reset_tokens', ['email' => 'vigente@example.test']);
        $this->assertDatabaseMissing('cuotas_recuperacion', ['clave' => 'vencida']);
        $this->assertDatabaseHas('cuotas_recuperacion', ['clave' => 'vigente']);
        $this->assertDatabaseHas('cuotas_recuperacion', ['clave' => 'bloqueo']);
        $this->assertDatabaseMissing('jobs', ['id' => $vencido]);
        foreach ([$vigente, $reservado, $tomadoDuranteLimpieza, $otraCola, $legado] as $id) {
            $this->assertDatabaseHas('jobs', ['id' => $id]);
        }
    }

    public function test_retiene_fallidos_de_otros_modulos_y_respeta_la_retencion_configurada(): void
    {
        $antiguo = $this->fallido(PrepararRecuperacion::class, 8);
        $reciente = $this->fallido(EnviarRecuperacion::class, 6);
        $ajeno = $this->fallido('App\\Jobs\\OtroModulo', 20);
        $otraCola = $this->fallido(PrepararRecuperacion::class, 20, cola: 'otra');
        $otraConexion = $this->fallido(PrepararRecuperacion::class, 20, conexion: 'database');

        $mantenimiento = app(MantenimientoRecuperacion::class);
        $this->assertSame(1, $mantenimiento->limpiar()['fallidos']);
        $this->assertDatabaseMissing('failed_jobs', ['id' => $antiguo]);
        foreach ([$reciente, $ajeno, $otraCola, $otraConexion] as $id) {
            $this->assertDatabaseHas('failed_jobs', ['id' => $id]);
        }

        config(['recuperacion.retencion_fallidos_dias' => 5]);
        $this->assertSame(1, $mantenimiento->limpiar()['fallidos']);
        $this->assertDatabaseMissing('failed_jobs', ['id' => $reciente]);
        $this->assertDatabaseCount('failed_jobs', 3);
    }

    public function test_la_tarea_esta_programada_y_respeta_el_bloqueo_compartido(): void
    {
        $lock = Cache::store('database')->lock('recuperacion:mantenimiento', 900);
        $this->assertTrue($lock->get());
        try {
            $this->assertFalse(app(MantenimientoRecuperacion::class)->limpiar());
        } finally {
            $lock->release();
        }

        $this->assertSame(0, Artisan::call('schedule:list'));
        $agenda = Artisan::output();
        $this->assertStringContainsString('*/15 * * * *', $agenda);
        $this->assertStringContainsString('recuperacion:limpiar', $agenda);
    }

    private function fallido(string $clase, int $dias, string $cola = 'mail', string $conexion = 'mail'): int
    {
        return DB::table('failed_jobs')->insertGetId([
            'uuid' => (string) fake()->uuid(),
            'connection' => $conexion,
            'queue' => $cola,
            'payload' => json_encode(['data' => ['commandName' => $clase, 'command' => 'contenido-opaco']]),
            'exception' => 'Error de prueba',
            'failed_at' => now()->subDays($dias),
        ]);
    }
}
