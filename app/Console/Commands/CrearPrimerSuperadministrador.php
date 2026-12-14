<?php

namespace App\Console\Commands;

use App\Console\Commands\Concerns\VerificaPreparacionLocal;
use App\Services\SuperadministradoresService;
use Illuminate\Console\Command;
use Illuminate\Validation\ValidationException;
use Throwable;

final class CrearPrimerSuperadministrador extends Command
{
    use VerificaPreparacionLocal;

    protected $signature = 'aula-verde:crear-primer-superadministrador
        {--base= : Nombre exacto de la base prevista}
        {--host=db : Host MariaDB previsto}
        {--puerto=3306 : Puerto MariaDB previsto}
        {--autorizar-pruebas : Solo para testing con SQLite :memory:}';

    protected $description = 'Crea la primera cuenta de Superadministrador desde una consola interactiva';

    public function handle(SuperadministradoresService $superadministradores): int
    {
        if (! $this->input->isInteractive() || $this->output->isQuiet() || $this->output->isSilent()
            || (! app()->environment('testing') && ! stream_isatty(STDIN))) {
            $this->error('Se requiere una terminal interactiva con entrada enmascarada.');

            return self::FAILURE;
        }

        try {
            $conexion = $this->destino(soloLoopback: false);
            if (! $conexion) {
                return self::FAILURE;
            }
            if (! app()->environment('testing')
                && $conexion->table('information_schema.TABLES')->where('TABLE_SCHEMA', $conexion->getDatabaseName())
                    ->where('TABLE_NAME', 'usuario_rol_global')->value('ENGINE') !== 'InnoDB') {
                $this->error('La tabla de asignaciones globales debe existir y usar InnoDB.');

                return self::FAILURE;
            }
            if (! $superadministradores->inicializacionDisponible()) {
                $this->error('La inicialización global ya se completó.');

                return self::FAILURE;
            }

            $nombre = (string) $this->ask('Nombre de la primera cuenta');
            $correo = (string) $this->ask('Correo de la primera cuenta');
            if (! $this->confirm('¿Confirmas crear esta cuenta con privilegios globales en la base indicada?')) {
                return self::FAILURE;
            }
            $password = (string) $this->secret('Contraseña', false);
            $confirmacion = (string) $this->secret('Confirma la contraseña', false);
            $usuario = $superadministradores->inicializar($nombre, $correo, $password, $confirmacion);
            $this->info('Inicialización completada. Cuenta ID: '.$usuario->getKey().'.');

            return self::SUCCESS;
        } catch (ValidationException $error) {
            foreach ($error->validator->errors()->all() as $mensaje) {
                $this->error($mensaje);
            }
        } catch (Throwable) {
            $this->error('No se completó la inicialización. Comprueba el destino, las migraciones y la disponibilidad de la terminal.');
        }

        return self::FAILURE;
    }
}
