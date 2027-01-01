# Docker de Aula Verde

Los archivos Compose usan Nginx, PHP 8.4-FPM y MariaDB 11.8 LTS con la imagen
fijada en `mariadb:11.8.9-noble`. Esta guía cubre el entorno local y las
pruebas aisladas. Para una instalación que conserve datos de PostgreSQL,
consulta la [guía de transferencia](TRANSFERENCIA_POSTGRESQL_MARIADB.md).

## Arquitectura

| Servicio | Función | Red y almacenamiento |
|---|---|---|
| `nginx` | Nginx sin privilegios (UID 101). Sirve `public` y envía `index.php` a PHP-FPM | Red `web`. En producción recibe las conexiones por la red `edge`, en IPv4 e IPv6. Local publica `127.0.0.1:8080`. Producción publica HTTP y HTTPS |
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
`example.test`. El mensaje es de texto plano y contiene un código, sin enlaces.
Cópialo de Mailpit, selecciona «Ya tengo un código» en la pantalla de
recuperación, pégalo junto con el correo de la cuenta y elige una contraseña
nueva. Después inicia sesión con ella.

El código se usa una sola vez: al enviarlo de nuevo, el formulario lo rechaza.
Vence en 30 minutos por defecto. Para ensayar la revocación, inicia sesión con
esa cuenta en otro navegador antes de restablecerla.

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
deshabilitada. Confirma que conserve el texto plano y el código completo, sin
enlaces, partes HTML añadidas ni píxeles remotos.

Abre `http://127.0.0.1:8388/restablecer-contrasena`, pega el código, guarda una
contraseña nueva e inicia sesión. Repite el envío en una ventana privada y
comprueba que el mismo código se rechace. Para el acta registra solo los
resultados de estas comprobaciones, sin pegar el MIME, direcciones ni códigos.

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
un usuario, cero trabajos pendientes, cero fallidos y cero tokens.

Ese ensayo es anterior al formato actual del mensaje. Desde el 18 de diciembre
de 2026 los correos de verificación y recuperación llevan un código, sin
enlaces. El 20 de diciembre (UTC) se recibió en producción un mensaje real de
verificación y su código confirmó la cuenta de prueba. Queda pendiente repetir
la recuperación con un correo real en la versión definitiva.
[Correo público con Brevo](CORREO_PUBLICO_BREVO.md)

### Ensayo aislado de invitaciones con MariaDB y Mailpit

`compose.invitaciones-prueba.yaml` usa el proyecto `aula57-invitaciones-prueba`,
MariaDB 11.8.9, Mailpit y puertos de loopback `8570` y `8571`. Crea sus propios
volúmenes y usa el código de trabajo mediante montajes de solo lectura. Las
imágenes base locales de PHP y Nginx se pueden indicar con `AULA57_APP_IMAGE`
y `AULA57_NGINX_IMAGE`. El host debe tener `public/build/manifest.json`
generado y Node 22 o posterior para el recorrido HTTP.

Desde PowerShell, crea un archivo efímero en el directorio ignorado
`storage/framework/testing`. Conserva los valores en ese archivo y ejecuta el
ensayo en una base vacía.

```powershell
$dir = 'storage/framework/testing'
New-Item -ItemType Directory -Path $dir -Force | Out-Null
$archivo = Join-Path $dir 'issue57-compose.env'
$bytes = New-Object byte[] 32
$rng = [Security.Cryptography.RandomNumberGenerator]::Create()
$rng.GetBytes($bytes)
$rng.Dispose()
Set-Content -LiteralPath $archivo -Value @(
  ('AULA57_TEST_KEY=base64:' + [Convert]::ToBase64String($bytes)),
  ('AULA57_TEST_DB_PASSWORD=' + [guid]::NewGuid().ToString('N'))
)
$ensayo = @('--env-file', $archivo, '-p', 'aula57-invitaciones-prueba', '-f', 'compose.invitaciones-prueba.yaml')
docker compose @ensayo up -d --wait
docker compose @ensayo exec -T app php tests/Integration/preparar-invitaciones-mailpit.php
docker compose @ensayo --profile worker up -d --wait worker
node tests/Integration/invitaciones-mailpit.mjs

'CREATE DATABASE aula_test_issue57_concurrencia CHARACTER SET utf8mb4 COLLATE utf8mb4_nopad_bin;' |
  docker compose @ensayo exec -T db sh -ec 'export MYSQL_PWD=$MARIADB_ROOT_PASSWORD; exec mariadb -uroot'
docker compose @ensayo exec -T app sh -ec 'export ISSUE57_DB_PASSWORD=$DB_PASSWORD ISSUE57_APP_KEY=$APP_KEY ISSUE57_DB_NAME=aula_test_issue57_concurrencia; exec php tests/Integration/invitaciones-mariadb.php'
```

El recorrido usa direcciones `example.test` y comprueba alta, recepción,
reenvío con reautenticación, rechazo del enlace previo, activación e inicio de
sesión. Verifica MIME multipart, destino directo con fragmento y ausencia de
recursos remotos en el HTML. Para terminar, comprueba el nombre del proyecto,
ejecuta `docker compose @ensayo --profile worker down --volumes` y elimina solo el archivo
efímero de ese ensayo. Verifica los contenedores y volúmenes del proyecto
principal antes y después.

### Actualizar Docker principal de 39 a 40 migraciones

> **Procedimiento histórico de la Issue #57.** El esquema actual ya incluye esa migración. Para actualizar una instalación, usa la [guía de Hostinger](RELEASE_HOSTINGER.md). Sigue vigente el último párrafo, sobre cómo habilitar las invitaciones.

Este procedimiento corresponde a una ventana posterior autorizada sobre
`aula-verde-local`. Conserva `ACCOUNT_INVITATIONS_ENABLED=false` en
`.docker/local/app-mariadb.env` durante toda la actualización. PHP y
`mail-worker` reciben ese mismo archivo. En ejecución PHP local fuera de
Docker, el equivalente es `.env`, con la misma configuración que cualquier
worker ejecutado desde ese checkout.

1. Verifica `docker compose --profile mail config --quiet`, los identificadores de imágenes y contenedores y el volumen `aula-verde-local_mariadb`. Comprueba que la versión anterior tiene 39 migraciones aplicadas y registra el conteo real de usuarios, la asignación global vigente del Superadministrador de Aza y la marca de inicialización. Conserva los identificadores y resultados en un archivo privado sin credenciales.
2. Sigue el [procedimiento de respaldo local](#respaldo-y-restauración-local). Genera un respaldo nuevo con las escrituras detenidas y restaura una copia de ensayo en un volumen independiente, con worker y SMTP deshabilitados. En esa copia confirma que la migración conserva cuentas, contraseñas, asignaciones, la inicialización global y los triggers de recuperación. Determina la ventana según el tiempo observado y el tamaño real de las tablas.
3. Construye las imágenes aprobadas de `app`, `mail-worker` y `nginx` antes de sustituir los contenedores. En la ventana pausa el ingreso y las escrituras, incluido el worker. Mantén MariaDB y su volumen. Actualiza el registro de conteos e identificadores una vez pausadas las escrituras. Comprueba con `migrate:status` desde la nueva imagen que la única migración pendiente sea `2026_12_15_000001_add_invitaciones_cuenta`.
4. Ejecuta `docker compose --profile mail run --rm --no-deps app php artisan migrate --force`. Comprueba 40 migraciones aplicadas, los mismos conteos e identificadores registrados antes de la pausa, el mismo volumen y los triggers `recuperar_usuario_actualizado`, `recuperar_usuario_eliminado` e `invitacion_usuario_actualizado`. Confirma que las cuentas preexistentes mantienen `activacion_pendiente=false`.
5. Recrea PHP, worker y Nginx desde la misma revisión con `docker compose --profile mail up -d --no-deps --force-recreate app mail-worker nginx`. Comprueba `/up` y verifica en ambos procesos, sin volcar el entorno, la bandera apagada, versión de código, presencia de `pcntl` y conexión esperada de cola. Aza verifica su inicio de sesión y acceso global. Conserva la base actual y el historial de inicialización.
6. Si hay un fallo, mantén las escrituras en pausa, revisa qué DDL confirmó MariaDB y diagnostica con una copia restaurada. La reversión se bloquea si existen invitaciones o cuentas pendientes. Recupera con una versión corregida o el respaldo verificado, con revisión del equipo. Después de emitir invitaciones, mantén disponible el control de activación aunque deshabilites temporalmente los envíos.

Para habilitar invitaciones en otra ventana aprobada, verifica primero el
SMTP y el origen público. Cambia `ACCOUNT_INVITATIONS_ENABLED=true` en el
archivo compartido y recrea juntos PHP y el worker. Reiniciar los contenedores
sin recrearlos conserva el entorno que recibieron al crearse. Repite la
comprobación de la bandera desde ambos procesos. En una instalación nueva las
plantillas `.env.example`, `.env.docker.example` y `.env.production.example`
parten de `false`.

### Tareas programadas

Con un scheduler activo, Laravel ejecuta `recuperacion:limpiar` cada 15 minutos.
También ejecuta `lista-espera:procesar` cada minuto si están habilitados la lista
de espera o los pagos simulados: vence las ofertas y reasigna los lugares.

Docker local no incluye un servicio para el scheduler. Puedes mantenerlo en primer
plano con `docker compose exec -T app php artisan schedule:work`. Usa
`docker compose exec -T app php artisan schedule:list` para ver el horario.
Después de migrar la base local, puedes comprobar la limpieza directamente con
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
- **Validación operativa.** La construcción, el arranque, las migraciones, los
  seeders, la persistencia y la restauración se comprobaron en local. La
  comprobación HTTPS corresponde al servidor.
- **Límite de SQLite.** La suite comprueba reglas y flujos con datos aislados.
  Los bloqueos `FOR UPDATE` y las solicitudes simultáneas requieren
  validación adicional con MariaDB aislada.

### Validación de la versión 41ede30

Ensayo local del 31 de diciembre de 2026 (Issue #47), con proyectos Compose,
puertos y volúmenes exclusivos. **No es una comprobación de producción.**

| Comprobación | Resultado |
| --- | --- |
| Instalación desde un clon nuevo | Imágenes construidas y cuatro servicios saludables. Se reutilizaron capas de Docker ya guardadas |
| Migraciones en una base vacía | 51 aplicadas y ninguna pendiente. `check-mariadb.php` terminó con código 0 |
| Sitio y recursos | `/`, `/cursos`, `/login`, `/register`, `/olvide-mi-contrasena`, `/up`, los recursos de Vite, las hojas de estilo y la fuente Manrope respondieron 200. Se registró una cuenta y se inició sesión |
| `DatabaseSeeder` | Completado por `mariadb-migration-test.sh`, con unicidad y claves foráneas verificadas |
| `DemostracionSeeder` | Creó su escenario. Una segunda carga no modificó los registros |
| Persistencia | `down` sin `-v` y `up` recrearon los cinco contenedores. Las dos bases y el archivo privado de prueba quedaron idénticos |
| Cupos con solicitudes simultáneas | Siete escenarios correctos en MariaDB con `probar-concurrencia-cancelacion.php`: sin sobrecupo, sin inscripciones duplicadas y sin errores |
| Recordatorios, inicios y entregas simultáneos | Cuatro escenarios correctos en MariaDB: un aviso por inscripción y un intento y una entrega ante un doble envío |
| Respaldo y restauración | Un volcado de 51 tablas se importó en otra instancia con la imagen de producción de la aplicación. Coincidieron 51 tablas, 415 columnas, 73 claves foráneas, 23 disparadores y la suma de cada tabla comparada |
| Suite completa | `OK (720 tests, 7577 assertions)` en la imagen `runtime`, con SQLite en memoria |
| Límites por origen | `probar-origen-nginx.sh`: 378 parejas de direcciones sin errores |
| Credenciales | Ningún valor privado del ensayo apareció en los registros guardados |

La comparación excluye `sessions`, `cache` y `cache_locks`. Los datos eran
ficticios y no incluían entregas, evaluaciones ni constancias. Antes de `migrate`,
`/up` responde 200 y la portada responde 500, porque las sesiones usan la base.

El 29 de diciembre, con `3120304`, se ejecutaron además las órdenes de la
[guía de Hostinger](RELEASE_HOSTINGER.md) en una réplica local de la versión
desplegada: respaldo, actualización de 46 a 51 migraciones y vuelta a `d73659d`.
La base recuperada fue idéntica a la anterior. Las migraciones no han cambiado
desde entonces. Producción se actualizó el 31 de diciembre (Issue #48): consulta el
[estado de la instalación](RELEASE_HOSTINGER.md#estado-de-la-instalación).

#### Corrección posterior: 4e4ad6c

El PR #98 corrige el error 500 al guardar una edición con la calificación mínima
o la asistencia mínima vacías. Cambia un servicio y sus pruebas. No se repitieron
las comprobaciones de la tabla anterior, porque no dependen de ese cambio.

| Comprobación | Resultado |
| --- | --- |
| Suite completa | `OK (728 tests, 7650 assertions)` en la imagen `runtime`, con SQLite en memoria |
| Crear y editar por HTTP con MariaDB 11.8.9 | 10 casos correctos: vacíos, 0, 100, decimales y valores rechazados. Con `41ede30` fallaban 4 |
| Crear y publicar en Edge | 6 comprobaciones correctas |
