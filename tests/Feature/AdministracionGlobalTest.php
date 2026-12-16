<?php

namespace Tests\Feature;

use App\Http\Middleware\ReautenticacionGlobalReciente;
use App\Models\Institucion;
use App\Models\User;
use App\Services\AdministracionGlobalService;
use App\Services\AdministracionUsuariosService;
use App\Services\InicializacionInstitucionalService;
use App\Services\Soporte\RevocacionAcceso;
use App\Services\SuperadministradoresService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Tests\Support\ServiceTestCase;

final class AdministracionGlobalTest extends ServiceTestCase
{
    private const BASE = '/administracion-global';

    private const CONFIRMAR = ['confirmacion' => true];

    private User $global;

    private string $clave;

    protected function setUp(): void
    {
        parent::setUp();
        $this->clave = 'Aa1!'.bin2hex(random_bytes(16));
        $this->global = app(SuperadministradoresService::class)
            ->inicializar('Cuenta global', 'administracion-global@example.test', $this->clave, $this->clave);
    }

    private function confirmar(User $usuario): void
    {
        $this->actingAs($usuario)->withSession([
            RevocacionAcceso::VERSION_SESION => (int) $usuario->version_acceso,
            ReautenticacionGlobalReciente::CLAVE => [
                'usuario' => $usuario->id, 'version' => (int) $usuario->version_acceso, 'fecha' => now()->timestamp,
            ],
        ]);
    }

    public function test_rutas_exigen_autorizacion_reautenticacion_y_confirmacion(): void
    {
        $ruta = self::BASE.'/instituciones';
        $datos = ['nombre' => 'Institución virtual', 'slug' => 'institucion-virtual'];

        $this->postJson($ruta, $datos)->assertUnauthorized();
        $this->actingAs($this->admin)->postJson($ruta, $datos)->assertForbidden();
        $this->postJson(self::BASE.'/reautenticar', ['current_password' => $this->clave])->assertForbidden();
        $this->actingAs($this->global)->postJson($ruta, $datos + self::CONFIRMAR)->assertStatus(423);
        $this->postJson(self::BASE.'/reautenticar', ['current_password' => bin2hex(random_bytes(20))])
            ->assertUnprocessable()->assertJsonValidationErrors('current_password');
        $this->postJson(self::BASE.'/reautenticar', ['current_password' => $this->clave])->assertNoContent();
        $this->postJson($ruta, $datos)->assertUnprocessable()->assertJsonValidationErrors('confirmacion');
        $this->travel(5)->minutes();
        $this->postJson($ruta, $datos + self::CONFIRMAR)->assertStatus(423);
        $this->assertDatabaseMissing('instituciones', ['slug' => 'institucion-virtual']);
    }

    public function test_alta_y_edicion_de_instituciones_y_cuentas_con_bitacora(): void
    {
        config(['invitaciones.enabled' => true, 'recuperacion.enabled' => false]);
        $this->confirmar($this->global);
        $ruta = self::BASE.'/instituciones';
        $datos = ['nombre' => 'Institución virtual', 'slug' => 'institucion-virtual', 'correo_contacto' => 'info@example.test'] + self::CONFIRMAR;
        $institucion = $this->postJson($ruta, $datos)->assertCreated()->json('id');
        $this->postJson($ruta, $datos)->assertUnprocessable()->assertJsonValidationErrors('slug');
        $this->patchJson("$ruta/$institucion", array_replace($datos, ['nombre' => 'Institución actualizada']))->assertNoContent();
        $this->assertDatabaseHas('instituciones', ['id' => $institucion, 'nombre' => 'Institución actualizada']);
        self::assertNull(Institucion::findOrFail($institucion)->sede_id);

        $datos = ['nombre' => 'Cuenta de prueba', 'correo' => ' PERSONA@EXAMPLE.TEST '] + self::CONFIRMAR;
        $ruta = self::BASE.'/cuentas';
        $this->postJson($ruta, $datos + ['estado_cuenta' => 'activa'])->assertUnprocessable()->assertJsonValidationErrors('solicitud');
        $id = $this->postJson($ruta, $datos)->assertCreated()->json('id');
        $this->postJson($ruta, $datos)->assertUnprocessable()->assertJsonValidationErrors('correo');
        $usuario = User::findOrFail($id);
        self::assertSame('pendiente', $usuario->estado_cuenta);
        self::assertTrue($usuario->activacion_pendiente);
        $this->assertDatabaseHas('invitaciones_cuenta', ['user_id' => $id, 'asignacion_id' => null]);
        self::assertNull($usuario->email_verified_at);
        self::assertFalse($usuario->instituciones()->exists());
        $token = Password::broker('users')->createToken($usuario);
        DB::table('users')->where('id', $id)->update(['email_verified_at' => now()]);
        $this->patchJson("$ruta/$id", array_replace($datos, ['correo' => 'editado@example.test']))->assertNoContent();
        $usuario->refresh();
        self::assertSame('editado@example.test', $usuario->email);
        self::assertNull($usuario->email_verified_at);
        self::assertSame(1, $usuario->version_acceso);
        self::assertFalse(Password::broker('users')->tokenExists($usuario, $token));
        $this->assertDatabaseMissing('password_reset_tokens', ['email' => 'persona@example.test']);

        foreach (['institucion_crear', 'institucion_editar', 'cuenta_crear', 'cuenta_editar'] as $accion) {
            $this->assertDatabaseHas('bitacora', ['accion' => 'superadministracion.'.$accion, 'usuario_id' => $this->global->id]);
        }
    }

    public function test_designacion_y_revocacion_institucional_reusan_la_validacion_docente(): void
    {
        $usuario = $this->participant();
        $cuenta = $usuario->usuario;
        $ruta = self::BASE."/instituciones/{$this->otraInstitucion->id}/usuarios/{$cuenta->id}/roles";
        $this->confirmar($this->global);
        $this->postJson("$ruta/administrador", self::CONFIRMAR)->assertNoContent();
        self::assertTrue($cuenta->rolesEnInstitucion($this->otraInstitucion->id)->where('clave', 'administrador')->exists());
        self::assertFalse(Gate::forUser($cuenta)->allows('superadministracion.acceder'));
        $this->deleteJson("$ruta/administrador", self::CONFIRMAR + ['motivo' => 'Cambió la función'])->assertNoContent();
        self::assertFalse($cuenta->rolesEnInstitucion($this->otraInstitucion->id)->where('clave', 'administrador')->exists());
        $this->postJson("$ruta/instructor", self::CONFIRMAR)->assertUnprocessable()->assertJsonValidationErrors('rol');
        $perfil = $cuenta->instructor()->forceCreate(['especialidad' => 'Matemáticas', 'estado_validacion' => 'pendiente']);
        $this->postJson("$ruta/instructor", self::CONFIRMAR)->assertNoContent();
        self::assertSame($this->global->id, $perfil->fresh()->validado_por);
        self::assertSame('validado', $perfil->fresh()->estado_validacion);
        $this->assertDatabaseHas('bitacora', [
            'accion' => AdministracionUsuariosService::VALIDACION_INSTRUCTOR,
            'usuario_id' => $this->global->id, 'institucion_id' => $this->otraInstitucion->id,
        ]);
    }

    public function test_protege_cuenta_propia_y_vias_institucionales_alternativas(): void
    {
        $self = self::BASE."/cuentas/{$this->global->id}";
        $this->confirmar($this->global);
        $this->postJson("$self/desactivar", self::CONFIRMAR + ['motivo' => 'Prueba'])->assertForbidden();
        $this->deleteJson("$self/roles/superadministrador", self::CONFIRMAR + ['motivo' => 'Prueba'])->assertForbidden();
        $this->deleteJson($self, self::CONFIRMAR)->assertStatus(405);
        $this->postJson(self::BASE."/instituciones/{$this->institucion->id}/usuarios/{$this->global->id}/roles/administrador", self::CONFIRMAR)
            ->assertForbidden();

        $cuenta = $this->participante->usuario;
        $ruta = self::BASE."/cuentas/{$cuenta->id}/roles/superadministrador";
        $this->postJson($ruta, self::CONFIRMAR)->assertNoContent();
        self::assertFalse(Gate::forUser($cuenta)->allows('superadministracion.acceder'));
        self::assertTrue(Gate::forUser($cuenta->fresh())->allows('superadministracion.acceder'));
        $this->grant($this->admin, 'usuarios.gestionar');
        $this->actingAs($this->admin)->postJson(route('gestion.usuarios.operar', [
            $this->institucion->id, $cuenta->id, 'suspender',
        ]), self::CONFIRMAR + ['motivo' => 'Prueba'])->assertForbidden();
        $this->rejects(fn () => app(InicializacionInstitucionalService::class)
            ->inicializar($cuenta->id, $cuenta->email, $cuenta->name, str_repeat('0', 64)), ValidationException::class);
        $this->confirmar($this->global);
        $this->deleteJson($ruta, self::CONFIRMAR + ['motivo' => 'Prueba'])->assertNoContent();
        self::assertFalse(Gate::forUser($cuenta)->allows('superadministracion.acceder'));
        self::assertSame(2, $cuenta->fresh()->version_acceso);
        self::assertTrue($cuenta->rolesEnInstitucion($this->institucion->id)->exists());
    }

    public function test_baja_y_reactivacion_invalidan_dos_sesiones_y_credenciales_anteriores(): void
    {
        config(['session.driver' => 'database']);
        $usuario = $this->participante->usuario;
        $clave = 'Aa1!'.bin2hex(random_bytes(16));
        $usuario->password = $clave;
        $usuario->setRememberToken(Str::random(60));
        $usuario->saveOrFail();
        $recuperacion = Password::broker('users')->createToken($usuario);
        $guard = Auth::guard('web');
        $recordatorio = $usuario->id.'|'.$usuario->remember_token.'|'.$guard->hashPasswordForCookie($usuario->password);
        $sesionUno = $this->sesion($usuario, [$guard->getName() => $usuario->id]);
        $sesionDos = $this->sesion($usuario, [$guard->getName() => $usuario->id, RevocacionAcceso::VERSION_SESION => 0]);
        $anterior = $usuario->remember_token;

        $ruta = self::BASE."/cuentas/{$usuario->id}";
        $this->confirmar($this->global);
        $this->postJson("$ruta/desactivar", self::CONFIRMAR + ['motivo' => 'Baja global'])->assertNoContent();
        $usuario->refresh();
        self::assertSame('inactiva', $usuario->estado_cuenta);
        self::assertSame(1, $usuario->version_acceso);
        self::assertNotSame($anterior, $usuario->remember_token);
        $this->assertDatabaseMissing('sessions', ['id' => $sesionUno]);
        $this->assertDatabaseMissing('sessions', ['id' => $sesionDos]);
        self::assertFalse(Password::broker('users')->tokenExists($usuario, $recuperacion));
        $this->postJson("$ruta/activar", self::CONFIRMAR)->assertNoContent();
        self::assertSame(1, $usuario->fresh()->version_acceso);
        self::assertNotNull($usuario->participante);

        // Imita la escritura tardía de otra petición que ya había leído la sesión anterior.
        $tardia = $this->sesion($usuario, [$guard->getName() => $usuario->id, RevocacionAcceso::VERSION_SESION => 0]);
        Auth::forgetGuards();
        $this->withCredentials()->withCookie(config('session.cookie'), $tardia)
            ->getJson('/mi-cuenta')->assertUnauthorized();
        $this->assertDatabaseMissing('sessions', ['id' => $tardia]);
        Auth::forgetGuards();
        $this->withCookie(config('session.cookie'), Str::random(40))->withCookie($guard->getRecallerName(), $recordatorio)
            ->getJson('/mi-cuenta')->assertUnauthorized();
        Auth::forgetGuards();
        $this->post('/login', ['email' => $usuario->email, 'password' => $clave])->assertRedirect('/mi-cuenta')
            ->assertSessionHas(RevocacionAcceso::VERSION_SESION, 1);
    }

    public function test_baja_fallida_revierte_estado_version_sesiones_y_token(): void
    {
        $usuario = $this->participante->usuario;
        config(['session.driver' => 'database']);
        $token = Password::broker('users')->createToken($usuario);
        $sesion = $this->sesion($usuario, []);
        DB::statement("CREATE TEMP TRIGGER rechazar_baja_global BEFORE INSERT ON bitacora
            WHEN NEW.accion = 'superadministracion.cuenta_desactivar' BEGIN SELECT RAISE(ABORT, 'bitacora de prueba'); END");
        $this->rejects(fn () => app(AdministracionGlobalService::class)->cambiarEstado($this->global, $usuario->id, false, 'Prueba'), QueryException::class);
        $usuario->refresh();
        self::assertSame('activa', $usuario->estado_cuenta);
        self::assertSame(0, $usuario->version_acceso);
        self::assertTrue(Password::broker('users')->tokenExists($usuario, $token));
        $this->assertDatabaseHas('sessions', ['id' => $sesion]);
    }

    public function test_peticion_global_autorizada_antes_de_la_baja_no_ejecuta_cambios_tras_reactivar(): void
    {
        $segundo = $this->participante->usuario;
        $servicio = app(AdministracionGlobalService::class);
        $servicio->cambiarRolGlobal($this->global, $segundo->id, true);
        $actorDesdeSesionAnterior = $segundo->fresh();
        $servicio->cambiarEstado($this->global, $segundo->id, false, 'Baja de prueba');
        $servicio->cambiarEstado($this->global, $segundo->id, true);

        $this->rejects(fn () => $servicio->cambiarEstado($actorDesdeSesionAnterior, $this->global->id, false, 'Petición tardía'),
            AuthorizationException::class);
        self::assertTrue(Gate::forUser($segundo->fresh())->allows('superadministracion.acceder'));
        self::assertTrue(Gate::forUser($this->global)->allows('superadministracion.acceder'));
    }

    private function sesion(User $usuario, array $datos): string
    {
        $id = Str::random(40);
        DB::table('sessions')->insert([
            'id' => $id, 'user_id' => $usuario->id,
            'payload' => base64_encode(json_encode($datos, JSON_THROW_ON_ERROR)), 'last_activity' => now()->timestamp,
        ]);

        return $id;
    }
}
