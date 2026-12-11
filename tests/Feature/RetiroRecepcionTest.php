<?php

namespace Tests\Feature;

use App\Models\Bitacora;
use App\Models\Permiso;
use App\Models\Rol;
use App\Models\User;
use App\Models\UsuarioRol;
use App\Services\AdministracionUsuariosService;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;
use Illuminate\Validation\ValidationException;
use Tests\Support\ServiceTestCase;

class RetiroRecepcionTest extends ServiceTestCase
{
    public function test_sesion_de_recepcion_conserva_mi_cuenta_y_pierde_todo_acceso_operativo(): void
    {
        $usuario = User::factory()->create(['estado_cuenta' => 'activa']);
        $historico = $this->recepcionHistorica($usuario);
        foreach (['cursos.gestionar', 'usuarios.gestionar', 'inscripciones.gestionar'] as $clave) {
            $this->permisoHistorico($historico, $clave);
        }

        $this->post('/login', ['email' => $usuario->email, 'password' => 'password'])->assertRedirect('/mi-cuenta');
        Auth::forgetGuards();
        $this->get('/mi-cuenta')->assertOk()->assertDontSee('Panel de gestión');
        $this->get('/gestion')->assertOk()->assertSee('No tienes instituciones con acceso a gestión.');
        $this->get('/_demo-tesis/privado')->assertForbidden();
        $this->get('/_demo-tesis/privado/'.$this->institucion->id)->assertForbidden();
        foreach (['panel', 'usuarios.index', 'historial', 'cursos.index', 'contenido.index'] as $ruta) {
            $this->get(route('gestion.'.$ruta, $this->institucion))->assertForbidden();
        }
        $this->postJson(route('gestion.usuarios.store', $this->institucion), [
            'nombre' => 'Cuenta rechazada', 'correo' => 'rechazada@example.test', 'rol' => 'coordinador', 'confirmacion' => '1',
        ])->assertForbidden();

        self::assertSame([], $usuario->roles()->pluck('roles.clave')->all());
        self::assertFalse($usuario->instituciones()->exists());
        self::assertFalse($usuario->permisosEnInstitucion($this->institucion->id)->exists());
        self::assertFalse($historico->rol->usuariosEnInstitucion($this->institucion->id)->exists());
        $this->assertDatabaseCount('rol_permiso', 3);
        $this->assertModelExists($historico);
    }

    public function test_roles_mixtos_conservan_su_acceso_y_no_heredan_permisos_de_recepcion(): void
    {
        Route::get('/_test/recepcion/{institucion}', fn () => response('Autorizado'))
            ->middleware(['web', 'auth:web', 'cuenta.activa', 'rol:recepcion']);
        Route::get('/_test/permiso-historico/{institucion}', fn () => response('Autorizado'))
            ->middleware(['web', 'auth:web', 'cuenta.activa', 'permiso:inscripciones.gestionar']);

        $coordinador = $this->userWithRole('coordinador');
        $historico = $this->recepcionHistorica($coordinador);
        $this->recepcionHistorica($coordinador, $this->otraInstitucion);
        $this->permisoHistorico($historico, 'cursos.gestionar');
        $this->permisoHistorico($historico, 'inscripciones.gestionar');

        $this->actingAs($coordinador)->get('/_demo-tesis/privado')->assertOk();
        $this->get('/_demo-tesis/privado/'.$this->otraInstitucion->id)->assertForbidden();
        $this->get('/_test/recepcion/'.$this->institucion->id)->assertForbidden();
        $this->get('/_test/permiso-historico/'.$this->institucion->id)->assertForbidden();
        $this->get(route('gestion.contenido.index', $this->institucion))->assertForbidden();

        $this->grant($coordinador, 'cursos.gestionar', role: 'coordinador');
        $this->get(route('gestion.panel', $this->institucion))->assertOk()->assertSee('Panel académico')->assertDontSee('Inscripciones por grupo');
        $this->get(route('gestion.contenido.index', $this->institucion))->assertOk();
        $this->get(route('gestion.usuarios.index', $this->institucion))->assertForbidden();
        self::assertSame(['coordinador'], $coordinador->roles()->pluck('roles.clave')->all());
    }

    public function test_administracion_conserva_historial_y_reactivacion_respeta_el_retiro(): void
    {
        $this->grant($this->admin, AdministracionUsuariosService::PERMISO);
        $solamenteRecepcion = User::factory()->create(['estado_cuenta' => 'activa']);
        $this->recepcionHistorica($solamenteRecepcion);
        $mixto = $this->participante->usuario;
        $historico = $this->recepcionHistorica($mixto);
        $bitacora = $this->record(Bitacora::class, [
            'institucion_id' => $this->institucion->id, 'usuario_id' => $this->admin->id,
            'accion' => 'usuarios.rol_asignar', 'entidad' => 'usuario_rol', 'registro_id' => $historico->id,
            'detalles_json' => ['usuario_id' => $mixto->id, 'rol' => Rol::RECEPCION_RETIRADA], 'fecha_accion' => now(),
        ])->fresh();
        $formulario = fn (string $accion) => route('gestion.usuarios.confirmar', [$this->institucion, $mixto, $accion]);
        $this->actingAs($this->admin)->get(route('gestion.usuarios.index', $this->institucion).'?acceso=sin_roles_vigentes')
            ->assertOk()->assertSee($solamenteRecepcion->email)->assertDontSee($mixto->email)->assertSee('Recepción (retirado)')
            ->assertDontSee('value="recepcion"', false);
        $this->get(route('gestion.usuarios.show', [$this->institucion, $solamenteRecepcion]))->assertOk()
            ->assertSee('Sin roles vigentes')->assertSee('Retirado')->assertDontSee('Suspender acceso');
        $this->get(route('gestion.historial', $this->institucion))->assertOk()->assertSee('Recepción')->assertSee('Asignación de rol');
        $this->get($formulario('revocar'))->assertOk()->assertSee('value="participante"', false)
            ->assertDontSee('value="recepcion"', false);

        $this->postJson(route('gestion.usuarios.store', $this->institucion), [
            'nombre' => 'Alta rechazada', 'correo' => 'alta-rechazada@example.test', 'rol' => 'recepcion', 'confirmacion' => '1',
        ])->assertUnprocessable()->assertJsonValidationErrors('rol');
        foreach (['asignar', 'revocar'] as $accion) {
            $datos = ['rol' => Rol::RECEPCION_RETIRADA, 'confirmacion' => '1'];
            if ($accion === 'revocar') {
                $datos['motivo'] = 'Se conserva el histórico.';
            }
            $this->postJson($formulario($accion), $datos)->assertUnprocessable()->assertJsonValidationErrors('rol');
        }
        $this->post($formulario('suspender'), ['confirmacion' => '1', 'motivo' => 'Pausa institucional.'])->assertRedirect();
        $this->post($formulario('reactivar'), ['confirmacion' => '1'])->assertRedirect();
        self::assertSame(['participante'], $mixto->rolesEnInstitucion($this->institucion->id)->pluck('roles.clave')->all());
        $this->actingAs($mixto)->get('/_demo-tesis/estudiante/'.$this->institucion->id)->assertOk();
        self::assertSame($historico->getRawOriginal(), $historico->fresh()->getRawOriginal());
        self::assertSame($bitacora->getRawOriginal(), $bitacora->fresh()->getRawOriginal());
        $this->assertDatabaseCount('usuario_rol', 4);
    }

    public function test_eloquent_rechaza_crear_asignaciones_de_recepcion_o_reutilizar_las_historicas(): void
    {
        $usuario = $this->participante->usuario;
        $rol = $this->role(Rol::RECEPCION_RETIRADA);
        $this->rejects(fn () => $usuario->rolesEnInstitucion($this->institucion->id)->attach($rol->id), ValidationException::class, 'rol');
        $this->rejects(fn () => $this->record(UsuarioRol::class, [
            'user_id' => $usuario->id, 'institucion_id' => $this->institucion->id, 'rol_id' => $rol->id,
        ]), ValidationException::class, 'rol');
        $historico = $this->recepcionHistorica($usuario);
        $this->rejects(fn () => $historico->forceFill(['rol_id' => $this->role('coordinador')->id])->save(), ValidationException::class, 'rol');
        $this->assertDatabaseCount('usuario_rol', 3);
        self::assertSame($rol->id, $historico->fresh()->rol_id);
    }

    private function permisoHistorico(UsuarioRol $asignacion, string $clave): void
    {
        $permiso = $this->record(Permiso::class, ['clave' => $clave]);
        $asignacion->rol->permisos()->attach($permiso->id);
    }
}
