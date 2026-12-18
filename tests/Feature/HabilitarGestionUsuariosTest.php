<?php

namespace Tests\Feature;

use App\Models\Bitacora;
use App\Models\Inactivo;
use App\Models\Permiso;
use App\Models\User;
use App\Services\AdministracionUsuariosService;
use Illuminate\Auth\Access\AuthorizationException;
use RuntimeException;
use Tests\Support\ServiceTestCase;

class HabilitarGestionUsuariosTest extends ServiceTestCase
{
    private const COMANDO = 'aula-verde:habilitar-gestion-usuarios';

    private const RESPALDO = '¿Confirmas que el respaldo corresponde a esta base y comprobaste su restauración?';

    private const CONFIRMACION = '¿Autorizas conceder usuarios.gestionar exclusivamente al rol Administrador?';

    private string $respaldo;

    protected function setUp(): void
    {
        parent::setUp();
        $this->respaldo = sys_get_temp_dir().'/av-permiso-'.bin2hex(random_bytes(12)).'.sql';
        file_put_contents($this->respaldo, '-- Fixture aislado para verificar el checksum.');
    }

    protected function tearDown(): void
    {
        if (isset($this->respaldo) && is_file($this->respaldo)) {
            unlink($this->respaldo);
        }
        parent::tearDown();
    }

    public function test_concede_solo_al_administrador_y_repetir_conserva_el_catalogo_y_la_bitacora(): void
    {
        $coordinador = $this->userWithRole('coordinador');
        $adminExterno = $this->userWithRole('administrador', $this->otraInstitucion);
        $usuarios = app(AdministracionUsuariosService::class);

        foreach (['Permiso concedido al rol Administrador.', 'El rol Administrador ya tenía el permiso.'] as $mensaje) {
            $this->artisan(self::COMANDO, $this->opciones())->expectsConfirmation(self::RESPALDO, 'yes')
                ->expectsConfirmation(self::CONFIRMACION, 'yes')->expectsOutput($mensaje)->assertSuccessful();
        }

        $permiso = Permiso::where('clave', AdministracionUsuariosService::PERMISO)->sole();
        self::assertSame(['administrador'], $permiso->roles()->pluck('roles.clave')->all());
        self::assertFalse($coordinador->permisosEnInstitucion($this->institucion->id)->whereKey($permiso->id)->exists());
        self::assertSame($this->admin->id, $usuarios->autorizar($this->admin, $this->institucion->id)->id);
        self::assertSame($adminExterno->id, $usuarios->autorizar($adminExterno, $this->otraInstitucion->id)->id);
        $this->rejects(fn () => $usuarios->autorizar($adminExterno, $this->institucion->id), AuthorizationException::class);
        $auditoria = Bitacora::sole();
        self::assertSame('permisos.habilitar_gestion_usuarios', $auditoria->accion);
        self::assertNull($auditoria->usuario_id);
        self::assertSame($this->institucion->id, $auditoria->institucion_id);
        self::assertSame($this->admin->id, $auditoria->detalles_json['administrador_referencia_id']);
        $this->assertDatabaseCount('usuario_rol', 4);
    }

    public function test_rechaza_destino_incorrecto_ejecucion_no_interactiva_y_denegacion_de_confirmacion(): void
    {
        foreach ([['--base' => 'otra'], ['--autorizar-pruebas' => false], ['--no-interaction' => true], ['--sha256' => str_repeat('0', 64)]] as $cambios) {
            $this->artisan(self::COMANDO, $this->opciones($cambios))->assertFailed();
        }
        $this->artisan(self::COMANDO, $this->opciones())->expectsConfirmation(self::RESPALDO, 'no')->assertFailed();
        $this->artisan(self::COMANDO, $this->opciones())->expectsConfirmation(self::RESPALDO, 'yes')
            ->expectsConfirmation(self::CONFIRMACION, 'no')->assertFailed();
        $this->assertDatabaseMissing('permisos', ['clave' => AdministracionUsuariosService::PERMISO]);
        $this->assertDatabaseCount('bitacora', 0);
    }

    public function test_rechaza_operador_de_otra_institucion_o_con_una_asignacion_suspendida(): void
    {
        $this->artisan(self::COMANDO, $this->opciones(['--institucion' => $this->otraInstitucion->id]))->assertFailed();
        $coordinador = $this->userWithRole('coordinador');
        $this->artisan(self::COMANDO, $this->opciones(['--usuario' => $coordinador->id]))->assertFailed();
        $recepcion = User::factory()->create(['estado_cuenta' => 'activa']);
        $historico = $this->recepcionHistorica($recepcion);
        $this->artisan(self::COMANDO, $this->opciones(['--usuario' => $recepcion->id]))->assertFailed();
        $this->assertModelExists($historico);
        $this->record(Inactivo::class, ['entidad' => Inactivo::ACCESO_INSTITUCIONAL, 'institucion_id' => $this->institucion->id,
            'registro_id' => $this->admin->id, 'desactivado_por' => $this->participante->user_id, 'motivo' => 'Prueba']);
        $this->artisan(self::COMANDO, $this->opciones())->assertFailed();
        $this->assertDatabaseMissing('permisos', ['clave' => AdministracionUsuariosService::PERMISO]);
        $this->assertDatabaseCount('bitacora', 0);
    }

    public function test_si_el_permiso_ya_esta_asociado_a_otro_rol_no_efectua_una_concesion_parcial(): void
    {
        $coordinador = $this->userWithRole('coordinador');
        $this->grant($coordinador, AdministracionUsuariosService::PERMISO, role: 'coordinador');
        $this->artisan(self::COMANDO, $this->opciones())->expectsConfirmation(self::RESPALDO, 'yes')
            ->expectsConfirmation(self::CONFIRMACION, 'yes')->expectsOutputToContain('El permiso figura en otro rol.')->assertFailed();
        self::assertSame(['coordinador'], Permiso::where('clave', AdministracionUsuariosService::PERMISO)->sole()->roles()->pluck('roles.clave')->all());
        $this->assertDatabaseCount('bitacora', 0);
    }

    public function test_fallo_de_bitacora_revierte_permiso_y_asociacion(): void
    {
        Bitacora::creating(fn () => throw new RuntimeException('Fallo simulado'));
        $this->artisan(self::COMANDO, $this->opciones())->expectsConfirmation(self::RESPALDO, 'yes')
            ->expectsConfirmation(self::CONFIRMACION, 'yes')->assertFailed();
        $this->assertDatabaseMissing('permisos', ['clave' => AdministracionUsuariosService::PERMISO]);
        $this->assertDatabaseCount('rol_permiso', 0);
        $this->assertDatabaseCount('bitacora', 0);
    }

    private function opciones(array $cambios = []): array
    {
        return $cambios + [
            '--base' => ':memory:', '--autorizar-pruebas' => true, '--institucion' => $this->institucion->id, '--usuario' => $this->admin->id,
            '--respaldo' => $this->respaldo, '--sha256' => hash_file('sha256', $this->respaldo),
        ];
    }
}
