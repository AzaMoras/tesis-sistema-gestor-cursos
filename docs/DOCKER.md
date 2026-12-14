# Docker de Aula Verde

Los archivos Compose usan Nginx, PHP 8.4-FPM y MariaDB 11.8 LTS con la imagen
fijada en `mariadb:11.8.9-noble`. Esta guía cubre el entorno local y las
pruebas aisladas. Para una instalación que conserve datos de PostgreSQL,
consulta la [guía de transferencia](TRANSFERENCIA_POSTGRESQL_MARIADB.md).

## Arquitectura

| Servicio | Función | Red y almacenamiento |
|---|---|---|
| `nginx` | Nginx sin privilegios (UID 101). Sirve `public` y envía `index.php` a PHP-FPM | Red `web`. Local publica `127.0.0.1:8080`. Producción publica HTTP y HTTPS |
| `app` | PHP-FPM 8.4, Laravel 13, Blade, `pdo_mysql`, `pdo_sqlite`, intl, zip, bcmath, mbstring y OPcache. Node 22 compila Vite en otra etapa | Redes `web` y `database`, puerto 9000 interno y volumen `storage` en `/var/www/html/storage` |
| `db` | MariaDB con usuario de sistema `mysql` y healthcheck oficial de conexión e InnoDB | Red interna `database`, puerto 3306 interno y volumen persistente `mariadb` en `/var/lib/mysql` |

`app` espera a MariaDB saludable. Nginx espera a PHP-FPM y verifica `/up`.
Los tres contenedores eliminan todas las capacidades y usan `no-new-privileges`.
Producción excluye dependencias Composer de desarrollo. El código y los assets
se incluyen en las imágenes. Reconstruye las imágenes al cambiarlos.

`compose.yaml` y `compose.prod.yaml` son configuraciones independientes. Sus
proyectos predeterminados, `aula-verde-local` y `aula-verde-production`,
separan redes, almacenamiento y bases de datos.
`compose.test.yaml` se combina solo con el Compose local bajo un proyecto nuevo.

En un volumen vacío, la imagen oficial usa `MARIADB_DATABASE`, `MARIADB_USER`,
`MARIADB_PASSWORD` y `MARIADB_ROOT_PASSWORD`. `root` queda limitado al propio
servidor. Laravel recibe únicamente la cuenta `aula_app`, con permisos de
lectura, escritura y migración sobre su esquema. Las variables de inicialización
surten efecto al crear la base, por lo que la rotación de credenciales en una
base existente requiere modificar también la cuenta en MariaDB.
[Variables de inicialización de MariaDB](https://mariadb.com/docs/server/server-management/automated-mariadb-deployment-and-administration/docker-and-mariadb/mariadb-server-docker-official-image-environment-variables)

## Inicio local

En Windows usa Docker Desktop con motor Linux. En Linux usa Docker Engine
con el plugin Compose. Para iniciar se requiere PHP 8.4 CLI, Docker Compose
con `up --wait` y `config --no-env-resolution`, y el puerto 8080 libre.
Verifica la versión del plugin con `docker compose version`.

Desde la raíz del repositorio, en una instalación nueva:

```powershell
php scripts/docker-init.php
docker compose --env-file .env.docker.example config --quiet
docker compose up -d --build --wait
docker compose ps
```

Si ya existen archivos privados de MariaDB, empieza en `docker compose --env-file .env.docker.example config --quiet`.
Usa el directorio raíz para los comandos y conserva los archivos privados de una
instalación existente.

El inicializador crea `.docker/local/app-mariadb.env` y `.docker/local/db-mariadb.env`
con una APP_KEY persistente y contraseñas independientes. Respalda estos
archivos de forma privada. Quedan fuera de Git y del contexto de construcción.
En Windows restringe con permisos NTFS el acceso a `.docker`. Usa
`config --quiet` para validar sin imprimir variables resueltas.
El archivo `.env` del host permanece separado.

Para validar los archivos Compose con Docker Desktop cerrado, usa el CLI
de Compose y evita resolver los archivos privados de los servicios:

```powershell
docker compose --env-file .env.docker.example -f compose.yaml config --no-env-resolution --quiet
docker compose --env-file .env.docker.example -f compose.prod.yaml config --no-env-resolution --quiet
docker compose --env-file .env.docker.example -f compose.yaml -f compose.test.yaml config --no-env-resolution --quiet
```

La validación estática comprueba la estructura de Compose. La plantilla pública
se usa para la interpolación y `--no-env-resolution` omite los archivos privados
de los servicios. La comprobación del arranque requiere el motor activo.

### Prueba de compatibilidad de MariaDB

Desde la raíz, con los archivos privados locales ya inicializados y el motor
activo, ejecuta el script de tu plataforma antes de migrar una instalación nueva:

```powershell
powershell -NoProfile -File scripts/mariadb-migration-test.ps1
```

```sh
sh scripts/mariadb-migration-test.sh
```

Cada ejecución combina ambos archivos Compose locales con un nombre único
y usa la base `aula_test_compatibilidad` en su propia red y volumen.
Levanta una instancia MariaDB nueva y ejecuta un contenedor PHP temporal.
El comprobador exige entorno `testing`, configuración sin caché, base
configurada y efectiva esperada, servidor MariaDB, cuenta y permisos
acotados, y esquema vacío. Comprueba la colación de la conexión y del esquema,
UTC, modo estricto y claves foráneas activas. Ejecuta las migraciones, `migrate:status`, el
seeder y verificaciones de unicidad y clave foránea. Al terminar detiene
la instancia y conserva su volumen.

### Migraciones y verificación HTTP

En una base de aplicación nueva, aplica las migraciones después de la
prueba aislada. En una base con datos, verifica el respaldo y coordina la
ventana de cambio antes de migrar.

```powershell
docker compose exec -T app php artisan migrate --force
docker compose exec -T app php artisan migrate:status
docker compose exec -T app php scripts/check-mariadb.php
curl.exe --fail http://127.0.0.1:8080/up
curl.exe --fail http://127.0.0.1:8080/
curl.exe --fail http://127.0.0.1:8080/build/manifest.json
```

En Linux usa `curl` en lugar de `curl.exe`. Abre `http://127.0.0.1:8080`
y verifica también las rutas con hash del manifiesto.
Las migraciones y los seeders son explícitos. El seeder existente crea
un usuario de muestra y se ejecuta en la prueba de compatibilidad.

### SMTP local y cola de correo

Compose inicia Mailpit. La aplicación se conecta a `mailpit:1025` dentro de
Docker. PHP ejecutado en el host puede usar `127.0.0.1:1025`. La bandeja está en
`http://127.0.0.1:8025`. Ambos puertos se publican solo en loopback. Mailpit
captura los mensajes localmente y elimina periódicamente los que excedan
100 mensajes o dos horas de antigüedad.

Cuando la base local ya tenga las tablas `jobs` y `failed_jobs`, inicia el
worker y encola un mensaje ficticio por la conexión `mail`.
Compose omite el worker al listar servicios sin perfiles activos. Usa
`--profile mail` para incluirlo o indica `mail-worker` como destino de `up`.

```powershell
docker compose --profile mail config --services
docker compose --profile mail up -d --build --wait mail-worker
@'
<?php
require 'vendor/autoload.php';
$app = require 'bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

if (! app()->environment('local') || config('mail.mailers.recuperacion.host') !== 'mailpit') {
    exit(1);
}

$message = (new Illuminate\Mail\Mailable)
    ->mailer('recuperacion')->to('prueba@example.test')->subject('Prueba de cola local')
    ->html('<p>Mensaje de prueba</p>');
Illuminate\Support\Facades\Queue::connection('mail')->push(new Illuminate\Mail\SendQueuedMailable($message));
'@ | docker compose exec -T app php
docker compose --profile mail logs --tail=30 mail-worker
```

Confirma en la bandeja de Mailpit que llegó el mensaje para `prueba@example.test`.
Puedes verificar el soporte de tiempos de espera del worker mediante
`docker compose --profile mail exec -T mail-worker php --ri pcntl`.

### Recuperación de contraseña

Antes de probar el flujo, confirma que la migración de recuperación esté aplicada en
la base local que elegiste. Compose usa sesiones en base de datos: al pasar de
archivos a MariaDB, las sesiones anteriores dejan de dar acceso y cada persona
debe iniciar sesión de nuevo. Los archivos existentes se conservan.

Con Mailpit y el worker activos, abre `http://localhost:8080/login` y selecciona
«¿Olvidaste tu contraseña?». Usa una cuenta de prueba activa con un correo de
`example.test`. Abre el mensaje en Mailpit, elige una contraseña nueva e inicia
sesión con ella. Abrir el enlace otra vez permite mostrar el formulario, pero
no permite volver a consumir el código. Para ensayar la revocación, inicia
sesión con esa cuenta en otro navegador antes de restablecerla.

Las dos pantallas usan recursos de la propia aplicación. El código viaja en el
fragmento del enlace hasta que se confirma el formulario. Si el navegador no
completa el código, copia el que aparece en el correo. Si hay un error al
validar el formulario, vuelve a abrir el enlace o pega el código otra vez.

### Ensayo aislado de recuperación con Mailpit o Brevo

Ejecuta estos comandos en PowerShell desde la raíz del repositorio. Usa el
proyecto separado `aula38-recuperacion-prueba`, un volumen SQLite nuevo y puertos
en loopback. Mantén la misma terminal para conservar la clave desechable durante
el ensayo. Antes de empezar, confirma que el nombre del proyecto está libre con
`docker compose ls --all`. El ensayo usa las migraciones del proyecto sin seeders.

```powershell
$aula38Bytes = New-Object byte[] 32
$aula38Rng = [Security.Cryptography.RandomNumberGenerator]::Create()
$aula38Rng.GetBytes($aula38Bytes)
$aula38Rng.Dispose()
$env:AULA38_TEST_KEY = 'base64:' + [Convert]::ToBase64String($aula38Bytes)
docker compose -f compose.recuperacion-prueba.yaml up --build -d app nginx
docker compose -f compose.recuperacion-prueba.yaml exec app php scripts/probar-recuperacion-smtp.php cuenta
```

En `cuenta`, introduce únicamente el buzón autorizado para Brevo o
`prueba@example.test` para Mailpit. Se crea una cuenta activa sin roles y con una
contraseña aleatoria que solo se sustituye por recuperación. Para repetir el
ensayo con otro buzón, cierra la pila desechable y vuelve a inicializarla.

Abre `http://127.0.0.1:8388/olvide-mi-contrasena` y envía una solicitud para esa
cuenta. Completa una de las siguientes opciones.

- **Mailpit.** Inicia el capturador con
  `docker compose -f compose.recuperacion-prueba.yaml up -d mailpit`. Ejecuta
  `docker compose -f compose.recuperacion-prueba.yaml run --rm --no-deps worker`.
  Lee la bandeja en `http://127.0.0.1:8389`. El SMTP 1025 está disponible dentro
  de la red de Compose y la bandeja conserva hasta diez mensajes por dos horas.
- **Brevo.** Aplica las condiciones de seguimiento y retención del
  [despliegue de producción](DESPLIEGUE_PRODUCCION.md#activación-de-la-recuperación).
  Ejecuta manualmente
  `docker compose -f compose.recuperacion-prueba.yaml run --rm --no-deps worker-brevo`
  y confirma el buzón, el remitente validado, el login SMTP y la clave cuando
  se te soliciten. Los dos últimos se leen con el eco desactivado en una terminal
  interactiva normal, sin transcripción ni grabación de entradas. Se usan solo
  en memoria del worker. El comando prescinde de los archivos locales de
  credenciales. El worker verifica que el único destinatario SMTP sea el buzón
  de la cuenta de prueba y procesa hasta dos trabajos. El mensaje de éxito
  confirma aceptación SMTP. Comprueba la entrega en el buzón autorizado.

Inspecciona el cuerpo MIME **recibido** con la carga de contenido remoto
deshabilitada y sin abrir enlaces de terceros. Tras decodificar el cuerpo con el
cliente de correo, confirma que conserve el texto plano y una sola URL con el
origen exacto `http://127.0.0.1:8388`, la ruta `/restablecer-contrasena`, sin query
y con un fragmento tras `#` idéntico al código de la línea separada del mensaje
tras la decodificación URL. Si el cliente convierte el texto en enlace, comprueba
también el destino efectivo. Rechaza redirecciones desde otro dominio, parámetros
de seguimiento, partes HTML añadidas o píxeles remotos. Si el cliente elimina el
enlace de loopback, inspecciona el MIME y abre directamente la URL original desde
la misma máquina.

Abre la URL validada. Comprueba que se complete el campo de código, que el
fragmento desaparezca de la barra y que puedas guardar una nueva contraseña e
iniciar sesión. En una ventana privada, comprueba que volver a abrir el enlace no
permita guardar por segunda vez. Para el acta registra solo los resultados de
estas comprobaciones, sin pegar el MIME, direcciones, enlaces ni códigos.

```powershell
docker compose -f compose.recuperacion-prueba.yaml exec app php scripts/probar-recuperacion-smtp.php estado
```

El resultado final esperado es un usuario, cero trabajos pendientes, cero
fallidos y cero tokens. Ante un fallo SMTP, conserva únicamente el resultado
agregado para diagnóstico. Al terminar retira el proyecto y su volumen exclusivo.

```powershell
docker compose -f compose.recuperacion-prueba.yaml --profile '*' down --volumes
Remove-Item Env:AULA38_TEST_KEY
```

#### Evidencia de cierre de la Issue #38

El 9 de diciembre de 2026, el equipo confirmó manualmente la recepción de un
correo de recuperación por Brevo en el buzón autorizado, el restablecimiento
de la contraseña, el inicio de sesión con la nueva contraseña y la eliminación
del token utilizado. También confirmó en el navegador que el login muestra el
enlace «¿Olvidaste tu contraseña?».

La consulta de solo lectura a la SQLite aislada corroboró el estado final de
un usuario, cero trabajos pendientes, cero fallidos y cero tokens. Queda
pendiente verificar el MIME recibido, el destino efectivo del enlace y la
ausencia de rastreo con la configuración definitiva de Brevo antes de habilitar
la recuperación en producción.

Queda pendiente incorporar a la memoria LaTeX el uso de Mailpit como
capturador local y de Brevo como relay SMTP del ensayo, junto con las evidencias
y los límites de la validación.

### Scheduler de recuperación

El mantenimiento de recuperación se ejecuta cada 15 minutos si hay un
scheduler activo. En Docker local puedes mantenerlo en primer plano con
`docker compose exec -T app php artisan schedule:work`. Usa
`docker compose exec -T app php artisan schedule:list` para ver el horario.
Después de migrar la base local, puedes comprobar la tarea directamente con
`docker compose exec -T app php artisan recuperacion:limpiar`.

### Suite de pruebas con SQLite en memoria


```powershell
docker compose exec -T -e APP_ENV=testing -e DB_CONNECTION=sqlite -e 'DB_DATABASE=:memory:' -e 'DB_URL=' app php vendor/bin/phpunit --display-warnings --do-not-cache-result
```

Las variables se fijan antes de arrancar PHP. `tests/TestCase.php` exige
`testing`, SQLite en memoria, URL vacía y configuración sin caché.
PHPUnit fuerza caché y sesiones en memoria, correo `array` y cola `sync`
para que la suite quede aislada de los almacenes y transportes del entorno local.

Sin Docker, con PHP 8.4, Composer 2 y `pdo_sqlite`, usa una sesión de
PowerShell dedicada y ciérrala al terminar. La clave de prueba se conserva
en el entorno de esa sesión. Si existe caché de configuración, elimínala
con `php artisan config:clear` en la copia local antes de lanzar la suite.

```powershell
composer install --no-interaction --prefer-dist --no-scripts
$env:APP_ENV = 'testing'
$env:DB_CONNECTION = 'sqlite'
$env:DB_DATABASE = ':memory:'
$env:DB_URL = ''
$keyBytes = [byte[]]::new(32)
$rng = [Security.Cryptography.RandomNumberGenerator]::Create()
$rng.GetBytes($keyBytes)
$rng.Dispose()
$env:APP_KEY = 'base64:' + [Convert]::ToBase64String($keyBytes)
php vendor/bin/phpunit --display-warnings --do-not-cache-result
```

## Producción

`compose.prod.yaml` utiliza el proyecto `aula-verde-production`, la etapa
`production` de PHP sin dependencias de desarrollo y Nginx en los puertos
80 y 443 del host. Mantiene redes y volúmenes propios. Sigue los pasos de
preparación, dominio, TLS, migraciones, verificación, respaldo y reversión de la
[guía de despliegue en producción](DESPLIEGUE_PRODUCCION.md).

## Respaldo y restauración local

La actualización de Docker principal para la Issue #43 y la creación interactiva del primer Superadministrador requieren una ventana autorizada y un respaldo restaurable. [Procedimiento de superadministración](SUPERADMINISTRACION_GLOBAL.md#actualizar-docker-local-y-habilitar-el-primer-acceso)

Guarda el SQL, un respaldo consistente de `storage` y los archivos privados
en un destino restringido. Evita cambios de esquema durante el volcado.
Para producción, sigue el procedimiento de la guía de despliegue.

Primero, crea un archivo privado dentro del contenedor:

```sh
docker compose exec db sh
umask 077
dump=$(mktemp /tmp/aula-verde.XXXXXXXX)
export MYSQL_PWD="$MARIADB_PASSWORD"
mariadb-dump --protocol=tcp --host=127.0.0.1 --user="$MARIADB_USER" --single-transaction --quick --no-tablespaces --default-character-set=utf8mb4 "$MARIADB_DATABASE" >"$dump" && printf '%s\n' "$dump"
exit
```

Copia la ruta impresa a un archivo nuevo. Desde PowerShell, sustituye
`RUTA_TEMPORAL` por la ruta del contenedor:

```powershell
New-Item -ItemType Directory -Force backups | Out-Null
$backup = 'backups/aula-verde-' + (Get-Date -Format yyyyMMdd-HHmmss) + '.sql'
docker compose cp 'db:RUTA_TEMPORAL' $backup
if ($LASTEXITCODE -ne 0) { throw 'Falló la copia del respaldo.' }
Get-FileHash $backup -Algorithm SHA256
```

Para ensayar la restauración, crea una instancia independiente y copia
el volcado. El SQL generado omite `--databases` y se importa en la base
indicada por `MARIADB_DATABASE` en el contenedor aislado.

```powershell
$restoreProject = 'aula-verde-restore-' + [guid]::NewGuid().ToString('N')
$composeArgs = @('-p', $restoreProject, '-f', 'compose.yaml', '-f', 'compose.test.yaml')
docker compose @composeArgs up --wait --wait-timeout 180 db
if ($LASTEXITCODE -ne 0) { throw 'Falló el inicio de la instancia aislada.' }
docker compose @composeArgs cp $backup 'db:/tmp/aula-restore.sql'
if ($LASTEXITCODE -ne 0) { throw 'Falló la copia del volcado.' }
docker compose @composeArgs exec -T db sh -ec 'export MYSQL_PWD=$MARIADB_PASSWORD; exec mariadb --protocol=tcp --host=127.0.0.1 --user=$MARIADB_USER --default-character-set=utf8mb4 $MARIADB_DATABASE </tmp/aula-restore.sql'
if ($LASTEXITCODE -ne 0) { throw 'Falló la restauración aislada.' }
docker compose @composeArgs run --build --rm --no-deps -T app php artisan migrate:status
docker compose @composeArgs stop db
```

Compara conteos y registros relevantes contra el origen. Los volúmenes
del origen y de restauración se conservan.

## Diagnóstico y persistencia

```powershell
docker compose ps
docker compose logs --tail=100 db app nginx
docker compose exec -T db id
docker compose exec -T app php --ri pdo_mysql
docker compose exec -T app php scripts/check-mariadb.php
```

- Base no saludable. Revisa logs, dueño del volumen, espacio y
  `docker compose exec -T db healthcheck.sh --connect --innodb_initialized`.
- Acceso denegado. Comprueba que ambos archivos privados correspondan al
  volumen inicializado antes de cambiar credenciales.
- Error 502. Revisa el servicio `app` y la conexión Nginx a `app:9000`.
- Error 500. Comprueba APP_KEY, permisos de `storage` y migraciones.
- Assets ausentes. Reconstruye las imágenes de `app` y `nginx` juntas.
- Pausa y reanuda con `docker compose stop` y `docker compose start`.
  Conserva los volúmenes. Evita `down -v`, `db:wipe` y `migrate:fresh`.

## Verificaciones y límites

- **Historial.** Las fases 07B, 08A y 08B se integraron en el commit `7b7ac2d`
  mediante el PR #14. La [bitácora de pruebas](../tests/README.md) conserva
  resultados históricos de PHPUnit.
- **Issue #16.** Los tres comandos de validación estática devolvieron código 0
  con Docker Compose v5.7.0. Docker Desktop permaneció cerrado. PHPUnit quedó
  sin ejecutar por falta de dependencias instaladas en la copia.
- **Pendiente de validación operativa en esta revisión.** Construcción,
  arranque, prueba de migraciones y seeders en MariaDB, persistencia tras
  reinicio, restauración y la comprobación HTTPS en el servidor.
- **Límite de SQLite.** La suite comprueba reglas y flujos con datos aislados.
  Los bloqueos `FOR UPDATE` y las solicitudes simultáneas requieren
  validación adicional con MariaDB aislada.
