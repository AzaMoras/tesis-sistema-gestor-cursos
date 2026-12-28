<?php

namespace Tests\Feature;

use App\Models\Grupo;
use App\Models\Inscripcion;
use App\Models\Institucion;
use App\Models\Permiso;
use App\Models\Rol;
use App\Models\User;
use App\Models\UsuarioRol;
use App\Services\ReportesInstitucionales;
use App\Services\SuperadministradoresService;
use Illuminate\Support\Facades\DB;
use Tests\Support\InscripcionPublicaTestCase;

final class ExportacionReportesTest extends InscripcionPublicaTestCase
{
    public function test_el_csv_aplica_filtros_y_neutraliza_las_formulas(): void
    {
        $this->curso->forceFill(['titulo' => ' =1+1'])->save();
        $this->grupo->forceFill(['codigo' => '@grupo'])->save();
        $this->inscripcion('confirmada', $this->usuario);
        $this->inscripcion('cancelada', $this->nuevoParticipante());
        $ruta = '/gestion/'.$this->institucion->id.'/reportes/inscripciones.csv';
        $this->get($ruta)->assertRedirect('/login');
        $this->actingAs($this->usuario)->get($ruta)->assertForbidden();
        $descarga = $this->actingAs($this->reportante())->get($ruta.'?estado=confirmada')->assertOk()->assertDownload('inscripciones.csv');
        $csv = $descarga->streamedContent();
        $this->assertStringContainsString('Curso,Grupo,Estado,Inscripciones', $csv);
        $this->assertStringContainsString('"\' =1+1",\'@grupo,confirmada,1', $csv);
        $this->assertStringNotContainsString('cancelada', $csv);
        $this->assertStringNotContainsString($this->usuario->email, $csv);
    }

    public function test_json_y_tablero_muestran_los_mismos_registros_autorizados(): void
    {
        $this->inscripcion('confirmada', $this->usuario);
        $this->inscripcion('pendiente_pago', $this->nuevoParticipante(), ['reserva_vence_at' => now()->subHour()]);
        $actor = $this->reportante();
        $base = '/gestion/'.$this->institucion->id.'/reportes';
        $this->actingAs($actor)->get($base)->assertOk()->assertSee('reportes-ocupacion.js')->assertSee('/reportes/ocupacion.json');
        $this->getJson($base.'/ocupacion.json')->assertOk()->assertJsonCount(1, 'datos')
            ->assertJsonPath('datos.0.ocupados', 1)->assertJsonPath('datos.0.disponibles', 1)
            ->assertJsonPath('ocupados', 1)->assertJsonPath('disponibles_con_capacidad', 1);
        $this->getJson($base.'/ocupacion.json?curso=999')->assertOk()->assertJsonPath('total', 0)->assertJsonCount(0, 'datos');
        $this->getJson($base.'/ocupacion.json?pagina=0')->assertUnprocessable();
        $otra = Institucion::forceCreate(['nombre' => 'Otra', 'slug' => 'otra', 'estado' => 'activa']);
        $this->getJson('/gestion/'.$otra->id.'/reportes/ocupacion.json')->assertForbidden();
        $this->getJson('/administracion-global/reportes/ocupacion.json')->assertForbidden();
    }

    public function test_tablero_csv_y_json_coinciden_con_varias_paginas_y_alcance_global(): void
    {
        $actor = $this->reportante();
        $this->inscripcion('confirmada', $this->usuario);
        $this->inscripcion('cancelada', $this->nuevoParticipante());
        foreach (range(1, 26) as $numero) {
            $grupo = Grupo::forceCreate(['edicion_id' => $this->edicion->id, 'codigo' => 'B-'.$numero, 'cupo_maximo' => 5,
                'estado' => $numero % 2 ? 'abierta' : 'inactiva']);
            if ($numero <= 2) {
                $this->inscripcion('confirmada', $this->nuevoParticipante(), ['grupo_id' => $grupo->id]);
            }
        }
        $otra = Institucion::forceCreate(['nombre' => 'Otra', 'slug' => 'otra', 'estado' => 'activa']);
        $super = app(SuperadministradoresService::class)->inicializar(
            'Supervisión de prueba', 'reportes-super@example.test', 'EnsayoPrivado!2026', 'EnsayoPrivado!2026',
        );
        // Lugares: 1 del grupo inicial y 13 grupos abiertos de 5, con uno ocupado.
        $casos = [
            [$actor, '/gestion/'.$this->institucion->id.'/reportes', '', [4, 3, 65, 27]],
            [$actor, '/gestion/'.$this->institucion->id.'/reportes', 'estado=cancelada', [1, 3, 65, 27]],
            [$super, '/administracion-global/reportes', '', [4, 3, 65, 27]],
            [$super, '/administracion-global/reportes', 'institucion_filtro='.$otra->id, [0, 0, 0, 0]],
        ];
        foreach ($casos as [$usuario, $base, $filtro, [$inscripciones, $ocupados, $disponibles, $grupos]]) {
            $tablas = $this->actingAs($usuario)->get($base.'?'.$filtro)->assertOk()->viewData('tablas');
            $this->assertSame([$inscripciones, $ocupados, $grupos],
                [$tablas['inscripciones']['total'], $tablas['ocupacion']['total'], $tablas['ocupacion']['resultados']->total()]);

            $lineas = explode("\n", trim($this->get($base.'/inscripciones.csv?'.$filtro)->assertOk()->streamedContent()));
            $this->assertSame($inscripciones, array_sum(array_map(fn ($linea) => (int) last(str_getcsv($linea, escape: '')), array_slice($lineas, 1))));

            $json = $this->getJson($base.'/ocupacion.json?'.$filtro)->assertOk()
                ->assertJsonPath('ocupados', $ocupados)->assertJsonPath('disponibles_con_capacidad', $disponibles)->assertJsonPath('total', $grupos);
            $filas = collect($json->json('datos'));
            foreach (range(2, max(2, $json->json('ultima_pagina'))) as $pagina) {
                $filas = $filas->concat($this->getJson($base.'/ocupacion.json?pagina='.$pagina.'&'.$filtro)->assertOk()->json('datos'));
            }
            $this->assertSame([$ocupados, $disponibles, $grupos],
                [$filas->sum('ocupados'), $filas->sum('disponibles'), $filas->unique('grupo_id')->count()]);
        }
    }

    private function inscripcion(string $estado, User $usuario, array $datos = []): Inscripcion
    {
        return Inscripcion::forceCreate($datos + [
            'grupo_id' => $this->grupo->id, 'participante_id' => $usuario->participante->id,
            'estado' => $estado, 'precio_acordado' => '0.00',
        ]);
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
}
