<?php

namespace Tests\Feature;

use App\Models\Inscripcion;
use App\Models\Institucion;
use App\Models\Permiso;
use App\Models\Rol;
use App\Models\User;
use App\Models\UsuarioRol;
use App\Services\ReportesInstitucionales;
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
