<?php

namespace Tests\Feature;

use App\Models\EvidenciaRequisito;
use App\Models\Institucion;
use App\Models\Permiso;
use App\Models\Requisito;
use App\Models\Rol;
use App\Models\User;
use App\Models\UsuarioRol;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\Support\InscripcionPublicaTestCase;

final class RequisitosInscripcionHttpTest extends InscripcionPublicaTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['operacion.requisitos_documentales' => true]);
    }

    public function test_solo_una_evidencia_validada_despues_de_revisar_habilita_la_inscripcion(): void
    {
        Storage::fake('local');
        $admin = $this->personal($this->institucion);
        $requisito = $this->crearRequisito($admin);
        $participante = $this->usuario;
        $entrega = '/cursos/'.$this->curso->id.'/requisitos-de-inscripcion/'.$requisito->id;
        $this->actingAs($participante)->post($this->destino(), ['confirmacion' => '1'])->assertSessionHasErrors('requisitos');
        $this->post($entrega, ['evidencia' => UploadedFile::fake()->create('registro.txt', 1, 'text/plain')])
            ->assertSessionHasErrors('evidencia');
        $this->post($entrega, ['evidencia' => UploadedFile::fake()->create('registro.pdf', 5121, 'application/pdf')])
            ->assertSessionHasErrors('evidencia');

        $this->post($entrega, ['evidencia' => UploadedFile::fake()->create('registro.pdf', 10, 'application/pdf')])->assertRedirect();
        $original = EvidenciaRequisito::sole();
        Storage::disk('local')->assertExists($original->ruta);
        $gestion = '/gestion/'.$this->institucion->id.'/evidencias-requisitos/'.$original->id;
        $this->get($gestion.'/archivo')->assertForbidden();
        $this->get('/storage/'.$original->ruta)->assertForbidden();
        $otroCentro = Institucion::forceCreate(['nombre' => 'Otra institución', 'slug' => 'otra', 'estado' => 'activa']);
        $this->actingAs($this->personal($otroCentro))->get($gestion.'/archivo')->assertForbidden();
        $this->actingAs($admin)->get($gestion.'/archivo')->assertOk()->assertDownload('evidencia-'.$original->id.'.pdf');
        $this->post($gestion.'/revision', ['estado' => 'rechazado', 'motivo' => 'Falta la actividad requerida', 'confirmacion' => '1'])
            ->assertRedirect();

        $this->actingAs($participante)->get('/cursos/'.$this->curso->id.'/requisitos-de-inscripcion')
            ->assertOk()->assertSee('Falta la actividad requerida')->assertDontSee($original->ruta);
        $this->post($entrega, ['evidencia' => UploadedFile::fake()->create('actividad.png', 15, 'image/png')])->assertRedirect();
        $actual = EvidenciaRequisito::where('estado', 'pendiente')->sole();
        Storage::disk('local')->assertExists([$original->ruta, $actual->ruta]);
        $this->assertSame('rechazado', $original->fresh()->estado);
        $this->post($this->destino(), ['confirmacion' => '1'])->assertSessionHasErrors('requisitos');

        $this->actingAs($admin)->post('/gestion/'.$this->institucion->id.'/evidencias-requisitos/'.$actual->id.'/revision',
            ['estado' => 'validado', 'motivo' => 'Cumple el requisito académico', 'confirmacion' => '1'])->assertRedirect();
        $this->actingAs($participante)->post($this->destino(), ['confirmacion' => '1'])->assertRedirect('/mis-cursos');
        $this->assertDatabaseCount('evidencias_requisito', 2);
        $this->assertDatabaseHas('participante_requisito', ['estado' => 'validado', 'ruta_evidencia' => $actual->ruta, 'revisado_por' => $admin->id]);
        $this->assertDatabaseHas('bitacora', ['accion' => 'requisitos.revisar_evidencia', 'registro_id' => $actual->id]);
    }

    public function test_los_requisitos_de_un_curso_con_historial_quedan_protegidos(): void
    {
        $admin = $this->personal($this->institucion);
        $this->actingAs($this->usuario)->post($this->destino(), ['confirmacion' => '1'])->assertRedirect('/mis-cursos');
        $this->actingAs($admin)->post($this->configuracion(), $this->datosRequisito())->assertSessionHasErrors('requisito');
        $this->assertDatabaseCount('requisitos', 0);
    }

    private function crearRequisito(User $admin): Requisito
    {
        $this->actingAs($admin)->post($this->configuracion(), $this->datosRequisito())->assertRedirect()->assertSessionHasNoErrors();

        return Requisito::sole();
    }

    private function configuracion(): string
    {
        return '/gestion/'.$this->institucion->id.'/cursos/'.$this->curso->id.'/requisitos';
    }

    private function datosRequisito(): array
    {
        return ['nombre' => 'Ejercicio de conocimientos previos', 'descripcion' => 'Adjunta la resolución del ejercicio.',
            'requiere_documento' => '1', 'obligatorio' => '1'];
    }

    private function personal(Institucion $institucion): User
    {
        $usuario = User::factory()->create(['estado_cuenta' => 'activa']);
        $rol = Rol::where('clave', 'administrador')->first();
        if (! $rol) {
            $rol = Rol::forceCreate(['clave' => 'administrador', 'nombre' => 'Administrador']);
            foreach (['cursos.gestionar', 'requisitos.revisar'] as $clave) {
                $permiso = Permiso::where('clave', $clave)->first()
                    ?? Permiso::forceCreate(['clave' => $clave, 'descripcion' => 'Permiso de ensayo']);
                DB::table('rol_permiso')->insert(['rol_id' => $rol->id, 'permiso_id' => $permiso->id]);
            }
        }
        UsuarioRol::forceCreate(['user_id' => $usuario->id, 'rol_id' => $rol->id, 'institucion_id' => $institucion->id]);

        return $usuario;
    }
}
