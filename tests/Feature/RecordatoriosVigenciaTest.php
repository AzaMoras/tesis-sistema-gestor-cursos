<?php

namespace Tests\Feature;

use App\Models\Inscripcion;
use App\Notifications\AvisoAcademico;
use App\Services\RecordatoriosVigenciaService;
use App\Services\VigenciaAccesoService;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Database\Events\TransactionBeginning;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Mail;
use Tests\Support\ServiceTestCase;

final class RecordatoriosVigenciaTest extends ServiceTestCase
{
    private function enviar(): int
    {
        return $this->app->make(RecordatoriosVigenciaService::class)->procesar();
    }

    private function limitada(int $dias = 7): Inscripcion
    {
        return $this->enrollment(['acceso_inicia_at' => now(), 'acceso_vence_at' => now()->addDays($dias)]);
    }

    public function test_ventanas_utc_abiertas_por_abajo_y_cerradas_por_arriba(): void
    {
        $i = $this->limitada(30);
        $vence = $i->acceso_vence_at;
        foreach ([7, 3, 1] as $dias) {
            $inicio = $vence->subDays($dias);
            $this->travelTo($inicio->subSecond());
            self::assertSame(0, $this->enviar());
            $this->travelTo($inicio);
            self::assertSame(1, $this->enviar());
            self::assertSame(0, $this->enviar());
            $this->travelTo($inicio->addDay());
            self::assertSame(0, $this->enviar());
        }
        $avisos = $this->participante->usuario->notifications()->reorder('created_at')->get();
        self::assertCount(3, $avisos);
        foreach ([7, 3, 1] as $n => $dias) {
            self::assertStringContainsString("en $dias día", $avisos[$n]->data['mensaje']);
            self::assertStringContainsString($vence->format('d/m/Y H:i:s').' UTC', $avisos[$n]->data['mensaje']);
        }
    }

    public function test_ultima_oportunidad_dentro_de_cada_ventana_sin_recuperar_avisos_atrasados(): void
    {
        $i = $this->limitada(30);
        foreach ([6, 2, 0] as $dias) {
            $this->travelTo($i->acceso_vence_at->subDays($dias)->subSecond());
            self::assertSame(1, $this->enviar());
        }
        $this->assertDatabaseCount('notifications', 3);
    }

    public function test_comando_programado_avisa_solo_al_titular_y_respeta_lectura_sin_correo(): void
    {
        Mail::fake();
        $i = $this->limitada();
        $evento = collect($this->app->make(Schedule::class)->events())
            ->sole(fn ($evento) => str_contains($evento->command, 'vigencia:recordar'));
        self::assertTrue($evento->withoutOverlapping);
        self::assertSame('*/15 * * * *', $evento->expression);
        $this->artisan('vigencia:recordar')->expectsOutput('Avisos internos de vencimiento creados: 1')->assertSuccessful();
        $titular = $this->participante->usuario;
        $aviso = $titular->notifications()->sole();
        self::assertSame(AvisoAcademico::class, $aviso->type);
        self::assertSame($i->id, $aviso->data['inscripcion']);
        $leer = route('avisos.leer', $aviso->id);
        $this->actingAs($this->participant()->usuario)->get(route('avisos.index'))->assertOk()->assertDontSee($leer);
        $this->post($leer)->assertNotFound();
        self::assertNull($aviso->fresh()->read_at);
        $this->actingAs($titular)->get(route('avisos.index'))->assertOk()->assertSee($aviso->data['mensaje'])
            ->assertSee(route('aula.actividades', $i->id))->assertSee($leer);
        $this->post($leer)->assertRedirect(route('avisos.index'));
        $this->artisan('vigencia:recordar')->expectsOutput('Avisos internos de vencimiento creados: 0')->assertSuccessful();
        self::assertNotNull($aviso->fresh()->read_at);
        $this->assertDatabaseCount('notifications', 1);
        Mail::assertNothingOutgoing();
    }

    public function test_excluye_accesos_sin_vigencia_confirmada_y_cuentas_sin_autorizacion(): void
    {
        foreach ([
            ['acceso_vence_at' => null], ['acceso_inicia_at' => null],
            ['acceso_inicia_at' => now()->addSecond()], ['acceso_vence_at' => now()->subSecond()],
            ['estado' => 'cancelada'], ['fecha_cancelacion' => now()], ['fecha_inscripcion' => now()->addDay()],
        ] as $cambio) {
            $this->enrollment($cambio + ['acceso_inicia_at' => now()->subHour(), 'acceso_vence_at' => now()->addDay()],
                $this->participant());
        }
        $inactivo = $this->participant();
        $inactivo->usuario->forceFill(['estado_cuenta' => 'inactiva'])->save();
        foreach ([$inactivo, $this->participant($this->otraInstitucion)] as $perfil) {
            $this->enrollment(['acceso_inicia_at' => now(), 'acceso_vence_at' => now()->addDay()], $perfil);
        }
        self::assertSame(0, $this->enviar());
        $this->assertDatabaseCount('notifications', 0);
    }

    public function test_prorroga_real_sustituye_el_calendario_sin_alterar_el_historial(): void
    {
        $i = $this->limitada();
        $i->forceFill(['prorroga_gratuita_dias' => 14])->save();
        self::assertSame(1, $this->enviar());
        $nuevo = $this->app->make(VigenciaAccesoService::class)
            ->aplicarProrrogaGratuita($this->participante->usuario, $this->institucion->id, $i->id);
        $this->travelTo($i->acceso_vence_at->subDays(3));
        self::assertSame(0, $this->enviar());
        $this->travelTo($nuevo->acceso_vence_at->subDays(7));
        self::assertSame(1, $this->enviar());
        self::assertSame(0, $this->enviar());
        $this->assertDatabaseCount('notifications', 2);
        $this->assertDatabaseCount('pagos', 0);
    }

    public function test_relee_vencimiento_y_cancelacion_tras_seleccionar_el_lote(): void
    {
        $i = $this->limitada();
        $otra = $this->enrollment(['acceso_inicia_at' => now(), 'acceso_vence_at' => now()->addDay()], $this->participant());
        $pendiente = true;
        Inscripcion::retrieved(function () use (&$pendiente, $i, $otra) {
            if ($pendiente) {
                $pendiente = false;
                Inscripcion::whereKey($i->id)->update(['acceso_vence_at' => now()->addDays(3)]);
                Inscripcion::whereKey($otra->id)->update(['fecha_cancelacion' => now()]);
            }
        });
        self::assertSame(1, $this->enviar());
        $aviso = $this->participante->usuario->notifications()->sole();
        self::assertStringContainsString('en 3 días', $aviso->data['mensaje']);
        self::assertSame(0, $this->enviar());
        $this->assertDatabaseCount('notifications', 1);
    }

    public function test_procesa_dos_lotes_y_distingue_inscripciones_del_mismo_titular_con_igual_vencimiento(): void
    {
        $this->limitada();
        for ($n = 0; $n < 100; $n++) {
            $this->enrollment(['acceso_inicia_at' => now(), 'acceso_vence_at' => now()->addDays(7)],
                group: $this->group());
        }
        self::assertSame(101, $this->enviar());
        self::assertSame(0, $this->enviar());
        $avisos = $this->participante->usuario->notifications()->get();
        self::assertCount(101, $avisos);
        self::assertCount(101, $avisos->pluck('data.inscripcion')->unique());
    }

    public function test_omite_el_aviso_si_otra_ejecucion_lo_creo_despues_del_prefiltro(): void
    {
        $this->limitada();
        // Intercala la segunda pasada antes de la relectura, sin simular bloqueos de MariaDB.
        $pendiente = true;
        Event::listen(TransactionBeginning::class, function () use (&$pendiente) {
            if ($pendiente) {
                $pendiente = false;
                self::assertSame(1, $this->enviar());
            }
        });
        self::assertSame(0, $this->enviar());
        $this->assertDatabaseCount('notifications', 1);
    }

    public function test_prorroga_tardia_cuenta_desde_la_solicitud_y_no_reenvia_el_aviso_anterior(): void
    {
        $i = $this->limitada(1);
        $i->forceFill(['prorroga_gratuita_dias' => 14])->save();
        self::assertSame(1, $this->enviar());
        $this->travel(2)->days();
        self::assertSame(0, $this->enviar());
        $this->app->make(VigenciaAccesoService::class)
            ->aplicarProrrogaGratuita($this->participante->usuario, $this->institucion->id, $i->id);
        $this->travel(6)->days();
        self::assertSame(0, $this->enviar());
        $this->travel(1)->day();
        self::assertSame(1, $this->enviar());
        $this->assertDatabaseCount('notifications', 2);
    }
}
