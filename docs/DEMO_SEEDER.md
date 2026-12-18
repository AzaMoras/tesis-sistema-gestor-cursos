# Seeder de demostración de Aula Verde

`Database\Seeders\DemostracionSeeder` carga dos instituciones ficticias, cinco cuentas de personal y cuatro participantes. Publica siete cursos con siete ediciones y siete grupos. Cada curso tiene tres módulos y tres materiales. El caso de redes usa un cupo para mostrar una inscripción cancelada y su reasignación. El caso de HTML y CSS deja una inscripción confirmada con aula disponible.

El Seeder usa los servicios de publicación, contenido, validación docente, autorregistro e inscripciones. El catálogo identifica dos ofertas con precio. La carga conserva los pagos en cero. Las cuentas de personal son datos de ensayo creados por consola. El envío y la activación por invitación se comprueban por separado mediante Mailpit. El Seeder no toca asignaciones globales y tampoco se ejecuta automáticamente con `DatabaseSeeder`.

## Forma de ejecución local

Desde PowerShell en la raíz del repositorio, selecciona una base SQLite nueva. El nombre específico está excluido de Git. El comando valida el destino, requiere configuración sin caché y acepta una base inicial vacía o su escenario ficticio existente. En `testing` admite SQLite `:memory:`. En MariaDB requiere un esquema aislado llamado exactamente `aula_demo_seeder`.

```powershell
$archivoDemo = Join-Path (Get-Location) 'database/aula-verde-seeder.sqlite'
if (Test-Path -LiteralPath $archivoDemo) { throw 'Ya existe la base de demostración del Seeder.' }
New-Item -ItemType File -Path $archivoDemo | Out-Null
$env:APP_ENV = 'local'
$env:DB_CONNECTION = 'sqlite'
$env:DB_DATABASE = $archivoDemo
$env:DB_URL = ''
$env:AULA_VERDE_DEMO_SEED = '1'
$env:EMAIL_VERIFICATION_ENABLED = 'false'
php artisan migrate --no-interaction
if ($LASTEXITCODE) { throw 'No se completaron las migraciones en la base aislada.' }
php artisan db:seed --class='Database\Seeders\DemostracionSeeder' --no-interaction
if ($LASTEXITCODE) { throw 'No se completó el Seeder.' }
php artisan db:seed --class='Database\Seeders\DemostracionSeeder' --no-interaction
```

Sin `AULA_VERDE_DEMO_PASSWORD`, cada cuenta recibe una contraseña aleatoria que el Seeder no devuelve. Para un ensayo interactivo, ingresar una contraseña ficticia exclusiva antes de la primera carga en esa terminal. Cerrar la terminal al concluir o quitar la variable de esa sesión. Los alias están en el dominio reservado `@aula-verde-seeder.example.test`.

```powershell
$claveFicticia = Read-Host 'Contraseña ficticia exclusiva de esta base (12 a 72 bytes)' -AsSecureString
$memoria = [Runtime.InteropServices.Marshal]::SecureStringToBSTR($claveFicticia)
try {
    $env:AULA_VERDE_DEMO_PASSWORD = [Runtime.InteropServices.Marshal]::PtrToStringBSTR($memoria)
} finally {
    [Runtime.InteropServices.Marshal]::ZeroFreeBSTR($memoria)
}
```

## Demostración de los portales

1. Iniciar sesión como `admin`, publicar una oferta y buscarla en el catálogo público. El catálogo incluye únicamente oferta con las publicaciones y fechas requeridas.
2. Consultar la ficha desde `participante4`. Confirmar una inscripción gratuita y abrir el aula en Mis cursos. Usar el detalle de la misma oferta en el panel institucional para ver el registro.
3. Desde la administración autorizada, confirmar una cancelación con motivo. Volver a Mis cursos para comprobar que se conserva el historial y que el aula rechaza esa inscripción.
4. Usar `instructor1` para consultar la agenda de grupos acompañados y gestionar sesiones y actividades de sus grupos asignados. Usa `admin-horizonte` para comprobar el aislamiento entre instituciones.

```powershell
php vendor/phpunit/phpunit/phpunit --do-not-cache-result --colors=never --filter DemostracionPortalesTest
```

La ejecución con `APP_ENV=production` requiere una instalación de demostración separada, la cuenta MariaDB `aula_demo`, correo desactivado y contraseñas individuales suministradas mediante la entrada estándar. [Comandos de aprovisionamiento de la demostración](RELEASE_HOSTINGER.md#demostración-aislada)
