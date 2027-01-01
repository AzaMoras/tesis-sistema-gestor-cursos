# Aula Verde en Hostinger

Esta guía cubre la actualización de [aulaverde.tech](https://aulaverde.tech) y la instalación en un servidor nuevo. Los comandos asumen Linux, Docker Compose y una cuenta operadora autorizada. Si tu cuenta necesita `sudo` para Docker, abre antes una sesión con `sudo -s`: anteponer `sudo` a cada comando descarta las variables que usan estos bloques.

## Estado de la instalación

| Aspecto | Dato | Cómo se conoce |
| --- | --- | --- |
| Versión desplegada | Código `4e4ad6c`, MariaDB 11.8.9 | Despliegue del 31 de diciembre de 2026 |
| Servicios | `app`, `nginx`, `db`, `scheduler` y `mail-worker`, activos | Revisión del servidor, 31 de diciembre de 2026 |
| Migraciones | 51 | Revisión del servidor, 31 de diciembre de 2026 |
| Publicaciones | `41ede30`, de 46 a 51 migraciones, con 27 segundos sin servicio. Después `4e4ad6c`, sin migraciones, con una interrupción menor de 5 segundos | Despliegues del 31 de diciembre de 2026 |
| Archivos de Compose | `app`, `nginx`, `scheduler` y `mail-worker` usan `compose.rc.2.yaml`. `db` se creó con `compose.prod.yaml` | Consulta en el servidor, 29 de diciembre de 2026 |
| Dirección de origen | IPv4 llega con una dirección distinta de la de Docker. IPv6 llega con la puerta de enlace de Docker, por lo que se retiró el registro AAAA como medida provisional. La configuración para IPv6 está en `main`, sin activar. [Issue #70](DESPLIEGUE_PRODUCCION.md#ip-de-origen-y-límites) | Pruebas controladas en el servidor, 29 de diciembre de 2026 |
| Funciones habilitadas | Verificación de correo, pagos simulados, lista de espera y requisitos documentales | Consulta en el servidor, 26 de diciembre de 2026 |
| Tareas programadas | `recuperacion:limpiar`, `lista-espera:procesar` y `vigencia:recordar` se ejecutan con su frecuencia prevista | Registros del servidor, 31 de diciembre de 2026 |
| Registro público | `GET /register` responde 200 | Consulta pública, 29 de diciembre de 2026 |
| Certificado | Renovación con `webroot` y recarga de Nginx. Simulacro correcto. Vence el 18 de marzo de 2027 | Revisión del servidor, 31 de diciembre de 2026 |

### Comprobaciones en producción

Se hicieron el 31 de diciembre de 2026 sobre `41ede30`, con cuentas y cursos de prueba. **No son resultados de participantes reales.** El código `4e4ad6c` solo cambia el guardado de ediciones con mínimos vacíos.

| Comprobación | Resultado |
| --- | --- |
| Acceso y permisos de los cinco roles y del visitante | 48 comprobaciones correctas |
| Correo real | Verificación y recuperación correctas. La contraseña anterior quedó rechazada |
| Inscripción gratuita, aula, evaluación y constancia | Correctas. La constancia se deniega antes de acreditar |
| Requisito documental y pago simulado | Correctos, sin cargo monetario |
| Lista de espera y cancelación | Correctas |
| Aviso de vencimiento | Creado por la tarea programada |
| Datos anteriores | Ningún registro de negocio cambió |
| Ediciones con mínimos vacíos, sobre `4e4ad6c` | Correctas, en una transacción que se deshizo |

Los recorridos de inscripción a cancelación suman 79 comprobaciones. Los cursos de prueba quedaron desactivados. Sus dos inscripciones confirmadas, dos canceladas, un pago simulado y una constancia permanecen como historial y cuentan en los reportes.

Límites de estas comprobaciones:

- Producción tiene una sola institución. La separación entre instituciones se comprobó en las pruebas automatizadas.
- El instructor publicó una actividad. La entrega la calificó el administrador.
- El respaldo se restauró en un entorno aislado del mismo servidor, no en otro equipo.
- La primera renovación real del certificado se espera en febrero de 2027.

## Actualización de la instalación existente

Este procedimiento describe la actualización de `d73659d` a una versión con 51 migraciones, **ya ejecutada el 31 de diciembre de 2026**. Se conserva como referencia para una instalación anterior. Añade cinco migraciones y no cambia las variables de entorno. `compose.prod.yaml` y `nginx/production.conf` solo cambian para admitir IPv6. Durante la actualización se conservan los archivos del servidor. [IPv6 se activa después, por separado](DESPLIEGUE_PRODUCCION.md#activar-ipv6-en-una-instalación-existente).

Para una versión sin migraciones nuevas, construye las imágenes (paso 3), haz el [respaldo](#respaldo), cambia `AULA_RELEASE` y recrea primero `app` y después `nginx`, `scheduler` y `mail-worker`. En ese caso, volver atrás solo exige recuperar la etiqueta anterior.

> **El código anterior no funciona con el esquema nuevo.** La primera migración elimina `cursos.institucion_id`. Después de migrar, volver atrás exige restaurar el respaldo junto con las imágenes anteriores. Cambiar solo la etiqueta no basta.

Usa la misma sesión de Bash en todos los pasos y pega cada bloque completo. Los bloques entre paréntesis se detienen en el primer error. **Si no aparece su mensaje final en mayúsculas, no continúes.**

### 1. Identificar la instalación

Este paso solo lee. Sustituye el nombre del proyecto por el que muestra `docker compose ls`.

```bash
proyecto=NOMBRE_DEL_PROYECTO
sitio=https://aulaverde.tech
docker ps --filter label=com.docker.compose.project="$proyecto" \
  --format '{{.Label "com.docker.compose.service"}} | {{.Image}} | {{.Label "com.docker.compose.project.config_files"}}'
```

**Interpreta con cuidado la lista de archivos.** `docker compose ls` reúne los de todos los contenedores del proyecto. Si muestra dos, puede que se usen juntos o que cada contenedor se haya creado con uno distinto. La salida anterior lo aclara, porque muestra los de cada servicio.

El bloque siguiente toma los archivos registrados en `nginx` y los usa en el mismo orden. Nginx es el último servicio que se recrea y el único que añade `compose.ipv6.yaml`:

```bash
nginx_id=$(docker ps -aq --filter label=com.docker.compose.project="$proyecto" --filter label=com.docker.compose.service=nginx --filter label=com.docker.compose.oneoff=False)
directorio=$(docker inspect --format '{{index .Config.Labels "com.docker.compose.project.working_dir"}}' "$nginx_id")
registrados=$(docker inspect --format '{{index .Config.Labels "com.docker.compose.project.config_files"}}' "$nginx_id")
cd "$directorio"
IFS=, read -r -a rutas <<< "$registrados"
archivos=()
for ruta in "${rutas[@]}"; do archivos+=(-f "$ruta"); done
version=.docker/production/release.env
dc() { docker compose -p "$proyecto" --project-directory "$directorio" --env-file "$version" "${archivos[@]}" "$@"; }
(
set -euo pipefail
printf 'archivo: %s\n' "${rutas[@]}"
dc config --quiet
dc --profile mail ps --format 'table {{.Service}}\t{{.Image}}\t{{.Status}}'
grep '^AULA_RELEASE=' "$version"
dc exec -T app php artisan migrate:status | grep -c Ran
df -h .
echo 'INSTALACIÓN IDENTIFICADA'
) < /dev/null
```

- `app`, `nginx`, `scheduler` y `mail-worker` deben mostrar los mismos archivos, salvo `compose.ipv6.yaml`, que puede aparecer solo en `nginx`. Si hay otra diferencia, aclara el motivo antes de seguir. `db` puede conservar otro, porque las actualizaciones no la recrean.
- La etiqueta de `release.env` debe coincidir con la imagen de `app`.
- Deben contarse 46 migraciones.

### 2. Comprobar los datos

Las tres primeras migraciones se detienen si encuentran registros inconsistentes. Además, las actividades solo admiten 100 puntos como máximo (RN-EVA-11). Esta consulta de solo lectura cuenta ambos casos antes del corte:

```bash
dc exec -T db sh -ec 'export MYSQL_PWD="$MARIADB_PASSWORD"
  exec mariadb --protocol=tcp --skip-ssl --host=127.0.0.1 --user="$MARIADB_USER" --table "$MARIADB_DATABASE"' <<'SQL'
START TRANSACTION READ ONLY;
SELECT VERSION() AS mariadb, UTC_TIMESTAMP() AS hora_utc, (SELECT COUNT(*) FROM migrations) AS migraciones;
SELECT 'cursos' AS control, COUNT(*) AS discrepancias
FROM cursos c LEFT JOIN categorias_curso k ON k.id = c.categoria_id LEFT JOIN instituciones i ON i.id = k.institucion_id
WHERE i.id IS NULL OR c.institucion_id IS NULL OR c.institucion_id <> k.institucion_id
UNION ALL
SELECT 'actividades', COUNT(*)
FROM actividades a LEFT JOIN cursos c ON c.id = a.curso_id LEFT JOIN modulos_curso m ON m.id = a.modulo_id
  LEFT JOIN grupos g ON g.id = a.grupo_id LEFT JOIN ediciones e ON e.id = g.edicion_id
WHERE (a.curso_id IS NULL AND a.modulo_id IS NULL AND a.grupo_id IS NULL)
  OR (a.curso_id IS NOT NULL AND c.id IS NULL)
  OR (a.modulo_id IS NOT NULL AND (m.id IS NULL OR m.curso_id <> a.curso_id))
  OR (a.grupo_id IS NOT NULL AND (e.id IS NULL OR e.curso_id <> a.curso_id))
  OR m.curso_id <> e.curso_id
UNION ALL
SELECT 'invitaciones', COUNT(*)
FROM invitaciones_cuenta v LEFT JOIN usuario_rol a ON a.id = v.asignacion_id LEFT JOIN users u ON u.id = COALESCE(a.user_id, v.user_id)
WHERE u.id IS NULL OR (v.asignacion_id IS NOT NULL AND (a.id IS NULL OR a.user_id <> v.user_id))
UNION ALL
SELECT 'escala', COUNT(*) FROM actividades WHERE puntaje_maximo <> 100;
SELECT (SELECT COUNT(*) FROM users) AS usuarios, (SELECT COUNT(*) FROM cursos) AS cursos, (SELECT COUNT(*) FROM inscripciones) AS inscripciones,
  (SELECT COUNT(*) FROM actividades) AS actividades, (SELECT COUNT(*) FROM entregas) AS entregas, (SELECT COUNT(*) FROM invitaciones_cuenta) AS invitaciones,
  (SELECT COUNT(*) FROM constancias) AS constancias, (SELECT COUNT(*) FROM lista_espera) AS lista_espera, (SELECT COUNT(*) FROM jobs) AS correos_en_cola;
ROLLBACK;
SQL
```

Los cuatro resultados deben ser `0`. Si alguno no lo es, detente y no corrijas datos: conserva la salida e investígala con el equipo.

### 3. Construir la versión nueva

Usa el identificador completo de la revisión aprobada. Las imágenes llevan una etiqueta propia y las anteriores se conservan.

```bash
sha=SHA_COMPLETO_APROBADO
nueva="main-${sha:0:12}"
fuente=$(mktemp -d)
(
set -euo pipefail
git clone --no-checkout https://github.com/AzaMoras/tesis-sistema-gestor-cursos.git "$fuente/repo"
git -C "$fuente/repo" merge-base --is-ancestor "$sha" origin/main
mkdir "$fuente/codigo"
git -C "$fuente/repo" archive "$sha" | tar -x -C "$fuente/codigo"
docker build --target production -t "aula-verde-app:$nueva" "$fuente/codigo"
docker build --target nginx -t "aula-verde-nginx:$nueva" "$fuente/codigo"
docker image inspect "aula-verde-app:$nueva" "aula-verde-nginx:$nueva" --format '{{.Id}}'
echo 'IMÁGENES CONSTRUIDAS'
) < /dev/null
```

### 4. Ensayar con un respaldo reciente

Esta copia se toma **sin detener el sitio** y sirve solo para el ensayo. El volcado es coherente por sí mismo, pero los archivos se copian unos segundos después. El corte exige un respaldo nuevo con los servicios detenidos.

```bash
umask 077
install -d -m 0700 backups
respaldo=$(mktemp -d "$PWD/backups/ensayo.XXXXXXXX")
(
set -euo pipefail
dc exec -T db sh -ec 'export MYSQL_PWD="$MARIADB_ROOT_PASSWORD"
  exec mariadb-dump -uroot --single-transaction --quick --no-tablespaces --triggers --routines --events --hex-blob --default-character-set=utf8mb4 "$MARIADB_DATABASE"' > "$respaldo/database.sql"
dc exec -T app tar -C /var/www/html/storage -czf - app > "$respaldo/storage.tar.gz"
tail -n 1 "$respaldo/database.sql" | grep 'Dump completed'
tar -tzf "$respaldo/storage.tar.gz" >/dev/null && echo 'archivos legibles'
(cd "$respaldo" && sha256sum database.sql storage.tar.gz > SHA256SUMS && sha256sum -c SHA256SUMS)
echo 'COPIA DE ENSAYO VERIFICADA'
) < /dev/null
```

Restaura la copia en un proyecto separado. Antes de crear nada, comprueba que ese proyecto no existe y que no apunta a los volúmenes ni a las redes de producción:

```bash
ensayo="$proyecto-ensayo"
dr() { AULA_RELEASE="$nueva" docker compose -p "$ensayo" --project-directory "$directorio" --env-file "$version" "${archivos[@]}" "$@"; }
docker volume ls -q --filter label=com.docker.compose.project="$ensayo"
dr config | grep -E '^ +name: '
```

La primera orden no debe mostrar nada. Los cuatro nombres de la segunda deben empezar por el nombre del proyecto de ensayo. Si no es así, detente.

```bash
contar() { dr exec -T db sh -ec 'export MYSQL_PWD="$MARIADB_ROOT_PASSWORD"
  q() { mariadb -uroot -N "$MARIADB_DATABASE" -e "$1"; }
  for t in $(q "SHOW TABLES"); do echo "$t $(q "SELECT COUNT(*) FROM \`$t\`")"; done'; }
(
set -euo pipefail
dr up -d --wait db
dr exec -T db sh -ec 'export MYSQL_PWD="$MARIADB_ROOT_PASSWORD"
  exec mariadb -uroot "$MARIADB_DATABASE"' < "$respaldo/database.sql"
dr run -T --rm --no-deps --entrypoint tar app -C /var/www/html/storage -xzf - < "$respaldo/storage.tar.gz"
contar > "$respaldo/filas-46.txt"
dr run -T --rm --no-deps app php artisan migrate --force --no-interaction
contar > "$respaldo/filas-51.txt"
dr run -T --rm --no-deps app php artisan migrate:status | grep -cE 'Ran *$'
diff "$respaldo/filas-46.txt" "$respaldo/filas-51.txt" || true
dr exec -T db sh -ec 'export MYSQL_PWD="$MARIADB_ROOT_PASSWORD"
  exec mariadb -uroot --table "$MARIADB_DATABASE" -e "
    SELECT (SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE()) AS tablas,
      (SELECT COUNT(*) FROM information_schema.REFERENTIAL_CONSTRAINTS WHERE CONSTRAINT_SCHEMA = DATABASE()) AS claves_foraneas,
      (SELECT COUNT(*) FROM information_schema.TRIGGERS WHERE TRIGGER_SCHEMA = DATABASE()) AS disparadores,
      (SELECT COUNT(*) FROM actividades WHERE puntaje_maximo <> 100) AS actividades_otro_maximo,
      (SELECT COUNT(*) FROM actividad_versiones WHERE puntaje_maximo <> 100) AS versiones_otro_maximo"'
echo 'ENSAYO TERMINADO'
) < /dev/null
```

Resultado esperado:

- 51 migraciones, 51 tablas, 73 claves foráneas y 23 disparadores.
- Las únicas diferencias de filas son `migrations`, de 46 a 51, y seis tablas nuevas vacías.
- `actividades_otro_maximo` y `versiones_otro_maximo` en `0`. Con otro valor, no continúes con el corte.

No inicies `nginx`, `scheduler` ni `mail-worker` en el proyecto de ensayo: procesarían ofertas y correos de la copia. Para terminar, `dr down` retira los contenedores y conserva los volúmenes, que contienen datos reales. Protégelos y acuerda cuándo eliminarlos.

### 5. Corte

Requiere autorización y el ensayo anterior correcto. Toma un respaldo nuevo con el [apartado de respaldo](#respaldo). Los servicios quedan detenidos al terminar. Después aplica la versión:

```bash
(
set -euo pipefail
cp -p "$version" "$respaldo/release.env"
sed -i "s/^AULA_RELEASE=.*/AULA_RELEASE=$nueva/" "$version"
dc config --quiet
dc run -T --rm --no-deps app php artisan migrate --force --no-interaction
dc run -T --rm --no-deps app php artisan migrate:status
dc up -d --no-build --no-deps --wait app
dc exec -T app php artisan optimize
dc run -T --rm --no-deps nginx nginx -t
dc up -d --no-build --no-deps --force-recreate --wait nginx
dc up -d --no-build --no-deps --force-recreate --wait scheduler
dc --profile mail up -d --no-build --no-deps --force-recreate --wait mail-worker
dc --profile mail ps
echo 'VERSIÓN APLICADA'
) < /dev/null
```

**No omitas la última orden `up`.** El trabajador de correo pertenece al perfil `mail` y no se inicia con los demás servicios. Sin él, los correos de recuperación e invitaciones quedan en la cola sin enviarse.

### 6. Comprobar

```bash
(
set -euo pipefail
curl -fsS -o /dev/null -w 'up %{http_code}\n' "$sitio/up"
curl -fsS -o /dev/null -w 'cursos %{http_code}\n' "$sitio/cursos"
curl -fsS -o /dev/null -w 'login %{http_code}\n' "$sitio/login"
curl -sS -o /dev/null -w 'registro %{http_code}\n' "$sitio/register"
dc --profile mail ps --format 'table {{.Service}}\t{{.Image}}\t{{.Status}}'
dc exec -T app php artisan migrate:status | grep -c Ran
dc logs --since 5m scheduler mail-worker
echo 'COMPROBACIONES TERMINADAS'
) < /dev/null
```

- Los cinco servicios deben estar activos. `app`, `nginx`, `scheduler` y `mail-worker` deben usar la etiqueta nueva.
- El registro debe responder igual que antes del corte.
- Con cuentas autorizadas, comprueba el acceso de los cinco roles, una recuperación de contraseña con entrega real, la lista de espera y un requisito documental.

### 7. Volver a la versión anterior

**Antes de migrar.** Recupera la etiqueta y vuelve a crear los servicios:

```bash
(
set -euo pipefail
cp -p "$respaldo/release.env" "$version"
dc up -d --no-build --no-deps --force-recreate --wait app
dc exec -T app php artisan optimize
dc --profile mail up -d --no-build --no-deps --force-recreate --wait nginx scheduler mail-worker
echo 'VERSIÓN ANTERIOR ACTIVA'
) < /dev/null
```

**Después de migrar.** Restaura el respaldo en volúmenes nuevos y conserva los actuales para analizarlos. Se pierden las escrituras posteriores al respaldo, así que acuerda antes cómo recuperarlas.

```bash
recuperado="$proyecto-recuperado"
dv() { docker compose -p "$recuperado" --project-directory "$directorio" --env-file "$version" "${archivos[@]}" "$@"; }
(
set -euo pipefail
dc --profile mail stop nginx scheduler mail-worker app db
cp -p "$respaldo/release.env" "$version"
(cd "$respaldo" && sha256sum -c SHA256SUMS)
dv up -d --wait db
dv exec -T db sh -ec 'export MYSQL_PWD="$MARIADB_ROOT_PASSWORD"
  exec mariadb -uroot "$MARIADB_DATABASE"' < "$respaldo/database.sql"
dv run -T --rm --no-deps --entrypoint tar app -C /var/www/html/storage -xzf - < "$respaldo/storage.tar.gz"
dv run -T --rm --no-deps app php artisan migrate:status
dv down
cat > compose.recuperado.yaml <<YAML
volumes:
  storage:
    name: ${recuperado}_storage
    external: true
  mariadb:
    name: ${recuperado}_mariadb
    external: true
YAML
echo 'RESPALDO RESTAURADO'
) < /dev/null
```

Solo si aparece el mensaje, activa los volúmenes recuperados:

```bash
archivos+=(-f compose.recuperado.yaml)
(
set -euo pipefail
dc config --quiet
dc --profile mail up -d --no-build --force-recreate --wait
dc exec -T app php artisan optimize
echo 'VERSIÓN ANTERIOR ACTIVA'
) < /dev/null
```

`dv down` se ejecuta sin `-v` para conservar los volúmenes recuperados. Compose puede avisar de que los volúmenes originales no coinciden con el archivo: es lo esperado. Repite las comprobaciones del paso 6. Desde ese momento añade siempre ese archivo a los anteriores: sin `compose.recuperado.yaml`, los servicios volverían a los volúmenes descartados.

## Respaldo

Detiene los servicios que escriben y guarda juntos la base y los archivos. Usa la función `dc` del paso 1.

```bash
umask 077
install -d -m 0700 backups
respaldo=$(mktemp -d "$PWD/backups/produccion.XXXXXXXX")
(
set -euo pipefail
dc --profile mail stop nginx scheduler mail-worker app
dc exec -T db sh -ec 'export MYSQL_PWD="$MARIADB_ROOT_PASSWORD"
  exec mariadb-dump -uroot --single-transaction --quick --no-tablespaces --triggers --routines --events --hex-blob --default-character-set=utf8mb4 "$MARIADB_DATABASE"' > "$respaldo/database.sql"
dc run -T --rm --no-deps --entrypoint tar app -C /var/www/html/storage -czf - app > "$respaldo/storage.tar.gz"
tail -n 1 "$respaldo/database.sql" | grep 'Dump completed'
tar -tzf "$respaldo/storage.tar.gz" >/dev/null
(cd "$respaldo" && sha256sum database.sql storage.tar.gz > SHA256SUMS && sha256sum -c SHA256SUMS)
echo 'RESPALDO VERIFICADO'
) < /dev/null
```

Guarda una copia cifrada fuera del servidor, junto con los archivos privados y la clave de la aplicación. El usuario `aula_app` debe existir en la base de destino, porque los disparadores se crean con esa cuenta.

Si no vas a continuar con el corte, reanuda los mismos contenedores, incluido el correo:

```bash
dc --profile mail start app scheduler mail-worker nginx
```

## Primera instalación

Este apartado es para un servidor nuevo, con un dominio dedicado y los puertos TCP 80 y 443 libres. Coloca una copia de la versión aprobada en `/srv/aula-verde`. No lo uses sobre la instalación existente. Instalar una plantilla de Hostinger reemplaza el sistema operativo del VPS. [Plantilla Docker de Hostinger](https://www.hostinger.com/support/8306612-how-to-use-the-docker-vps-template-at-hostinger/)

Instala Certbot en el VPS autorizado. Ajusta `AULA_DOMAIN` al FQDN publicado en DNS y `AULA_RELEASE` a una etiqueta única para esa versión, y conserva la misma ruta del proyecto para la renovación. El ejemplo usa tres redes de Compose y publica exclusivamente los puertos de Nginx, en IPv4 e IPv6.

```sh
cd /srv/aula-verde
docker version
docker compose version
sudo apt-get update
sudo apt-get install -y certbot
umask 077
docker run --rm --user "$(id -u):$(id -g)" -v "$PWD:/workspace" -w /workspace \
  php:8.4-cli-bookworm php scripts/docker-init.php --production
AULA_DOMAIN=aula.example.org
AULA_RELEASE=ETIQUETA_DE_LA_VERSION
printf 'AULA_DOMAIN=%s\nAULA_RELEASE=%s\n' "$AULA_DOMAIN" "$AULA_RELEASE" > .docker/production/release.env
sed "s/aula[.]invalid/$AULA_DOMAIN/g" nginx/production.conf > .docker/production/nginx.conf
install -d -m 0755 .docker/production/acme
${EDITOR:-vi} .docker/production/app-mariadb.env
```

En el editor privado usa `APP_URL=https://` seguido del dominio, sin barra final. Conserva la clave creada durante el aprovisionamiento. Configura explícitamente `MAIL_MAILER=array`, `ACCOUNT_INVITATIONS_ENABLED=false`, `PASSWORD_RECOVERY_ENABLED=false` y `EMAIL_VERIFICATION_ENABLED=false`. El registro de participantes permite iniciar sesión al terminar el alta. La recuperación y el envío de invitaciones estarán indisponibles hasta validar SMTP, remitente y entrega real. Conserva las contraseñas, `APP_KEY` y la configuración TLS en un respaldo administrativo cifrado.

```sh
cd /srv/aula-verde
dc() { docker compose --env-file .docker/production/release.env -f compose.prod.yaml "$@"; }
sudo certbot certonly --standalone --cert-name "$AULA_DOMAIN" -d "$AULA_DOMAIN"
sudo install -o root -g root -m 0750 scripts/install-production-certificate.sh /usr/local/sbin/aula-install-certificate
sudo env "RENEWED_LINEAGE=/etc/letsencrypt/live/$AULA_DOMAIN" /usr/local/sbin/aula-install-certificate "$PWD" initial
dc config --quiet
dc build app nginx
dc up -d --no-build --wait db
dc run --rm --no-deps app php artisan migrate --force --no-interaction
dc run --rm --no-deps app php artisan migrate:status
dc up -d --no-build --wait app
dc exec -T app php artisan optimize
dc exec -T app php artisan schedule:list
dc run --rm --no-deps nginx nginx -t
dc up -d --no-build --wait nginx scheduler
dc ps
curl -fsS "https://$AULA_DOMAIN/up"
curl -sI "http://$AULA_DOMAIN/"
sudo certbot reconfigure --cert-name "$AULA_DOMAIN" --webroot --webroot-path "$PWD/.docker/production/acme"
sudo certbot renew --cert-name "$AULA_DOMAIN" --dry-run
```

Elige `LISTA_ESPERA_ENABLED=true` y `REQUISITOS_DOCUMENTALES_ENABLED=true` en el archivo privado únicamente al aprovisionar los perfiles autorizados y probar sus recorridos. Usa `PAGOS_SIMULADOS_ENABLED=true` exclusivamente en la instalación de evaluación donde se ha acordado el pago simulado. Los tres valores predeterminados son `false`. Después de cada cambio ejecuta `dc up -d --force-recreate --no-build --wait app scheduler` y recrea Nginx con `dc up -d --no-deps --force-recreate --no-build --wait nginx`. Una sola instancia de `scheduler` ejecuta las tareas programadas y usa el almacén de bloqueos de MariaDB. Si la instalación ya ejecuta `schedule:run` en cron, migra ese cron al servicio de Compose durante la ventana de mantenimiento.

Conserva únicamente el rol global del Superadministrador en la cuenta creada por el operador. Para un VPS nuevo el operador puede utilizar `dc exec app php artisan aula-verde:crear-primer-superadministrador --help` y ejecutar el comando interactivo siguiendo la matriz de perfiles. El perfil `mail` queda apagado hasta validar el canal SMTP. Después, inicia el trabajador con `dc --profile mail up -d --no-build --wait mail-worker`. Configura también la renovación del certificado con el [gancho de la guía general](DESPLIEGUE_PRODUCCION.md#https-csrf-y-arranque). [Matriz de perfiles y aprovisionamiento](SUPERADMINISTRACION_GLOBAL.md)

## Demostración aislada

La instalación ficticia usa proyecto Compose, dominio, volúmenes y clave de aplicación propios. La configuración de MariaDB de esa instalación debe usar base `aula_demo_seeder` y cuenta `aula_demo`, con privilegios sobre esa base únicamente. El seeder se ejecuta tras `migrate`, antes de crear usuarios reales. Mantén la instancia y las contraseñas bajo control de los evaluadores.

```sh
umask 077
credenciales=$(mktemp "$HOME/aula-demo.XXXXXXXX")
dc run -T --rm --no-deps app php -r '
$aliases = ["admin", "admin-horizonte", "coordinacion", "instructor1", "instructor2", "participante1", "participante2", "participante3", "participante4"];
$claves = [];
foreach ($aliases as $alias) { $claves[$alias] = bin2hex(random_bytes(24)); }
echo json_encode($claves, JSON_THROW_ON_ERROR), PHP_EOL;
' > "$credenciales"
dc run -T --rm --no-deps -e AULA_VERDE_DEMO_SEED=1 -e AULA_VERDE_DEMO_STANDALONE=1 \
  app php artisan db:seed --class=DemostracionSeeder --force --no-interaction < "$credenciales"
```

Entrega cada clave ficticia por un canal privado. El seeder usa direcciones `@aula-verde-seeder.example.test`, crea roles institucionales, oferta y registros ficticios, y excluye al Superadministrador. Si se ejecuta nuevamente, conserva los datos y las claves con que se inició la instalación. La entrada con claves se suministra por stdin y permanece fuera del repositorio y del entorno de proceso.
