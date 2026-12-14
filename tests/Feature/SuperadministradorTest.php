<?php

namespace Tests\Feature;

use App\Models\Rol;
use App\Models\User;
use App\Models\UsuarioRol;
use App\Services\SuperadministradoresService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;
use Tests\Support\ServiceTestCase;

final class SuperadministradorTest extends ServiceTestCase
{
    private const COMANDO = 'aula-verde:crear-primer-superadministrador';

    private const DESTINO = ['--base' => ':memory:', '--autorizar-pruebas' => true];

    private function password(): string
    {
        return 'Aa1!'.bin2hex(random_bytes(16));
    }

    private function servicio(): SuperadministradoresService
    {
        return app(SuperadministradoresService::class);
    }

    private function inicializar(): User
    {
        $password = $this->password();

        return $this->servicio()->inicializar('Primera cuenta', 'global@example.test', $password, $password);
    }

    private function rolGlobal(): Rol
    {
        return Rol::query()->where('clave', Rol::SUPERADMINISTRADOR)->sole();
    }

    public function test_consola_crea_y_audita_una_sola_cuenta_global(): void
    {
        $password = $this->password();
        $this->artisan(self::COMANDO, self::DESTINO)
            ->expectsQuestion('Nombre de la primera cuenta', ' Cuenta global ')
            ->expectsQuestion('Correo de la primera cuenta', ' GLOBAL@EXAMPLE.TEST ')
            ->expectsConfirmation('¿Confirmas crear esta cuenta con privilegios globales en la base indicada?', 'yes')
            ->expectsQuestion('Contraseña', $password)
            ->expectsQuestion('Confirma la contraseña', $password)
            ->assertSuccessful();

        $usuario = User::where('email', 'global@example.test')->sole();
        self::assertSame('Cuenta global', $usuario->name);
        self::assertTrue(Hash::check($password, $usuario->password));
        self::assertNull($usuario->email_verified_at);
        self::assertTrue(Gate::forUser($usuario)->allows('superadministracion.acceder'));
        self::assertSame(0, $usuario->asignacionesInstitucionales()->count());
        self::assertSame(0, $usuario->instituciones()->count());
        self::assertNotNull($this->rolGlobal()->inicializado_global_at);
        $this->assertDatabaseHas('bitacora', [
            'accion' => 'superadministracion.inicializar',
            'usuario_id' => null,
            'institucion_id' => null,
            'registro_id' => $usuario->getKey(),
        ]);
        $detalles = DB::table('bitacora')->where('accion', 'superadministracion.inicializar')->value('detalles_json');
        self::assertSame(['rol', 'asignacion_id', 'origen'], array_keys(json_decode($detalles, true, flags: JSON_THROW_ON_ERROR)));
        $this->artisan(self::COMANDO, self::DESTINO)->expectsOutput('La inicialización global ya se completó.')->assertFailed();
        $this->assertDatabaseCount('usuario_rol_global', 1);
    }

    public function test_consola_rechaza_la_ejecucion_no_interactiva_y_la_cancelacion(): void
    {
        $this->artisan(self::COMANDO, self::DESTINO + ['--no-interaction' => true])->assertFailed();
        $this->artisan(self::COMANDO, self::DESTINO)
            ->expectsQuestion('Nombre de la primera cuenta', 'Cuenta global')
            ->expectsQuestion('Correo de la primera cuenta', 'global@example.test')
            ->expectsConfirmation('¿Confirmas crear esta cuenta con privilegios globales en la base indicada?', 'no')
            ->assertFailed();

        self::assertNull($this->rolGlobal()->inicializado_global_at);
        $this->assertDatabaseCount('usuario_rol_global', 0);
    }

    public function test_fallo_de_bitacora_revierte_toda_la_inicializacion(): void
    {
        DB::statement("CREATE TEMP TRIGGER rechazar_inicializacion BEFORE INSERT ON bitacora
            WHEN NEW.accion = 'superadministracion.inicializar' BEGIN SELECT RAISE(ABORT, 'bitacora de prueba'); END");

        $this->rejects(fn () => $this->inicializar(), QueryException::class);

        self::assertNull($this->rolGlobal()->inicializado_global_at);
        $this->assertDatabaseMissing('users', ['email' => 'global@example.test']);
        $this->assertDatabaseCount('usuario_rol_global', 0);
    }

    public function test_la_perdida_de_la_asignacion_no_reabre_la_inicializacion(): void
    {
        $this->inicializar();
        DB::table('usuario_rol_global')->delete(); // Simula una pérdida fuera del flujo autorizado.

        self::assertFalse($this->servicio()->inicializacionDisponible());
        $password = $this->password();
        $this->rejects(fn () => $this->servicio()->inicializar('Otra cuenta', 'otra@example.test', $password, $password), ValidationException::class);
        $this->assertDatabaseMissing('users', ['email' => 'otra@example.test']);
        $migracion = require database_path('migrations/2026_12_14_000001_add_superadministracion_global.php');
        $this->rejects(fn () => $migracion->down(), \RuntimeException::class);
        self::assertNotNull($this->rolGlobal()->inicializado_global_at);
    }

    public function test_alta_inicial_rechaza_claves_invalidas_y_correos_de_cuentas_existentes(): void
    {
        $password = $this->password();
        $this->rejects(fn () => $this->servicio()->inicializar('Otra cuenta', $this->admin->email, $password, $password), ValidationException::class);
        $this->rejects(fn () => $this->servicio()->inicializar('Otra cuenta', 'otra@example.test', $password, $this->password()), ValidationException::class);
        self::assertTrue($this->servicio()->inicializacionDisponible());
        $this->assertDatabaseCount('usuario_rol_global', 0);
    }

    public function test_autorizacion_global_descarta_roles_institucionales_y_asignaciones_revocadas(): void
    {
        $usuario = $this->inicializar();
        $rol = $this->rolGlobal();
        $gate = Gate::forUser($this->admin);
        self::assertFalse($gate->allows('superadministracion.acceder'));
        $asignacion = ['user_id' => $this->admin->id, 'rol_id' => $rol->id, 'institucion_id' => $this->institucion->id];
        $this->rejects(fn () => (new UsuarioRol)->forceFill($asignacion)->save(), ValidationException::class);

        // Incluso una fila institucional preexistente en datos inconsistentes queda excluida.
        DB::table('usuario_rol')->insert($asignacion);
        self::assertFalse($gate->allows('superadministracion.acceder'));
        self::assertFalse($this->admin->roles()->whereKey($rol->id)->exists());

        DB::table('users')->where('id', $usuario->id)->update(['estado_cuenta' => 'inactiva']);
        self::assertFalse(Gate::forUser($usuario)->allows('superadministracion.acceder'));
        DB::table('users')->where('id', $usuario->id)->update(['estado_cuenta' => 'activa']);
        self::assertTrue(Gate::forUser($usuario)->allows('superadministracion.acceder'));

        DB::table('usuario_rol_global')->where('user_id', $usuario->id)->update(['revocado_at' => now()]);
        self::assertFalse(Gate::forUser($usuario)->allows('superadministracion.acceder'));
    }

    public function test_autorregistro_y_administrador_institucional_no_conceden_el_rol_global(): void
    {
        $this->inicializar();
        $this->post('/register', [
            'name' => 'Cuenta participante', 'email' => 'participante-global@example.test',
            'password' => $password = $this->password(), 'password_confirmation' => $password,
            'rol' => Rol::SUPERADMINISTRADOR,
        ])->assertRedirect();
        $participante = User::query()->where('email', 'participante-global@example.test')->sole();
        self::assertFalse(Gate::forUser($participante)->allows('superadministracion.acceder'));

        $this->grant($this->admin, 'usuarios.gestionar');
        $this->actingAs($this->admin)->post(route('gestion.usuarios.operar', [
            $this->institucion->id, $this->participante->user_id, 'asignar',
        ]), ['rol' => Rol::SUPERADMINISTRADOR, 'confirmacion' => '1'])->assertSessionHasErrors('rol');
        $this->assertDatabaseCount('usuario_rol_global', 1);
    }

    public function test_cambio_protegido_rechaza_al_actor_institucional_y_a_la_cuenta_propia(): void
    {
        $usuario = $this->inicializar();
        $cambio = fn () => self::fail('La operación no debe ejecutarse.');
        $this->rejects(fn () => $this->servicio()->protegerCambio($usuario, $usuario->id, 'prueba', $cambio), AuthorizationException::class);
        $this->rejects(fn () => $this->servicio()->protegerCambio($this->admin, $usuario->id, 'prueba', $cambio), AuthorizationException::class);
        $this->assertDatabaseMissing('bitacora', ['accion' => 'superadministracion.prueba']);
    }

    public function test_cambio_protegido_audita_el_resultado_y_revierte_si_se_pierde_el_ultimo_acceso(): void
    {
        $usuario = $this->inicializar();
        $servicio = $this->servicio();
        $servicio->protegerCambio($usuario, $this->admin->id, 'prueba', function (User $objetivo): array {
            $objetivo->name = 'Edición de prueba';
            $objetivo->saveOrFail();

            return ['campo' => 'nombre'];
        });
        $this->assertDatabaseHas('bitacora', [
            'accion' => 'superadministracion.prueba', 'usuario_id' => $usuario->id,
            'institucion_id' => null, 'registro_id' => $this->admin->id,
        ]);
        $this->rejects(fn () => $servicio->protegerCambio($usuario, $this->admin->id, 'prueba_fallida', function (User $objetivo): array {
            // Simula una operación futura cuyo efecto secundario retira todos los accesos.
            DB::table('usuario_rol_global')->update(['revocado_at' => now()]);
            $objetivo->name = 'Edición revertida';
            $objetivo->saveOrFail();

            return [];
        }), ValidationException::class);
        self::assertSame('Edición de prueba', $this->admin->fresh()->name);
        self::assertTrue(Gate::forUser($usuario)->allows('superadministracion.acceder'));
        $this->assertDatabaseMissing('bitacora', ['accion' => 'superadministracion.prueba_fallida']);
    }

    public function test_integridad_limita_duplicados_referencias_invalidas_y_el_borrado_fisico(): void
    {
        $usuario = $this->inicializar();
        $rol = $this->rolGlobal();
        $this->rejects(fn () => DB::table('usuario_rol_global')->insert(['user_id' => $usuario->id, 'rol_id' => $rol->id]), QueryException::class);
        $this->rejects(fn () => DB::table('usuario_rol_global')->insert(['user_id' => 999999, 'rol_id' => $rol->id]), QueryException::class);
        $this->rejects(fn () => $usuario->forceDelete(), QueryException::class);
        $this->assertDatabaseCount('usuario_rol_global', 1);
    }

    public function test_el_actor_no_puede_revocar_su_propio_acceso_como_efecto_secundario(): void
    {
        $actor = $this->inicializar();
        DB::table('usuario_rol_global')->insert(['rol_id' => $this->rolGlobal()->id, 'user_id' => $this->admin->id]);
        $this->rejects(fn () => $this->servicio()->protegerCambio($actor, $this->admin->id, 'prueba', function () use ($actor): array {
            DB::table('usuario_rol_global')->where('user_id', $actor->id)->update(['revocado_at' => now()]);

            return [];
        }), AuthorizationException::class);
        self::assertTrue(Gate::forUser($actor)->allows('superadministracion.acceder'));
        $this->assertDatabaseMissing('bitacora', ['accion' => 'superadministracion.prueba']);
    }
}
