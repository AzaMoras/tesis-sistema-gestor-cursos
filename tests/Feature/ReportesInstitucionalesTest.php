<?php

namespace Tests\Feature;

use App\Models\Actividad;
use App\Models\Constancia;
use App\Models\Entrega;
use App\Models\Evaluacion;
use App\Models\Grupo;
use App\Models\Inscripcion;
use App\Models\Institucion;
use App\Models\Pago;
use App\Models\Permiso;
use App\Models\Rol;
use App\Models\User;
use App\Models\UsuarioRol;
use App\Services\ReportesInstitucionales;
use App\Services\SuperadministradoresService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Support\InscripcionPublicaTestCase;

final class ReportesInstitucionalesTest extends InscripcionPublicaTestCase
{
    public function test_los_cinco_reportes_coinciden_con_origen_y_conservan_la_privacidad(): void
    {
        $revisor = $this->reportante();
        $confirmada = $this->inscripcion('confirmada');
        $this->inscripcion('pendiente_pago', ['reserva_vence_at' => now()->addHour()]);
        $this->inscripcion('pendiente_pago', ['reserva_vence_at' => now()->subHour()]);
        $this->inscripcion('cancelada');
        $this->grupo->forceFill(['cupo_maximo' => 3])->save();
        foreach (['pendiente' => '12.50', 'verificado' => '35.50'] as $estado => $monto) {
            Pago::forceCreate(['inscripcion_id' => $confirmada->id, 'referencia_interna' => Str::uuid()->toString(),
                'metodo' => 'simulado', 'estado' => $estado, 'monto' => $monto, 'moneda' => 'MXN']);
        }
        $actividad = Actividad::forceCreate(['titulo' => 'Práctica privada',
            'tipo' => 'tarea', 'grupo_id' => $this->grupo->id, 'estado' => 'publicada']);
        $entrega = Entrega::forceCreate(['inscripcion_id' => $confirmada->id, 'actividad_id' => $actividad->id, 'fecha_entrega' => now()]);
        Evaluacion::forceCreate(['entrega_id' => $entrega->id, 'calificacion' => '90', 'fecha_evaluacion' => now()]);
        Constancia::forceCreate(['inscripcion_id' => $confirmada->id, 'folio' => 'SIM-01', 'codigo_verificacion' => 'interno',
            'calificacion_final' => '90', 'porcentaje_asistencia' => 0, 'ruta_pdf' => 'constancia.pdf', 'fecha_emision' => now()]);

        $respuesta = $this->actingAs($revisor)->get($this->ruta())->assertOk()
            ->assertSee($this->curso->titulo)->assertDontSee($this->usuario->email)->assertDontSee('Práctica privada');
        $tablas = $respuesta->viewData('tablas');
        $this->assertSame(4, $tablas['inscripciones']['total']);
        $this->assertSame(2, (int) $tablas['ocupacion']['resultados']->first()->ocupados);
        $this->assertSame(1, (int) $tablas['ocupacion']['resultados']->first()->disponibles);
        $this->assertSame([12.5, 35.5], $tablas['pagos']['resultados']->map(fn ($p) => (float) $p->importe)->all());
        $avance = $tablas['avance']['resultados']->first();
        $this->assertSame([4, 1, 1, 1], array_map('intval', [$avance->participantes, $avance->entregas, $avance->evaluaciones, $avance->constancias]));
        $this->assertSame(1, $tablas['oferta']['total']);
        $filtro = $this->get($this->ruta().'?estado=confirmada&desde=2026-11-19&hasta=2026-11-19')
            ->assertOk()->viewData('tablas');
        $this->assertSame(1, $filtro['inscripciones']['total']);
        $this->assertSame(2, $filtro['ocupacion']['total']);
        $this->get($this->ruta().'?curso=999')->assertOk()->assertSee('No hay registros para los filtros seleccionados');
    }

    public function test_solo_los_grupos_abiertos_muestran_lugares_disponibles(): void
    {
        $this->inscripcion('confirmada');
        $sinCupo = Grupo::forceCreate(['edicion_id' => $this->edicion->id, 'codigo' => 'GR-02', 'cupo_maximo' => null, 'estado' => 'inactiva']);
        $this->actingAs($this->reportante());
        foreach (['abierta' => 1, 'borrador' => 0, 'inactiva' => 0] as $estado => $disponibles) {
            $this->grupo->forceFill(['estado' => $estado])->save();
            $ocupacion = $this->get($this->ruta())->assertOk()->assertSee('data-label="Estado del grupo">'.$estado.'</td>', false)
                ->viewData('tablas')['ocupacion'];
            $filas = $ocupacion['resultados']->keyBy('grupo_id');
            $this->assertSame([1, $disponibles], [(int) $filas[$this->grupo->id]->ocupados, (int) $filas[$this->grupo->id]->disponibles]);
            $this->assertNull($filas[$sinCupo->id]->disponibles);
            $this->assertSame(1, $ocupacion['total']);
            $this->getJson($this->ruta().'/ocupacion.json')->assertOk()
                ->assertJsonPath('datos.0.estado', $estado)->assertJsonPath('datos.0.disponibles', $disponibles)
                ->assertJsonPath('datos.1.disponibles', null)
                ->assertJsonPath('ocupados', 1)->assertJsonPath('disponibles_con_capacidad', $disponibles);
        }
    }

    public function test_el_avance_cuenta_solo_las_entregas_enviadas(): void
    {
        $inscripcion = $this->inscripcion('confirmada');
        foreach (['enviada', 'en_curso', 'vencida'] as $estado) {
            $actividad = Actividad::forceCreate(['titulo' => 'Actividad '.$estado,
                'tipo' => 'tarea', 'grupo_id' => $this->grupo->id, 'estado' => 'publicada']);
            Entrega::forceCreate(['inscripcion_id' => $inscripcion->id, 'actividad_id' => $actividad->id,
                'fecha_entrega' => now(), 'estado' => $estado]);
        }
        $avance = $this->actingAs($this->reportante())->get($this->ruta())->assertOk()->viewData('tablas')['avance'];
        $this->assertSame([1, 1], [$avance['total'], (int) $avance['resultados']->first()->participantes]);
    }

    public function test_las_fechas_incluyen_el_dia_completo_en_utc(): void
    {
        foreach (['2026-11-18 23:59:59', '2026-11-19 00:00:00', '2026-11-19 23:59:59', '2026-11-20 00:00:00'] as $fecha) {
            $this->inscripcion('confirmada', ['created_at' => $fecha]);
        }
        $this->actingAs($this->reportante())->get($this->ruta())->assertSee('en horario UTC');
        foreach (['desde=2026-11-19&hasta=2026-11-19' => 2, 'hasta=2026-11-18' => 1, 'desde=2026-11-20' => 1] as $filtro => $total) {
            $this->assertSame($total, $this->get($this->ruta().'?'.$filtro)->assertOk()->viewData('tablas')['inscripciones']['total'], $filtro);
        }
    }

    public function test_la_institucion_y_el_ambito_global_se_autorizan_en_servidor(): void
    {
        $revisor = $this->reportante();
        $otra = Institucion::forceCreate(['slug' => 'otra', 'nombre' => 'Otra institución', 'estado' => 'activa']);
        $this->get($this->ruta())->assertRedirect('/login');
        $this->actingAs($this->usuario)->get($this->ruta())->assertForbidden();
        $this->actingAs($revisor)->get('/gestion/'.$otra->id.'/reportes')->assertForbidden();
        $this->get($this->ruta().'?institucion_filtro='.$otra->id)->assertSessionHasErrors('institucion_filtro');
        $this->get('/administracion-global/reportes')->assertForbidden();
        $super = app(SuperadministradoresService::class)->inicializar(
            'Supervisión de prueba', 'reportes-super@example.test', 'EnsayoPrivado!2026', 'EnsayoPrivado!2026',
        );
        $this->actingAs($super)->get('/administracion-global/reportes')->assertOk()->assertSee($this->curso->titulo);
        $this->get('/administracion-global/reportes?institucion_filtro='.$otra->id)->assertOk()->assertDontSee($this->curso->titulo);
    }

    private function inscripcion(string $estado, array $datos = []): Inscripcion
    {
        $participante = $this->nuevoParticipante()->participante;

        return Inscripcion::forceCreate($datos + ['participante_id' => $participante->id, 'grupo_id' => $this->grupo->id,
            'estado' => $estado, 'precio_acordado' => '0.00']);
    }

    private function reportante(): User
    {
        $actor = User::factory()->create(['estado_cuenta' => 'activa']);
        $rol = Rol::forceCreate(['clave' => 'administrador', 'nombre' => 'Administrador']);
        $permiso = Permiso::where('clave', ReportesInstitucionales::PERMISO)->sole();
        DB::table('rol_permiso')->insert(['rol_id' => $rol->id, 'permiso_id' => $permiso->id]);
        UsuarioRol::forceCreate(['user_id' => $actor->id, 'rol_id' => $rol->id, 'institucion_id' => $this->institucion->id]);

        return $actor;
    }

    private function ruta(): string
    {
        return '/gestion/'.$this->institucion->id.'/reportes';
    }
}
