# Superadministración global

El panel está disponible en **Mi cuenta → Administración global** para una cuenta activa con la asignación global vigente. El panel permite consultar usuarios, instituciones y bitácora. Las operaciones de escritura requieren confirmación y reautenticación de hasta cinco minutos, vinculada a la cuenta y a su versión de acceso. [Reglas vigentes](REGLAS_NEGOCIO_V2.md#administración-global)

Los indicadores cuentan cuentas sin baja histórica, cuentas activas, instituciones activas y Superadministradores activos. El directorio incluye bajas históricas. El historial admite ámbitos global e institucional y presenta las fechas en horario de Ciudad de México. Las acciones registran referencia, actor y fecha en la misma transacción. La vista de bitácora omite el contenido interno de auditoría y muestra motivos de las operaciones globales según autorización.

## Matriz de roles y permisos

| Rol | Ámbito | Facultades y controles |
| --- | --- | --- |
| Superadministrador | Global mediante `usuario_rol_global` | Panel, directorio, bitácora, altas por invitación, reenvíos y edición de cuentas e instituciones, designación de administradores, cambios de roles de terceros y suspensión global. Las escrituras requieren confirmación y reautenticación reciente. El panel exige cuenta activa y `superadministracion.acceder`. Las acciones académicas conservan los controles de su recurso. |
| Administrador | Cada institución con asignación vigente | Gestión con `usuarios.gestionar`, incluidas altas de personal y reenvío confirmado de invitaciones originadas en su institución, asignaciones autorizadas, suspensiones, historial y validación docente. Oferta y contenido requieren `cursos.gestionar`. Las operaciones de inscripciones requieren su permiso explícito cuando corresponde. |
| Coordinador académico | Cada institución con asignación vigente | Panel académico, oferta y contenidos con `cursos.gestionar`. La gestión de inscripciones exige además `inscripciones.gestionar` en las rutas que aplican ambos controles. |
| Instructor | Institución y grupo asignados | Las acciones docentes requieren perfil y permisos institucionales, además de la asignación al grupo según el recurso. |
| Participante | Perfil propio y pertenencia según el flujo | Autorregistro con perfil. Consulta sus inscripciones, cursos e historial según propiedad, institución y vigencia. |
| Recepción | Histórico | Sus asignaciones permanecen como evidencia. El rol está retirado del acceso operativo. |

Las asignaciones institucionales usan `usuario_rol` y los permisos del catálogo se vinculan mediante `rol_permiso`. Designar un Administrador institucional conserva los permisos ya configurados para ese rol. La edición de los permisos del catálogo queda fuera del panel.

La activación de una cuenta invitada corresponde a su titular. La operación global para levantar una suspensión conserva la marca de activación pendiente y deja disponible un nuevo reenvío cuando el acceso vinculado es elegible.

## Actualizar Docker local y habilitar el primer acceso

Ejecutar durante una ventana autorizada desde la raíz de la versión aprobada. El proyecto principal es `aula-verde-local`, con MariaDB en `aula-verde-local-db-1`, base `aula_verde` y volumen `aula-verde-local_mariadb`.

1. Confirma con `docker compose --profile mail config --quiet` y `docker compose ps` la configuración y los cinco servicios. Registra contenedores, volumen e imágenes actuales. Conserva las imágenes previas y construye la versión integrada antes de pausar el entorno.

   ```powershell
   docker compose --profile mail build app mail-worker nginx
   ```

2. Pausa Nginx, PHP y el worker para estabilizar las escrituras. Conserva Mailpit y MariaDB activos. Define `$directorioPrivado` como una carpeta local restringida y excluida de Git. Guarda también `storage` y los archivos privados conforme a la guía de Docker.

   ```powershell
   docker compose --profile mail stop nginx app mail-worker
   if ($LASTEXITCODE -ne 0) { throw 'Falló la pausa de servicios.' }
   $nombreRespaldo43 = 'aula-verde-issue43-' + (Get-Date -Format 'yyyyMMdd-HHmmss') + '.sql'
   $rutaRespaldo43 = Join-Path $directorioPrivado $nombreRespaldo43
   docker compose exec -T -e "RESPALDO_ISSUE43=$nombreRespaldo43" db sh -ec 'umask 077; export MYSQL_PWD=$MARIADB_ROOT_PASSWORD; mariadb-dump --no-defaults --user=root --single-transaction --quick --no-tablespaces --hex-blob --routines --events --triggers aula_verde >"/tmp/$RESPALDO_ISSUE43"'
   if ($LASTEXITCODE -ne 0) { throw 'Falló el volcado.' }
   docker compose cp "db:/tmp/$nombreRespaldo43" $rutaRespaldo43
   if ($LASTEXITCODE -ne 0) { throw 'Falló la copia del respaldo.' }
   Get-FileHash -LiteralPath $rutaRespaldo43 -Algorithm SHA256
   ```

   Verifica la restauración del SQL en un proyecto MariaDB independiente que no monte el volumen principal. Coteja conteos y definiciones de los triggers. Conserva los respaldos anteriores. [Respaldo y restauración local](DOCKER.md#respaldo-y-restauración-local)

3. Comprueba la conexión efectiva con la imagen nueva. Revisa cada código de salida. Ejecuta la migración solo cuando correspondan la base y los pendientes esperados. Sobre el estado transferido, el registro de migraciones pasa de 37 a 39. Coteja los datos de negocio y las definiciones de `recuperar_usuario_actualizado` y `recuperar_usuario_eliminado` tras aplicar las migraciones.

   ```powershell
   docker compose run --rm --no-deps -T app php scripts/check-mariadb.php
   docker compose run --rm --no-deps -T app php artisan migrate:status
   docker compose run --rm --no-deps -T app php artisan migrate --force
   docker compose run --rm --no-deps -T app php artisan migrate:status
   ```

   Ante un error, conserva los servicios en pausa y determina qué cambios confirmó MariaDB. Ensaya la recuperación en otro volumen a partir del respaldo verificado. Las reversiones de estas migraciones se bloquean tras utilizar la inicialización o revocación. Cualquier restauración posterior debe mantener invalidados los accesos revocados desde el punto de respaldo.

4. Arranca los servicios con las imágenes validadas. Comprueba el portal y el worker. Si Nginx conserva una dirección anterior de PHP y responde 502, reinicia únicamente Nginx y vuelve a consultar el endpoint de salud.

   ```powershell
   docker compose --profile mail up -d --no-build --wait app mail-worker nginx
   docker compose ps
   Invoke-WebRequest -Uri http://localhost:8080/up -UseBasicParsing
   ```

5. Un operador autorizado crea la primera cuenta real en una terminal interactiva. Introduce una identidad propia, un correo disponible y una contraseña segura en los campos enmascarados. Entra desde `http://localhost:8080/login`, abre **Mi cuenta → Administración global** y comprueba el registro de alta en la bitácora.

   ```powershell
   docker compose exec app php artisan aula-verde:crear-primer-superadministrador --base=aula_verde --host=db --puerto=3306
   ```

## Pendientes de producción

- Habilitar el aprovisionamiento por invitación en una ventana autorizada, tras verificar el relay. La instalación ya tiene su migración; el cambio de la opción se describe al final de la [actualización de la Issue #57](DOCKER.md#actualizar-docker-principal-de-39-a-40-migraciones). El alta inicial de Superadministrador se realiza por consola.
- Confirmar HTTPS, cookies seguras y sesiones de base de datos en la misma conexión que las cuentas. Ensayar tiempos de bloqueo, respaldo y restauración con el volumen real antes de programar la actualización.
- Validar el envío real de recuperación en el relay aprobado, incluido el MIME recibido, el código sin enlaces y la ausencia de seguimiento según el procedimiento operativo. [Guía de despliegue](DESPLIEGUE_PRODUCCION.md#smtp-y-worker-de-correo)
- Aprobar un procedimiento de recuperación de acceso global y la designación de responsables adicionales. La marca de inicialización mantiene cerrada el alta por consola si se pierde el último acceso.
- Definir retención y responsables de acceso a respaldos y bitácora. Los motivos pueden contener información restringida de gestión.
