<?php

namespace App\Console\Commands;

use App\Console\Commands\Concerns\VerificaPreparacionLocal;
use App\Models\Institucion;
use App\Models\Permiso;
use App\Models\Rol;
use App\Models\User;
use App\Services\AdministracionUsuariosService;
use App\Services\Soporte\AuditoriaService;
use App\Services\Soporte\AutorizacionInstitucional;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Throwable;

class HabilitarGestionUsuarios extends Command
{
    use VerificaPreparacionLocal;

    protected $signature = 'aula-verde:habilitar-gestion-usuarios
        {--base= : Nombre exacto de la base prevista}
        {--host= : Host TCP configurado y autorizado}
        {--puerto= : Puerto TCP configurado y autorizado}
        {--institucion= : ID de institución activa de referencia}
        {--usuario= : ID de un administrador vigente en esa institución}
        {--respaldo= : Respaldo privado comprobado mediante restauración independiente}
        {--sha256= : SHA-256 del respaldo}
        {--autorizar-pruebas : Solo testing SQLite :memory:}';

    protected $description = 'Concede usuarios.gestionar exclusivamente al rol Administrador existente';

    public function handle(AutorizacionInstitucional $acceso, AuditoriaService $auditoria): int
    {
        if (! $this->input->isInteractive() || $this->output->isQuiet() || $this->output->isSilent()) {
            $this->error('La concesión requiere una ejecución interactiva visible.');

            return self::FAILURE;
        }

        try {
            if (! $this->destino(soloLoopback: false) || ! ($sha = $this->comprobarRespaldo())) {
                return self::FAILURE;
            }
            $usuarioId = filter_var($this->option('usuario'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
            $institucionId = filter_var($this->option('institucion'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
            if ($usuarioId === false || $institucionId === false) {
                $this->error('Indica los identificadores explícitos de la institución y su administrador.');

                return self::FAILURE;
            }
            $usuario = User::query()->findOrFail($usuarioId);
            $acceso->usuario($usuario, $institucionId);
            $acceso->exigirRol($usuario, $institucionId, 'administrador');
            $this->line('Institución de referencia: '.$institucionId.' | Administrador: '.$usuarioId);
            $this->line('La asociación del catálogo aplica al rol Administrador. El acceso se comprueba en cada institución.');
            if (! $this->confirm('¿Confirmas que el respaldo corresponde a esta base y comprobaste su restauración?', false)
                || ! $this->confirm('¿Autorizas conceder usuarios.gestionar exclusivamente al rol Administrador?', false)) {
                return self::FAILURE;
            }

            $concedido = DB::transaction(function () use ($acceso, $auditoria, $usuarioId, $institucionId, $sha): bool {
                Rol::query()->where('clave', Rol::SUPERADMINISTRADOR)->lockForUpdate()->sole();
                $usuario = User::query()->lockForUpdate()->findOrFail($usuarioId);
                Institucion::query()->where('estado', 'activa')->sharedLock()->findOrFail($institucionId);
                $acceso->usuario($usuario, $institucionId);
                $acceso->exigirRol($usuario, $institucionId, 'administrador');
                $rol = Rol::query()->where('clave', 'administrador')->lockForUpdate()->sole();
                $permiso = Permiso::query()->where('clave', AdministracionUsuariosService::PERMISO)->lockForUpdate()->first()
                    ?? Permiso::forceCreate(['clave' => AdministracionUsuariosService::PERMISO, 'descripcion' => 'Gestionar usuarios institucionales']);
                if ($permiso->roles()->whereKeyNot($rol->id)->exists()) {
                    throw ValidationException::withMessages(['permiso' => 'El permiso figura en otro rol. Corrige el catálogo por el procedimiento autorizado antes de repetir.']);
                }
                if ($rol->permisos()->whereKey($permiso->id)->exists()) {
                    return false;
                }
                if ($rol->tieneAsignacionesConPrivilegioGlobal()) {
                    throw ValidationException::withMessages(['rol' => 'El cambio de catálogo alcanzaría cuentas con privilegios globales.']);
                }
                $rol->permisos()->attach($permiso->id);
                $auditoria->registrar(null, $institucionId, 'permisos.habilitar_gestion_usuarios', $permiso, [
                    'origen' => 'artisan', 'administrador_referencia_id' => $usuarioId, 'rol' => $rol->clave, 'respaldo_sha256' => $sha,
                ]);

                return true;
            }, 3);
            $this->info($concedido ? 'Permiso concedido al rol Administrador.' : 'El rol Administrador ya tenía el permiso.');

            return self::SUCCESS;
        } catch (AuthorizationException|ModelNotFoundException) {
            $this->error('La institución y su administrador deben estar activos y con acceso vigente.');
        } catch (ValidationException $error) {
            $this->error($error->getMessage());
        } catch (Throwable) {
            $this->error('La concesión no se completó. Revisa el destino, el catálogo y el esquema.');
        }

        return self::FAILURE;
    }
}
