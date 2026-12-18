<?php

namespace Tests\Feature;

use App\Models\Actividad;
use App\Models\Constancia;
use App\Models\Entrega;
use App\Models\Evaluacion;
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
        $actividad = Actividad::forceCreate(['curso_id' => $this->curso->id, 'titulo' => 'Práctica privada',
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
