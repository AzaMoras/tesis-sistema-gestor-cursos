<?php

namespace Tests\Feature\Services;

use App\Models\Bitacora;
use App\Models\Inactivo;
use App\Models\Instructor;
use App\Models\User;
use App\Models\UsuarioRol;
use App\Services\AdministracionUsuariosService;
use App\Services\GestionOfertaService;
use App\Services\InscripcionService;
use App\Services\Soporte\AutorizacionInstitucional;
use App\Services\Soporte\ReglasOperacion;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Tests\Support\ServiceTestCase;

class AdministracionUsuariosServiceTest extends ServiceTestCase
{
    private AdministracionUsuariosService $usuarios;

    protected function setUp(): void
    {
        parent::setUp();
        config(['invitaciones.enabled' => true]);
        $this->usuarios = app(AdministracionUsuariosService::class);
    }

    public function test_crea_personal_con_roles_predefinidos_y_sin_credenciales_entregadas(): void
    {
        $this->autorizarAdmin();
        $this->role('coordinador');
        $this->role('instructor');
        $coordinador = $this->usuarios->crearPersonal($this->admin, $this->institucion->id, '  Nombre Coordinación ', ' COORDINACION@EXAMPLE.TEST ', 'coordinador');
        $instructor = $this->usuarios->crearPersonal($this->admin, $this->institucion->id, 'Nombre Instructor', 'instructor@example.test', 'instructor', '  Biología  ');

        self::assertSame('Nombre Coordinación', $coordinador->name);
        self::assertSame('coordinacion@example.test', $coordinador->email);
        self::assertSame('pendiente', $coordinador->estado_cuenta);
        self::assertTrue($coordinador->activacion_pendiente);
        self::assertNull($coordinador->email_verified_at);
        self::assertNotSame($coordinador->password, $instructor->password);
        self::assertArrayNotHasKey('password', $coordinador->toArray());
        self::assertNull($coordinador->participante);
        self::assertNull($coordinador->instructor);
        self::assertSame('Biología', $instructor->instructor->especialidad);
        self::assertSame('validado', $instructor->instructor->estado_validacion);
        self::assertSame($this->admin->id, $instructor->instructor->validado_por);
        self::assertNull($instructor->email_verified_at);
        self::assertSame(['coordinador'], $coordinador->rolesEnInstitucion($this->institucion->id)->pluck('clave')->all());
        self::assertFalse($instructor->rolesEnInstitucion($this->otraInstitucion->id)->exists());
        $auditoria = Bitacora::where('entidad', 'users')->where('registro_id', $coordinador->id)->sole();
        self::assertSame('usuarios.crear_personal', $auditoria->accion);
        self::assertSame($this->admin->id, $auditoria->usuario_id);
        self::assertSame(['rol', 'asignacion_id'], array_keys($auditoria->detalles_json));
        $validacion = Bitacora::where('accion', AdministracionUsuariosService::VALIDACION_INSTRUCTOR)->sole();
        self::assertSame('instructores', $validacion->entidad);
        self::assertSame($instructor->instructor->id, $validacion->registro_id);
        self::assertSame($this->admin->id, $validacion->usuario_id);
        self::assertSame($this->institucion->id, $validacion->institucion_id);
        self::assertTrue($validacion->fecha_accion->equalTo(now()));
        self::assertSame('pendiente', $validacion->detalles_json['estado_perfil_anterior']);
        self::assertSame('validado', $validacion->detalles_json['estado_perfil_nuevo']);
        $this->assertDatabaseHas('permisos', ['clave' => AdministracionUsuariosService::PERMISO]);
        $this->assertDatabaseCount('rol_permiso', 1);
    }

    public function test_la_asignacion_valida_su_institucion_y_conserva_la_aprobacion_previa_del_perfil(): void
    {
        $this->autorizarAdmin();
        $this->role('instructor');
        $usuario = $this->participante->usuario;
        $usuario->forceFill(['email_verified_at' => null])->save();
        $perfil = $this->record(Instructor::class, ['user_id' => $usuario->id, 'especialidad' => 'Biología']);
        $this->assign($usuario, 'participante', $this->otraInstitucion);
        $otroAdmin = $this->userWithRole('administrador', $this->otraInstitucion);
        self::assertSame('pendiente', $perfil->fresh()->estado_validacion);

        $asignacion = $this->usuarios->asignarRol($this->admin, $this->institucion->id, $usuario->id, 'instructor');
        $this->usuarios->asignarRol($this->admin, $this->institucion->id, $usuario->id, 'instructor');
        $validaciones = Bitacora::query()->where('accion', AdministracionUsuariosService::VALIDACION_INSTRUCTOR);
        $primera = (clone $validaciones)->sole();
        self::assertSame($asignacion->id, $primera->detalles_json['asignacion_id']);
        self::assertSame($this->institucion->id, $primera->institucion_id);
        self::assertFalse($usuario->rolesEnInstitucion($this->otraInstitucion->id)->where('roles.clave', 'instructor')->exists());
        $this->rejects(fn () => app(AutorizacionInstitucional::class)->exigirGrupoInstructor($usuario, $this->institucion->id, $this->grupo), AuthorizationException::class);
        $this->rejects(fn () => $this->usuarios->asignarRol($this->admin, $this->otraInstitucion->id, $usuario->id, 'instructor'), AuthorizationException::class);

        $historico = $perfil->fresh()->getRawOriginal();
        $this->travel(1)->hour();
        $this->usuarios->asignarRol($otroAdmin, $this->otraInstitucion->id, $usuario->id, 'instructor');
        $segunda = (clone $validaciones)->where('institucion_id', $this->otraInstitucion->id)->sole();
        self::assertSame($otroAdmin->id, $segunda->usuario_id);
        self::assertTrue($segunda->fecha_accion->greaterThan($primera->fecha_accion));
        self::assertSame($historico, $perfil->fresh()->getRawOriginal());
        self::assertSame($primera->getRawOriginal(), $primera->fresh()->getRawOriginal());
        self::assertNull($usuario->fresh()->email_verified_at);
        self::assertFalse($perfil->grupos()->exists());
        self::assertFalse($usuario->permisosEnInstitucion($this->institucion->id)->exists());

        $this->usuarios->revocarRol($this->admin, $this->institucion->id, $usuario->id, 'instructor', 'Cambio de funciones.');
        $this->usuarios->asignarRol($this->admin, $this->institucion->id, $usuario->id, 'instructor');
        self::assertSame(2, $validaciones->count());
    }

    public function test_fallo_al_auditar_validacion_revierte_el_alta_y_la_asignacion_explicita(): void
    {
        $this->autorizarAdmin();
        $this->role('instructor');
        $usuario = $this->participante->usuario;
        $perfil = $this->record(Instructor::class, ['user_id' => $usuario->id, 'especialidad' => 'Biología']);
        Event::listen('eloquent.creating: '.Bitacora::class, static function (Bitacora $evento): void {
            if ($evento->accion === AdministracionUsuariosService::VALIDACION_INSTRUCTOR) {
                throw new RuntimeException('Fallo al auditar la validación.');
            }
        });

        $this->rejects(fn () => $this->usuarios->crearPersonal($this->admin, $this->institucion->id, 'Cuenta', 'no-creada@example.test', 'instructor', 'Historia'), RuntimeException::class);
        $this->rejects(fn () => $this->usuarios->asignarRol($this->admin, $this->institucion->id, $usuario->id, 'instructor'), RuntimeException::class);
        $this->assertDatabaseMissing('users', ['email' => 'no-creada@example.test']);
        $this->assertDatabaseCount('usuario_rol', 2);
        $this->assertDatabaseCount('instructores', 1);
        $this->assertDatabaseCount('bitacora', 0);
        self::assertSame('pendiente', $perfil->fresh()->estado_validacion);
        self::assertNull($perfil->fresh()->validado_por);
    }

    public function test_rechaza_correo_existente_historico_y_cuentas_fuera_de_su_institucion(): void
    {
        $this->autorizarAdmin();
        $externo = $this->userWithRole('coordinador', $this->otraInstitucion);
        $historico = User::factory()->create(['email' => 'Historico@Example.Test']);
        $historico->delete();
        foreach ([$externo->email, ' historico@example.test '] as $correo) {
            $this->rejects(fn () => $this->usuarios->crearPersonal($this->admin, $this->institucion->id, 'Cuenta', $correo, 'coordinador'), ValidationException::class, 'correo');
        }
        $this->rejects(fn () => $this->usuarios->asignarRol($this->admin, $this->institucion->id, $externo->id, 'coordinador'), ModelNotFoundException::class);
        $this->rejects(fn () => $this->usuarios->suspenderAcceso($this->admin, $this->otraInstitucion->id, $externo->id, 'Motivo'), AuthorizationException::class);
        self::assertFalse($externo->rolesEnInstitucion($this->institucion->id)->exists());
        self::assertTrue($externo->rolesEnInstitucion($this->otraInstitucion->id)->exists());
        $this->assertDatabaseCount('bitacora', 0);
    }

    public function test_el_rol_administrador_y_el_permiso_explicito_son_independientes(): void
    {
        $coordinador = $this->userWithRole('coordinador');
        $this->grant($coordinador, AdministracionUsuariosService::PERMISO, role: 'coordinador');
        $this->assign($this->admin, 'coordinador');
        self::assertTrue($this->admin->permisosEnInstitucion($this->institucion->id)
            ->where('clave', AdministracionUsuariosService::PERMISO)->exists());
        foreach ([$this->admin, $coordinador] as $actor) {
            $this->rejects(fn () => $this->usuarios->crearPersonal($actor, $this->institucion->id, 'Cuenta', 'personal@example.test', 'coordinador'), AuthorizationException::class);
        }
        $this->autorizarAdmin();
        $this->admin->fresh()->forceFill(['estado_cuenta' => 'pendiente'])->save();
        $this->rejects(fn () => $this->usuarios->asignarRol($this->admin, $this->institucion->id, $coordinador->id, 'coordinador'), AuthorizationException::class);
        $this->assertDatabaseCount('bitacora', 0);
    }

    public function test_produccion_bloquea_el_alta_incluso_con_recuperacion_y_verificacion_habilitadas(): void
    {
        $this->autorizarAdmin();
        $this->role('coordinador');
        $this->app->detectEnvironment(fn () => 'production');
        config(['invitaciones.enabled' => false, 'recuperacion.enabled' => true, 'auth.verification.enabled' => true]);

        self::assertFalse($this->usuarios->altaPersonalDisponible());
        $this->rejects(fn () => $this->usuarios->crearPersonal($this->admin, $this->institucion->id, 'Personal', 'personal@example.test', 'coordinador'), AuthorizationException::class);
        $this->assertDatabaseMissing('users', ['email' => 'personal@example.test']);
        $this->assertDatabaseCount('bitacora', 0);

        $usuario = $this->participante->usuario;
        $atributos = $usuario->fresh()->getRawOriginal();
        $this->usuarios->asignarRol($this->admin, $this->institucion->id, $usuario->id, 'coordinador');
        self::assertSame($atributos, $usuario->fresh()->getRawOriginal());
    }

    public function test_no_modifica_privilegios_propios_ni_cuentas_o_roles_fuera_del_alcance(): void
    {
        $this->autorizarAdmin();
        $otroAdmin = $this->userWithRole('administrador');
        $this->assign($otroAdmin, 'coordinador');
        $this->rejects(fn () => $this->usuarios->suspenderAcceso($this->admin, $this->institucion->id, $otroAdmin->id, 'Motivo'), AuthorizationException::class);
        $this->rejects(fn () => $this->usuarios->revocarRol($this->admin, $this->institucion->id, $this->admin->id, 'administrador', 'Motivo'), AuthorizationException::class);
        $this->rejects(fn () => $this->usuarios->reactivarAcceso($this->admin, $this->institucion->id, $this->admin->id), AuthorizationException::class);
        foreach (['administrador', 'superadministrador', 'recepcion'] as $clave) {
            $this->role($clave);
            $this->rejects(fn () => $this->usuarios->asignarRol($this->admin, $this->institucion->id, $this->participante->user_id, $clave), ValidationException::class, 'rol');
        }
        foreach (['participante', 'administrador'] as $clave) {
            $this->rejects(fn () => $this->usuarios->crearPersonal($this->admin, $this->institucion->id, 'Cuenta', 'personal@example.test', $clave), ValidationException::class, 'rol');
        }
        $this->rejects(fn () => $this->usuarios->asignarRol($this->admin, $this->institucion->id, $this->participante->user_id, 'instructor'), ValidationException::class, 'rol');
        $this->role('instructor');
        $this->rejects(fn () => $this->usuarios->crearPersonal($this->admin, $this->institucion->id, 'Cuenta', 'personal@example.test', 'instructor'), ValidationException::class, 'especialidad');
        $this->rejects(fn () => $this->usuarios->asignarRol($this->admin, $this->institucion->id, $this->participante->user_id, 'instructor'), ValidationException::class, 'rol');
        $this->assertDatabaseCount('bitacora', 0);
        $this->assertDatabaseCount('inactivos', 0);
    }

    public function test_revocar_y_reasignar_reutiliza_la_asignacion_y_corta_solo_su_permiso(): void
    {
        $this->autorizarAdmin();
        $usuario = $this->participante->usuario;
        $this->grant($usuario, 'cursos.gestionar', $this->otraInstitucion, 'coordinador');
        $asignacion = $this->usuarios->asignarRol($this->admin, $this->institucion->id, $usuario->id, 'coordinador');
        $this->usuarios->asignarRol($this->admin, $this->institucion->id, $usuario->id, 'coordinador');
        $this->usuarios->revocarRol($this->admin, $this->institucion->id, $usuario->id, 'coordinador', ' Cambio de responsabilidades. ');
        $this->usuarios->revocarRol($this->admin, $this->institucion->id, $usuario->id, 'coordinador', 'Segundo intento.');

        self::assertFalse($usuario->permisosEnInstitucion($this->institucion->id)->where('clave', 'cursos.gestionar')->exists());
        self::assertTrue($usuario->permisosEnInstitucion($this->otraInstitucion->id)->where('clave', 'cursos.gestionar')->exists());
        self::assertTrue($usuario->rolesEnInstitucion($this->institucion->id)->where('clave', 'participante')->exists());
        self::assertNotNull($asignacion->fresh());
        $baja = Inactivo::sole();
        self::assertSame(Inactivo::ASIGNACION_DE_ROL, $baja->entidad);
        self::assertSame($asignacion->id, $baja->registro_id);
        self::assertSame('Cambio de responsabilidades.', $baja->motivo);
        self::assertSame(2, Bitacora::count());
        $restaurada = $this->usuarios->asignarRol($this->admin, $this->institucion->id, $usuario->id, 'coordinador');
        self::assertSame($asignacion->id, $restaurada->id);
        self::assertSame($this->admin->id, $baja->fresh()->restaurado_por);
        self::assertNotNull($baja->fresh()->restaurado_en);
        self::assertTrue($usuario->permisosEnInstitucion($this->institucion->id)->where('clave', 'cursos.gestionar')->exists());
        $this->assertDatabaseCount('inactivos', 1);
        $this->assertDatabaseCount('bitacora', 3);
    }

    public function test_suspension_aplica_en_sesion_abierta_y_conserva_otros_roles_y_recuperacion_global(): void
    {
        $this->autorizarAdmin();
        $usuario = $this->userWithRole('coordinador');
        $this->grant($usuario, 'cursos.gestionar', role: 'coordinador');
        $this->assign($usuario, 'coordinador', $this->otraInstitucion);
        $usuario->forceFill(['remember_token' => Str::random(60)])->save();
        $broker = Password::broker('users');
        $token = $broker->createToken($usuario);
        DB::table('sessions')->insert(['id' => 'sesion-de-prueba', 'user_id' => $usuario->id, 'payload' => '', 'last_activity' => 1]);
        $ruta = route('gestion.cursos.index', $this->institucion);
        $rutaAjena = route('gestion.cursos.index', $this->otraInstitucion);
        $this->actingAs($usuario)->get($ruta)->assertOk();
        $this->usuarios->suspenderAcceso($this->admin, $this->institucion->id, $usuario->id, 'Suspensión institucional.');
        $this->usuarios->suspenderAcceso($this->admin, $this->institucion->id, $usuario->id, 'Reintento.');

        $this->get($ruta)->assertForbidden();
        $this->get($rutaAjena)->assertOk();
        $this->assertAuthenticatedAs($usuario);
        self::assertSame('activa', $usuario->fresh()->estado_cuenta);
        self::assertTrue(hash_equals($usuario->getRememberToken(), $usuario->fresh()->getRememberToken()));
        self::assertTrue($broker->tokenExists($usuario->fresh(), $token));
        $this->assertDatabaseHas('sessions', ['id' => 'sesion-de-prueba', 'user_id' => $usuario->id]);
        self::assertSame([$this->otraInstitucion->id], $usuario->instituciones()->pluck('instituciones.id')->all());
        self::assertFalse($this->institucion->usuarios()->whereKey($usuario->id)->exists());
        self::assertSame(2, UsuarioRol::where('user_id', $usuario->id)->count());
        $this->assertDatabaseCount('inactivos', 1);
        $this->assertDatabaseCount('bitacora', 1);

        $this->usuarios->reactivarAcceso($this->admin, $this->institucion->id, $usuario->id);
        $this->usuarios->reactivarAcceso($this->admin, $this->institucion->id, $usuario->id);
        $this->get($ruta)->assertOk();
        self::assertNotNull(Inactivo::sole()->restaurado_en);
        $this->assertDatabaseCount('bitacora', 2);
    }

    public function test_reactivar_acceso_no_repone_roles_revocados_ni_permite_autovincularse(): void
    {
        $this->autorizarAdmin();
        $this->app->instance(ReglasOperacion::class, new ReglasOperacion(
            estados: config('operacion.estados'), apertura: config('operacion.apertura'), cupoNuloIlimitado: false,
        ));
        $this->grupo->forceFill(['estado' => 'abierta'])->save();
        $usuario = $this->participante->usuario;
        $inscripciones = app(InscripcionService::class);
        $alta = fn () => $inscripciones->inscribirGratuita($usuario, $this->grupo->edicion->curso_id, $this->grupo->id);
        $this->usuarios->suspenderAcceso($this->admin, $this->institucion->id, $usuario->id, 'Motivo.');
        $this->rejects($alta, ValidationException::class, 'inscripcion');

        $this->usuarios->revocarRol($this->admin, $this->institucion->id, $usuario->id, 'participante', 'Motivo.');
        $this->usuarios->reactivarAcceso($this->admin, $this->institucion->id, $usuario->id);
        $this->rejects($alta, ValidationException::class, 'inscripcion');
        self::assertFalse($inscripciones->estadoGratuita($this->grupo->fresh(), $usuario)['permitida']);
        $this->rejects(fn () => app(AutorizacionInstitucional::class)->usuario($usuario, $this->institucion->id), AuthorizationException::class);
        $this->assertDatabaseCount('inscripciones', 0);

        $this->usuarios->asignarRol($this->admin, $this->institucion->id, $usuario->id, 'participante');
        self::assertSame('confirmada', $alta()->estado);
        self::assertSame(1, UsuarioRol::where('user_id', $usuario->id)->count());
    }

    public function test_sesion_persistida_relee_roles_y_permisos_y_aisla_suspension_y_reactivacion(): void
    {
        $this->autorizarAdmin();
        $usuario = $this->participant()->usuario;
        $this->grant($usuario, 'cursos.gestionar', role: 'coordinador');
        $this->grant($usuario, 'inscripciones.gestionar', role: 'instructor');
        $this->assign($usuario, 'coordinador', $this->otraInstitucion);
        $this->assign($usuario, 'instructor', $this->otraInstitucion);
        $inscripcion = $this->enrollment();
        $cursos = route('gestion.cursos.index', $this->institucion);
        $gestionExterna = route('gestion.cursos.index', $this->otraInstitucion);
        $cancelacion = route('gestion.grupos.inscripciones.cancelar', [$this->institucion->id, $this->grupo->id, $inscripcion->id]);

        config(['session.driver' => 'database']);
        $this->post('/login', ['email' => $usuario->email, 'password' => 'password'])->assertRedirect(route('cuenta'));
        $sesion = session()->getId();
        $this->withCookie(config('session.cookie'), $sesion);
        Auth::forgetGuards();
        $this->get($cancelacion)->assertOk();
        $atributos = $usuario->fresh()->getRawOriginal();

        $this->usuarios->revocarRol($this->admin, $this->institucion->id, $usuario->id, 'instructor', 'Cambio de funciones.');
        Auth::forgetGuards();
        $this->get($cancelacion)->assertForbidden();
        $this->get($cursos)->assertOk();
        self::assertTrue($usuario->permisosEnInstitucion($this->otraInstitucion->id)->where('clave', 'inscripciones.gestionar')->exists());
        $this->rejects(fn () => app(AutorizacionInstitucional::class)->usuario($usuario, $this->institucion->id, 'inscripciones.gestionar'), AuthorizationException::class);

        $this->usuarios->suspenderAcceso($this->admin, $this->institucion->id, $usuario->id, 'Suspensión temporal.');
        Auth::forgetGuards();
        $this->get($cursos)->assertForbidden();
        $this->get($gestionExterna)->assertOk();
        self::assertSame([$this->otraInstitucion->id], app(GestionOfertaService::class)->institucionesAutorizadas($usuario)->modelKeys());
        self::assertFalse($this->institucion->usuarios()->whereKey($usuario->id)->exists());
        $this->assertDatabaseHas('sessions', ['id' => $sesion, 'user_id' => $usuario->id]);

        $this->usuarios->reactivarAcceso($this->admin, $this->institucion->id, $usuario->id);
        Auth::forgetGuards();
        $this->get($cursos)->assertOk();
        $this->get($cancelacion)->assertForbidden();
        self::assertFalse($usuario->rolesEnInstitucion($this->institucion->id)->where('clave', 'instructor')->exists());
        self::assertTrue($usuario->rolesEnInstitucion($this->otraInstitucion->id)->where('clave', 'instructor')->exists());
        $this->usuarios->revocarRol($this->admin, $this->institucion->id, $usuario->id, 'coordinador', 'Cambio de contexto.');
        Auth::forgetGuards();
        $this->get($cursos)->assertForbidden();
        $this->get($gestionExterna)->assertOk();
        $this->get('/mi-cuenta')->assertOk();
        self::assertSame($atributos, $usuario->fresh()->getRawOriginal());
    }

    public function test_el_fallo_en_bitacora_revierte_tanto_el_alta_como_la_baja(): void
    {
        $this->autorizarAdmin();
        $this->role('instructor');
        Event::listen('eloquent.creating: '.Bitacora::class, fn () => throw new RuntimeException('Fallo de bitácora.'));
        $error = $this->rejects(fn () => $this->usuarios->crearPersonal($this->admin, $this->institucion->id, 'Cuenta', 'docente@example.test', 'instructor', 'Biología'), RuntimeException::class);
        self::assertSame('Fallo de bitácora.', $error->getMessage());
        $this->rejects(fn () => $this->usuarios->suspenderAcceso($this->admin, $this->institucion->id, $this->participante->user_id, 'Motivo.'), RuntimeException::class);
        $this->assertDatabaseMissing('users', ['email' => 'docente@example.test']);
        $this->assertDatabaseCount('instructores', 0);
        $this->assertDatabaseCount('usuario_rol', 2);
        $this->assertDatabaseCount('inactivos', 0);
        $this->assertDatabaseCount('bitacora', 0);
    }

    private function autorizarAdmin(): void
    {
        $this->grant($this->admin, AdministracionUsuariosService::PERMISO);
    }
}
