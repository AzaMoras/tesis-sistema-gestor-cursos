# Despliegue de Aula Verde en producción

Esta guía explica la configuración general de producción. Para actualizar o recuperar la instalación de aulaverde.tech, usa la [guía de Hostinger](RELEASE_HOSTINGER.md), que contiene los comandos ensayados.

## Alcance e integración

> **Apartado histórico.** Explica cómo se reunieron las fases 07B, 08A y 08B, que ya están en `main`. Para una instalación nueva, empieza en [Arquitectura y servidor](#arquitectura-y-servidor).

Esta guía parte de una versión revisada que reúne 07B, 08A y 08B. La rama de 08B conserva la base PostgreSQL que ya tenía el repositorio hasta integrar 08A. Antes de preparar datos o arrancar servicios, comprueba que el Compose integrado contiene MariaDB y que los archivos privados terminan en `-mariadb.env`.

| Archivo o conjunto | Reconciliación |
| --- | --- |
| `compose.prod.yaml` | Conservar de 08A la imagen, usuario, arranque, comprobación de salud y volumen `mariadb`; los dos `env_file` de MariaDB; las dependencias y la red `database` interna. Añadir de 08B las etiquetas de versión, `AULA_PRODUCTION`, `AULA_DOMAIN`, los montajes de Nginx, la sonda local y `logging: *production-logging` en los tres servicios. |
| `.env.production.example` | Conservar de 08A el driver, host, puerto, socket, juego de caracteres y colación de MariaDB. Conservar de 08B las opciones de cookie, verificación de correo y `MAIL_MAILER=array`. |
| `Dockerfile`, `scripts/docker-init.php`, `config/database.php`, `compose.yaml`, `compose.test.yaml`, scripts y pruebas de BD, `docs/DOCKER.md` | Integrar los cambios de 08A. Mantener el Dockerfile que copia el repositorio y ejecuta `docker/entrypoint.sh`, que ahora llama a la validación de 08B. Revisar las instrucciones anteriores de producción en `docs/DOCKER.md` y remitir a esta guía para HTTPS y operación. |
| `bootstrap/app.php`, `app/Exceptions/`, `resources/views/errors/` y pruebas de error | Integrar 07B. Conservar el manejador HTML/JSON y la ruta de salud `/up`. La configuración FastCGI de 08B entrega las respuestas de Laravel, incluidos sus errores. |

Si existe una instalación PostgreSQL con datos, ensaya primero el procedimiento de [transferencia de 08A](TRANSFERENCIA_POSTGRESQL_MARIADB.md) en un entorno aislado. Conserva la clave original y los volúmenes existentes durante la transferencia. La inicialización de una instalación nueva y la importación de una instalación existente son procedimientos distintos.

## Arquitectura y servidor

El navegador llega directamente a Nginx, que termina HTTPS y sirve los archivos estáticos de `public`. Las conexiones externas entran por la red `edge`, en IPv4 e IPv6. Nginx entrega las rutas dinámicas a PHP 8.4-FPM por `app:9000` en la red `web`. Laravel se conecta a `db:3306` por la red interna `database`. Solo Nginx publica puertos, 80 y 443. El volumen `storage` conserva archivos de Laravel y el volumen `mariadb` conserva la base de datos.

| Recurso | Mínimo orientativo para carga baja | Recomendado para comenzar |
| --- | --- | --- |
| CPU, RAM | 2 vCPU y 4 GiB | 4 vCPU y 8 GiB si también se construyen imágenes en el VPS |
| Disco SSD | 30 GiB libres | 80 GiB o más según archivos, BD, imágenes y retención |
| Plataforma | Linux de 64 bits mantenido y Docker Engine con Compose v2 o posterior | VPS dedicado, almacenamiento de respaldo cifrado fuera del host y monitoreo externo |
| Red | Dominio público, DNS, TCP 80/443 y salida a registros, repositorios y CA | SSH con llave, restringido a IP administrativa o VPN, y sincronización horaria |

Valida estos tamaños con la carga y el volumen de archivos previstos. Usa una cuenta operadora autorizada para Docker, que concede control equivalente a root. En el firewall del VPS y del proveedor expón únicamente HTTP/HTTPS y el acceso administrativo elegido. Comprueba la exposición desde otra red, ya que las reglas de publicación de Docker interactúan con el firewall local. Mantén restringidos el socket y la API de Docker.

## Preparación de una instalación nueva

1. Coloca la versión integrada en una ruta estable y controlada por administradores, por ejemplo `/srv/aula-verde`. Instala Docker/Compose, Certbot con los plugins standalone y webroot, y herramientas GNU para archivos, archivado y verificación. Configura DNS A y, si hay conectividad IPv6 de extremo a extremo, AAAA.
2. Desde la raíz del proyecto, crea la configuración privada de 08A una sola vez. Si el host carece de PHP 8.4, el comando alternativo usa un contenedor temporal con una cuenta sin privilegios y escribe como el operador.

```sh
umask 077
php scripts/docker-init.php --production
# Alternativa al comando anterior
docker run --rm --user "$(id -u):$(id -g)" -v "$PWD:/workspace" -w /workspace \
  php:8.4-cli-bookworm php scripts/docker-init.php --production
```

3. Mantén `.docker/production` en modo 0700 y los dos archivos `*-mariadb.env` en 0600. Edita `app-mariadb.env` con un editor privado. Define `APP_ENV=production`, `APP_DEBUG=false` y `APP_URL=https://<dominio>` sin barra final. Conserva la `APP_KEY` de 32 bytes generada por el inicializador y las credenciales de BD coordinadas por 08A. Configura `SESSION_SECURE_COOKIE=true`, `SESSION_HTTP_ONLY=true`, `SESSION_SAME_SITE=lax`, `SESSION_DRIVER=database` y deja `SESSION_DOMAIN` sin definir para usar una cookie del host. Usa `LOG_CHANNEL=stderr`, `LOG_LEVEL=warning`, `MAIL_MAILER=array`, `PASSWORD_RECOVERY_ENABLED=false` y `EMAIL_VERIFICATION_ENABLED=false` mientras falte SMTP. Si migras mediante `--from-postgres`, agrega explícitamente estos ajustes al archivo generado.
4. Guarda una copia cifrada de la clave y los archivos privados, con acceso auditado. Las variables del contenedor son accesibles para operadores de Docker, así que restringe ese acceso. Usa `compose config --quiet` para revisar el modelo sin volcar variables resueltas. Cambiar contraseñas en un archivo no rota las cuentas de un volumen MariaDB inicializado. Coordina la rotación en MariaDB y en ambos archivos y comprueba las conexiones tras recrear el servicio afectado. Conserva `APP_KEY` entre actualizaciones y restauraciones. Cualquier rotación de esa clave requiere un plan para descifrar los datos previos y gestionar sesiones y enlaces firmados.
5. Elige un dominio ASCII en minúsculas y una etiqueta única por versión. Crea los archivos auxiliares y define el comando Compose para esta sesión de shell. Sustituye los valores de ejemplo antes de ejecutarlo.

```sh
AULA_DOMAIN=aula.example.org
AULA_RELEASE=2026-11-27-r1
printf 'AULA_DOMAIN=%s\nAULA_RELEASE=%s\n' "$AULA_DOMAIN" "$AULA_RELEASE" \
  > .docker/production/release.env
sed "s/aula[.]invalid/$AULA_DOMAIN/g" nginx/production.conf > .docker/production/nginx.conf
chmod 0600 .docker/production/release.env
chmod 0644 .docker/production/nginx.conf
install -d -m 0755 .docker/production/acme
dc() { docker compose --env-file .docker/production/release.env -f compose.prod.yaml "$@"; }
dc config --quiet
dc build app
dc build nginx
dc run --rm --no-deps app true
```

El Dockerfile realiza `composer install` desde `composer.lock`, `npm ci` desde `package-lock.json` y `npm run build`. La etapa de producción prepara el autoloader optimizado con `--no-dev`; app y Nginx reciben los assets de la misma versión. Registra las etiquetas e IDs de ambas imágenes y conserva al menos el par anterior.

PHP-FPM corre como UID/GID 33 y necesita escritura en `storage` y `bootstrap/cache`. El código se sirve desde la imagen y los archivos privados de Laravel permanecen en `storage/app/private`; Nginx carece de acceso a ese volumen. Si una restauración cambia la propiedad, recupérala para UID/GID 33 en los directorios de escritura correspondientes. Usa 0750 para directorios privados y 0640 para sus archivos, con la propiedad correcta. Nginx corre como UID/GID 101 y recibe los montajes de configuración, certificados y ACME en solo lectura. Los modos de certificado indicados abajo asumen Docker Linux convencional sin remapeo de IDs. Si hay user namespaces, rootless o SELinux, verifica los UID/GID efectivos y las etiquetas del montaje en el entorno objetivo antes de exponerlo.

## HTTPS, CSRF y arranque

Emite el primer certificado con Certbot standalone mientras el puerto 80 está libre. Luego instala el certificado para Nginx. Los comandos siguientes que requieren root se ejecutan desde una sesión administrativa en la ruta estable del proyecto, con el dominio y la función `dc` ya definidos.

```sh
certbot certonly --standalone --cert-name "$AULA_DOMAIN" -d "$AULA_DOMAIN"
install -o root -g root -m 0750 scripts/install-production-certificate.sh \
  /usr/local/sbin/aula-install-certificate
RENEWED_LINEAGE="/etc/letsencrypt/live/$AULA_DOMAIN" \
  /usr/local/sbin/aula-install-certificate "$PWD" initial

dc up -d --no-build --wait db app
dc exec -T app php artisan migrate --force
dc exec -T app php artisan migrate:status
dc exec -T app sh -ec 'umask 0027; php artisan optimize'
dc run --rm --no-deps nginx nginx -t
dc up -d --no-build --no-deps --wait nginx
```

Comprueba el estado de cada paso antes de avanzar. El primer Superadministrador se crea desde una consola autorizada después de aplicar las migraciones de la Issue #43. El catálogo de instituciones y sus administradores se configura desde el panel global. El alta web de personal para producción requiere un flujo de invitación aprobado. [Matriz, aprovisionamiento y pendientes](SUPERADMINISTRACION_GLOBAL.md)

El instalador conserva cada par certificado/clave en un directorio `root:101` con modo 0750, archivos 0640 y un enlace `certs/current` actualizado de forma atómica. Mantén la ruta y los scripts de operación bajo control administrativo. Para renovar sin detener Nginx, cambia la autenticación de Certbot a webroot y comprueba su renovación simulada.

```sh
certbot reconfigure --cert-name "$AULA_DOMAIN" --webroot \
  --webroot-path "$PWD/.docker/production/acme"
certbot renew --cert-name "$AULA_DOMAIN" --dry-run
```

Instala un gancho root con modo 0750 en `/etc/letsencrypt/renewal-hooks/deploy/aula-verde`. Ajusta el dominio y la ruta literales. Usa la tarea periódica de Certbot del servidor y confirma su próxima ejecución. El gancho se ejecuta después de una renovación satisfactoria, comprueba `nginx -t` y solicita la recarga. Si esos comandos fallan, repone el enlace anterior. Comprueba externamente la vigencia servida y alerta si el gancho falla. [Guía de Certbot](https://eff-certbot.readthedocs.io/en/stable/using.html)

```sh
#!/bin/sh
set -eu
[ "${RENEWED_LINEAGE:-}" = /etc/letsencrypt/live/aula.example.org ] || exit 0
exec /usr/local/sbin/aula-install-certificate /srv/aula-verde reload
```

Nginx limita el host a un dominio explícito, redirige HTTP a HTTPS excepto el desafío ACME y admite TLS 1.2/1.3. Aplica HSTS de un día inicialmente, `nosniff`, `Referrer-Policy` y protección contra enmarcado. La CSP se limita a `base-uri`, `object-src` y `frame-ancestors` para preservar los recursos actuales. Laravel recibe HTTPS y host canónico por FastCGI, con la IP que ve Nginx. En Hostinger, esa IP no es la del visitante cuando la conexión llega por IPv6. [IP de origen y límites](#ip-de-origen-y-límites) Esta topología no requiere proxies HTTP de confianza. Si se incorpora un balanceador o CDN, limita el ingreso al proxy autorizado, verifica la IP de origen y configura únicamente direcciones y encabezados explícitamente autorizados. Mantén el grupo web y la protección CSRF de Laravel, incluidos los tokens Blade y la validación de origen de Laravel 13. La cookie de sesión debe ser HttpOnly; la cookie auxiliar XSRF se expone a JavaScript por diseño. [Proxies en Laravel](https://laravel.com/docs/13.x/requests#configuring-trusted-proxies) · [CSRF en Laravel](https://laravel.com/docs/13.x/csrf)

## IP de origen y límites

Laravel y Nginx limitan los intentos según el origen de la conexión: la dirección en IPv4 y la red `/64` en IPv6. Un equipo con IPv6 suele disponer de una red `/64` completa y puede cambiar de dirección en cada solicitud, así que contar direcciones sueltas no lo limitaría. Quienes comparten origen, por ejemplo un grupo en la misma red, comparten también el límite. Para una demostración, crea las cuentas con antelación.

Los valores de recuperación e invitaciones son los predeterminados de `config/recuperacion.php` y `config/invitaciones.php`, y pueden ajustarse en el archivo privado.

| Límite | Valor por minuto y origen | Estado |
| --- | --- | --- |
| Intentos de registro en Laravel, también con datos no válidos | 5 | Activo |
| Inicio de sesión en Laravel | 30, además de 5 por correo y origen | Activo |
| Inscripción gratuita en Laravel | 30, además de 10 por cuenta | Activo |
| Solicitudes de recuperación de contraseña | 5, además de 3 por correo y hora | Con `PASSWORD_RECOVERY_ENABLED=true` |
| Restablecimientos de contraseña | 5, independientes de las solicitudes | Con `PASSWORD_RECOVERY_ENABLED=true` |
| Aceptación de invitaciones | 10 | Con `ACCOUNT_INVITATIONS_ENABLED=true` |
| Solicitudes y conexiones en Nginx | Según `nginx/production.conf` | Solo observación: `limit_req_dry_run on` y `limit_conn_dry_run on` |

### Cómo se conserva el origen

- **Docker.** Nginx es el único servicio con puertos publicados. Usa la red `edge`, con IPv6, y la red `web`, solo IPv4, para llegar a PHP. En una red sin IPv6, Docker entrega las conexiones IPv6 con la dirección de su puerta de enlace, y todos los visitantes parecen uno solo. [Publicación de puertos](https://docs.docker.com/engine/network/port-publishing/)
- **Nginx.** Cada puerto público escucha en IPv4 y en IPv6. El origen es siempre la conexión TCP: no hay proxies de confianza, y PHP recibe vacías las cabeceras `Forwarded`, `X-Forwarded-For` y `X-Real-IP`.
- **Agrupación.** Nginx y Laravel aplican la misma regla sobre la dirección binaria: IPv4 completa, los primeros 64 bits de IPv6 y, si una IPv4 llega como `::ffff:a.b.c.d`, la IPv4 que contiene. `scripts/probar-origen-nginx.sh` lo comprueba con Nginx en ejecución.
- **Laravel.** No confía en ningún proxy. Un visitante no puede cambiar su origen con cabeceras.
- **MariaDB.** Permanece en la red interna `database`, sin IPv6, sin puertos publicados y sin conexión con Nginx.

Si algún día se antepone un proxy o una CDN, esta configuración tomará su dirección como origen y habrá que revisarla.

### Estado en Hostinger

El 29 de diciembre de 2026 se comprobó que IPv6 llegaba con la puerta de enlace de Docker, y se retiró el registro AAAA como medida provisional. Tenía un TTL de 14400 segundos, y su ausencia ya estaba comprobada a las 21:52 UTC. Para la primera activación, usa `2026-12-29 21:52 UTC` y `14400`. **La configuración con IPv6 está ensayada en un servidor simulado, pero no aplicada en producción (Issue #70).**

### Activar IPv6 en una instalación existente

Hazlo con la versión nueva ya desplegada y estable, como un cambio separado. Recrea solo Nginx: el sitio se interrumpe unos segundos y no cambian la base, la aplicación ni el correo. Usa la sesión y las funciones de la [guía de Hostinger](RELEASE_HOSTINGER.md#1-identificar-la-instalación), y `fuente` del paso 3 con el código aprobado. Requiere Docker Engine 28 o posterior y un Compose que admita `gw_priority`; el paso 3 lo valida antes de cambiar Nginx.

**El registro AAAA se publica al final.** Hasta entonces, un fallo de IPv6 no afecta a los visitantes. Pega cada bloque completo y no continúes si falta su mensaje final en mayúsculas.

**1. Comprobar.** Define primero las funciones. Requieren `dig`, del paquete `bind9-dnsutils`. Sustituye `RETIRADO` por el momento en que se comprobó la última retirada del registro AAAA, en el formato `2026-12-29 21:00 UTC`, y `TTL` por el [TTL máximo anterior](#ttl-máximo-anterior), en segundos:

```bash
retirado='RETIRADO'
ttl_anterior='TTL'
dominio=$(sed -n 's/^AULA_DOMAIN=//p' "$version")
ruta6() { ip -6 route show default | sed 's/ expires [0-9]*sec//'; }
# Exige que curl termine bien y que la respuesta sea exactamente 200.
responde() { local codigo salida=0
  codigo=$(curl "$@" -sS -m 10 -o /dev/null -w '%{http_code}' "$sitio/up") || salida=$?
  echo "IPv${1#-}: HTTP $codigo, salida de curl $salida"
  [ "$salida" = 0 ] && [ "$codigo" = 200 ]; }
# Servidores autoritativos del dominio o de la zona que lo contiene.
autoritativos() { local zona=$dominio lista
  while [[ "$zona" == *.* ]]; do
    lista=$(dig -4 +short +time=3 +tries=2 NS "$zona") || break
    lista=$(grep -E '^[A-Za-z0-9._-]+[.]$' <<< "$lista") && { echo "$lista"; return 0; }
    zona=${zona#*.}
  done
  echo 'DNS SIN COMPROBAR: no se obtuvieron los servidores autoritativos' >&2; return 1; }
aaaa() { dig -4 +norecurse +noall +comments +answer +time=3 +tries=2 AAAA "$dominio" "@$1"; }
# Exige que todos respondan con autoridad, sin error y sin ningún registro.
sin_aaaa() { local servidores servidor r
  servidores=$(autoritativos) || return 1
  for servidor in $servidores; do
    r=$(aaaa "$servidor") || { echo "DNS SIN COMPROBAR: $servidor no responde"; return 1; }
    grep -q 'status: NOERROR,' <<< "$r" && grep -qE '^;; flags:[^;]* aa[ ;]' <<< "$r" ||
      { echo "DNS SIN COMPROBAR: respuesta no válida de $servidor"; return 1; }
    grep -q ' ANSWER: 0,' <<< "$r" || { echo "$servidor todavía publica un AAAA o un alias"; return 1; }
  done
  date -u '+Sin AAAA en los servidores autoritativos: %F %H:%M UTC'; }
# Exige que haya vencido el TTL que tenía el registro al retirarlo.
ttl_vencido() { local inicio faltan publicado=0
  [[ "$retirado" =~ ^[0-9]{4}-[0-9]{2}-[0-9]{2}\ [0-9]{2}:[0-9]{2}\ UTC$ && "$ttl_anterior" =~ ^[1-9][0-9]{0,6}$ ]] &&
    inicio=$(date -d "$retirado" +%s) || { echo 'Faltan la fecha de retirada o el TTL anterior'; return 1; }
  [ "$inicio" -le "$(date +%s)" ] || { echo 'La fecha de retirada es futura'; return 1; }
  [ ! -e .docker/production/aaaa.publicado ] || publicado=$(cat .docker/production/aaaa.publicado)
  [ "$inicio" -ge "$publicado" ] || { echo 'La fecha de retirada es anterior a la última publicación'; return 1; }
  # La fecha se anota sin segundos: se añade un minuto.
  faltan=$((inicio + 60 + ttl_anterior - $(date +%s)))
  [ "$faltan" -le 0 ] || { echo "El AAAA puede seguir en cachés: espera $faltan segundos"; return 1; }; }
```

Este bloque solo lee. Se detiene si el registro AAAA sigue publicado o en cachés, si no puede comprobarlo, si el archivo de Nginx del servidor tiene cambios propios o si el servidor puede perder su ruta IPv6:

```bash
(
set -euo pipefail
docker version --format 'Docker {{.Server.Version}}'
docker compose version
sin_aaaa
ttl_vencido
git -C "$fuente/repo" show 3120304:nginx/production.conf | sed "s/aula[.]invalid/$dominio/g" | cmp - .docker/production/nginx.conf
[ -n "$(ruta6)" ] || { echo 'El servidor no tiene ruta IPv6'; exit 1; }
ruta6
reenvio=$(sysctl -n net.ipv6.conf.all.forwarding)
for red in $(ruta6 | sed -n 's/.* dev \([^ ]*\).*/\1/p' | sort -u); do
  anuncios=$(sysctl -n "net.ipv6.conf.$red.accept_ra")
  echo "$red: reenvío=$reenvio accept_ra=$anuncios"
  if [ "$reenvio" = 0 ] && [ "$anuncios" = 1 ] && ip -6 route show default dev "$red" | grep -qE 'proto (ra|kernel)|expires'; then
    echo "$red perdería su ruta IPv6: configura antes accept_ra=2"; exit 1
  fi
done
echo 'SE PUEDE ACTIVAR IPv6'
) < /dev/null
```

> **Si se detiene por `accept_ra`,** el servidor recibe su ruta mediante anuncios de red. Docker activa el reenvío de IPv6 y, con `accept_ra=1`, el núcleo dejaría de aceptarlos. Con autorización, guarda `net.ipv6.conf.INTERFAZ.accept_ra = 2` en `/etc/sysctl.d/60-aula-ipv6.conf`, aplícalo con `sysctl -p` sobre ese archivo y repite el bloque. [Parámetros del núcleo](https://docs.kernel.org/networking/ip-sysctl.html)

**2. Preparar los archivos.** Conserva el anterior para la reversión y no lo sobrescribe si ya existe:

```bash
(
set -euo pipefail
[ ! -e .docker/production/nginx.conf.sin-ipv6 ] || { echo 'Ya hay una activación preparada'; exit 1; }
cp -p .docker/production/nginx.conf .docker/production/nginx.conf.sin-ipv6
sed "s/aula[.]invalid/$dominio/g" "$fuente/codigo/nginx/production.conf" > .docker/production/nginx.conf
cat > compose.ipv6.yaml <<'YAML'
services:
  nginx:
    networks:
      edge:
        gw_priority: 1
networks:
  edge:
    enable_ipv6: true
YAML
echo 'ARCHIVOS PREPARADOS'
) < /dev/null
```

El archivo adicional permite conservar el Compose del servidor. Una instalación nueva no lo necesita, porque `compose.prod.yaml` ya incluye la red.

**3. Recrear Nginx.** Exige un 200 exacto por IPv4 y otro por IPv6 desde el propio servidor, sin errores de `curl`, y que la ruta IPv6 no cambie:

```bash
archivos+=(-f "$directorio/compose.ipv6.yaml")
(
set -euo pipefail
antes=$(ruta6)
dc config --quiet
dc run -T --rm --no-deps nginx nginx -t
dc up -d --no-build --no-deps --force-recreate --wait nginx
[ "$(docker network inspect "${proyecto}_edge" --format '{{.EnableIPv6}}')" = true ]
propia=$(ip -6 route get 2001:db8::1 | sed -n 's/.* src \([^ ]*\).*/\1/p')
responde -4
responde -6 --resolve "$dominio:443:[$propia]"
[ "$(ruta6)" = "$antes" ] || { echo 'Cambió la ruta IPv6 del servidor'; exit 1; }
echo 'NGINX RESPONDE EN IPv4 E IPv6. FALTA COMPROBAR EL ORIGEN DESDE FUERA'
) < /dev/null
```

Este resultado **no** demuestra que se conserve la dirección de los visitantes. Si el bloque se detiene después de recrear Nginx, [desactiva IPv6](#desactivar-ipv6).

**4. Comprobar desde fuera.** Usa al menos **dos equipos con IPv6 en redes distintas**, por ejemplo una conexión doméstica y otra de datos móviles, ajenos al servidor. En cada uno, sustituye `DIRECCION_IPV6` por la del servidor:

```sh
curl -6 -sS -o /dev/null -w '%{http_code} desde %{local_ip}\n' --resolve 'aulaverde.tech:443:[DIRECCION_IPV6]' https://aulaverde.tech/login
```

Los dos deben mostrar `200`. Antes de diez minutos, copia en el servidor las direcciones que aparecen después de «desde». El bloque exige que Nginx y las sesiones de Laravel hayan registrado exactamente esas direcciones, y no las muestra:

```bash
clientes=(DIRECCION_DEL_EQUIPO_1 DIRECCION_DEL_EQUIPO_2)
(
set -euo pipefail
nginx_id=$(dc ps -q nginx)
[ "$(printf '%s\n' "${clientes[@]}" | sort -u | wc -l)" -ge 2 ] || { echo 'Hacen falta dos equipos'; exit 1; }
equipo=0
for cliente in "${clientes[@]}"; do
  equipo=$((equipo + 1))
  [[ "$cliente" =~ ^[0-9a-f:.]+$ ]] || { echo "equipo $equipo: dirección no válida"; exit 1; }
  visitas=$(docker logs --since 10m "$nginx_id" 2>/dev/null | awk -v ip="$cliente" '$1 == ip && $6 == 200 {n++} END {print n + 0}')
  sesiones=$(dc exec -T db sh -ec 'export MYSQL_PWD="$MARIADB_ROOT_PASSWORD"
    exec mariadb -uroot -N "$MARIADB_DATABASE"' <<< "SELECT COUNT(*) FROM sessions WHERE ip_address = '$cliente' AND last_activity > UNIX_TIMESTAMP() - 600")
  echo "equipo $equipo: $visitas visitas en Nginx y $sesiones sesiones en Laravel"
  [ "$visitas" -gt 0 ] && [ "$sesiones" -gt 0 ] || { echo 'No coincide la dirección de origen'; exit 1; }
done
echo 'ORIGEN COMPROBADO'
) < /dev/null
```

Repítelo con dos conexiones IPv4. Detrás de un router, `curl` muestra la dirección privada: usa la pública. Si no coincide alguna, no publiques el registro AAAA y desactiva IPv6. En la evidencia anota solo los resultados, sin direcciones.

**5. Publicar el registro AAAA** solo con `ORIGEN COMPROBADO` y autorización. Antes de crearlo, anota el momento en el servidor. Así, la desactivación no aceptará una fecha de retirada antigua:

```bash
date +%s > .docker/production/aaaa.publicado
```

Después de publicarlo:

- Repite la solicitud externa sin `--resolve`.
- Comprueba la renovación con `certbot renew --dry-run`. Let's Encrypt usa IPv6 cuando existe ese registro. [IPv6 en Let's Encrypt](https://letsencrypt.org/docs/ipv6-support/)
- Ejecuta `ruta6` a los 30 minutos y al día siguiente. Una ruta recibida por anuncios puede tardar en vencer.

**6. Observar.** Este resumen no muestra direcciones:

```bash
(
set -euo pipefail
nginx_id=$(dc ps -q nginx)
pasarelas=$(docker inspect --format '{{range .NetworkSettings.Networks}}{{.Gateway}} {{.IPv6Gateway}} {{end}}' "$nginx_id")
docker logs --since 24h "$nginx_id" 2>/dev/null | awk -v g=" $pasarelas" '/rate=/{t=index(g," "$1" ")?"pasarela de Docker":($1~/:/)?"ipv6":"ipv4"; n[t]++; if ($6==429) n["respuestas 429"]++} END{for(k in n) print k ": " n[k]}'
docker logs --since 24h "$nginx_id" 2>/dev/null | grep -oE '(rate|conn)=[A-Z_]+' | sort | uniq -c
echo 'ORIGEN REVISADO'
) < /dev/null
```

Las solicitudes hechas desde el propio servidor pueden sumar en `pasarela de Docker`. Mientras Nginx esté en observación, cada respuesta 429 procede de Laravel, y `REJECTED_DRY_RUN` cuenta lo que Nginx habría rechazado.

**Mantén los límites de Nginx en observación.** Activarlos exige revisar antes esos dos datos con visitas reales, sobre todo desde redes compartidas, además de autorización, `nginx -t` y recrear Nginx.

### Desactivar IPv6

Hazlo si falla alguna comprobación, si el servidor pierde su ruta IPv6 o si los visitantes vuelven a aparecer con la dirección de Docker. Si abriste otra sesión, repite antes el paso 1 de la guía de Hostinger y las definiciones del paso 1 de este apartado.

Si el registro AAAA está publicado, **retíralo antes**:

1. Verifica y anota el [TTL máximo anterior](#ttl-máximo-anterior).
2. Retira el registro y ejecuta `sin_aaaa` hasta que confirme la ausencia.
3. Asigna a `retirado` la fecha que muestra y a `ttl_anterior` el TTL anotado.

Si no llegó a publicarse, conserva los valores usados al activar. El bloque se detiene mientras el registro siga publicado o en cachés, y también si no puede comprobarlo:

```bash
archivos=()
for ruta in "${rutas[@]}"; do [[ "$ruta" == */compose.ipv6.yaml ]] || archivos+=(-f "$ruta"); done
(
set -euo pipefail
sin_aaaa
ttl_vencido
[ -s .docker/production/nginx.conf.sin-ipv6 ] || { echo 'Falta la configuración anterior de Nginx'; exit 1; }
cp -p .docker/production/nginx.conf.sin-ipv6 .docker/production/nginx.conf
dc config --quiet
dc run -T --rm --no-deps nginx nginx -t
dc up -d --no-build --no-deps --force-recreate --wait nginx
responde -4
if docker network inspect "${proyecto}_edge" >/dev/null 2>&1; then docker network rm "${proyecto}_edge"; fi
rm -f compose.ipv6.yaml .docker/production/nginx.conf.sin-ipv6
echo 'IPv6 DESACTIVADO'
) < /dev/null
```

La base, los archivos y las sesiones no cambian. El sitio vuelve a responder por IPv6 con la dirección de Docker, por eso no debe quedar publicado el registro AAAA. El reenvío de IPv6 sigue activo hasta reiniciar el servidor.

### TTL máximo anterior

Es el mayor TTL que tuvo el registro AAAA mientras las cachés podían guardarlo. Debe estar respaldado por una de estas fuentes:

- **El historial de la zona DNS**, con el valor anterior a la retirada. Es la opción preferente.
- **Una consulta a todos los servidores autoritativos, antes de retirar el registro.** Cada uno debe responder con autoridad (`aa`), `NOERROR` y el registro AAAA. Usa el mayor TTL. Si alguno no responde o su respuesta no es válida, el resultado es parcial y no sirve. Tampoco sirve si el TTL cambió hace poco, porque las cachés pueden conservar el anterior.

**Si no puedes verificarlo, detén el procedimiento:** no retires el registro, no actives ni desactives IPv6 y no supongas un valor. Guarda la evidencia junto con la fecha de la consulta.

## SMTP y worker de correo

Cuando el equipo apruebe un relay SMTP, define en el archivo privado de la
aplicación el host, puerto, usuario, contraseña y remitente con
`MAIL_HOST`, `MAIL_PORT`, `MAIL_USERNAME`, `MAIL_PASSWORD` y `MAIL_FROM_ADDRESS`.
Usa `MAIL_SCHEME=smtp` para STARTTLS o `MAIL_SCHEME=smtps` para TLS implícito,
según el relay. Compose exige TLS. El transporte de recuperación selecciona
`recuperacion` explícitamente y usa SMTP directo, sin pasar por el transporte de
registros. Conserva `MAIL_MAILER=array` para el correo general mientras el equipo
valida el servicio. En una instalación nueva, mantén
`EMAIL_VERIFICATION_ENABLED=false` hasta comprobar la entrega. Hostinger ya la
tiene habilitada.

El relay provisional es Brevo. Para STARTTLS usa `MAIL_HOST=smtp-relay.brevo.com`,
`MAIL_PORT=587`, `MAIL_SCHEME=smtp` y `MAIL_REQUIRE_TLS=true`. El usuario es el
login SMTP de Brevo y la contraseña es una clave SMTP. Inyéctalos desde la
configuración privada junto con el remitente de un dominio autenticado.
[Configuración SMTP de Brevo](https://help.brevo.com/hc/en-us/articles/7924908994450-Send-transactional-emails-using-Brevo-SMTP)

El plan gratuito incluye 300 envíos diarios compartidos. Al agotarlos, Brevo
puede retener correo transaccional para reintento, por lo que podría entregarse
después de la caducidad de un código de recuperación. Antes de activar el
flujo, habrá que validar el presupuesto diario además de los límites por hora.
[Límites del plan gratuito](https://help.brevo.com/hc/en-us/articles/208580669-FAQs-What-are-the-limits-of-the-Free-plan)

El servicio `mail-worker` usa el mismo release que la aplicación y se activa
con el perfil `mail` después de validar el SMTP y el esquema existente.
Ejecuta `dc --profile mail up -d --no-build --wait mail-worker` tras construir
la imagen de aplicación. Recrea el worker cuando cambies la versión o la
configuración SMTP. La cola `mail` usa las tablas de MariaDB. Los trabajos de
recuperación se registran dentro de la transacción que aplica sus controles y
quedan disponibles al confirmarse. El worker procesa un trabajo a la vez, con
hasta tres intentos y 30 segundos de tiempo máximo por trabajo. El trabajo de
entrega espera el mayor valor entre 30 segundos y
`PASSWORD_RECOVERY_SEND_INTERVAL` (60 segundos por defecto) antes de reintentar.
El tiempo de espera de red SMTP es de 10 segundos y la reserva de un trabajo
dura 90 segundos.

Revisa el estado del servicio, la profundidad de la cola y los trabajos
fallidos con acceso restringido a la operación. Los trabajos de recuperación
se cifran y sus fallos de entrega se registran con un mensaje genérico.

### Habilitar invitaciones administrativas

El despliegue de la Issue #57 parte de `ACCOUNT_INVITATIONS_ENABLED=false`
en `.docker/production/app-mariadb.env`. La aplicación PHP y el `mail-worker`
leen ese mismo archivo y deben usar la misma revisión, `APP_KEY`, base de
datos, origen `APP_URL` en HTTPS, cuotas y configuración SMTP. Conserva
`APP_DEBUG=false` y la captura de trazas sin argumentos de `docker/php.ini`.
La versión incluye cambios en PHP y en las vistas. OPcache tiene validación de
marcas de tiempo deshabilitada, y el worker de Laravel es persistente. Recrea
ambos servicios de forma coordinada al publicar código o cambiar el entorno.

Ensaya y aplica la migración con un respaldo restaurable y con las escrituras
pausadas. La [secuencia de 39 a 40 migraciones](DOCKER.md#actualizar-docker-principal-de-39-a-40-migraciones)
identifica las verificaciones de datos y del Superadministrador. En producción
usa el proyecto `aula-verde-production`, `compose.prod.yaml`, el volumen y
los procedimientos de respaldo de este documento. Mantén la bandera apagada
hasta concluir la validación del relay.

El worker usa el mismo transporte SMTP explícito de recuperación. Antes de
habilitar altas, valida en un entorno aislado y un buzón de prueba autorizado
la recepción, las partes `text/plain` y `text/html`, el destinatario y un único
destino HTTPS `/activar-cuenta` con fragmento, sin redirección, píxel ni
seguimiento en el mensaje recibido. Desactiva seguimiento de aperturas y clics
en el relay, y verifica el resultado en el MIME recibido. Evita registros de
cuerpos HTTP, del contenido del correo y del contenido de la cola. Nginx
registra `$uri`, y el navegador transmite el código en el cuerpo del POST. La
bitácora guarda referencias de operación. El diagnóstico de SMTP conserva
mensajes genéricos ante fallos. Mailpit prueba el recorrido local. El proveedor
se valida de forma independiente.

Cuando la revisión y la prueba del relay estén aprobadas, activa
`ACCOUNT_INVITATIONS_ENABLED=true` en el archivo privado compartido y recrea
PHP y `mail-worker`. Confirma en ambos la bandera y la misma revisión. Las
variables `ACCOUNT_INVITATIONS_PER_ACCOUNT_HOUR` y
`ACCOUNT_INVITATIONS_PER_OPERATOR_HOUR` limitan emisiones y reenvíos. Las
familias `ACCOUNT_INVITATION_DELIVERIES_PER_*` y `ACCOUNT_MAIL_DELIVERIES_PER_*`
limitan respectivamente las entregas de invitación y el total combinado con
recuperación. El worker consume presupuesto al intentar SMTP, incluidos los
reintentos. La recuperación mantiene sus propios topes.

Si suspendes la función, coordina el cambio a `false` en ambos servicios. Las
cuentas pendientes conservan su bloqueo. Tras restablecer el servicio, revisa
sus invitaciones y reenvía desde el panel cuando corresponda.

### Activación de la recuperación

Aplica y verifica la migración de cuotas y disparadores antes de habilitar
`PASSWORD_RECOVERY_ENABLED=true` en la aplicación y el worker. La cuenta que
ejecuta las migraciones necesita permiso `TRIGGER` en el esquema. Confirma
`APP_URL` como el origen HTTPS público. En Brevo desactiva el seguimiento de
clics y aperturas para estos correos transaccionales. Comprueba en un buzón
autorizado que los mensajes de verificación y recuperación conservan el código
manual y llegan sin enlaces ni imágenes remotas.
[Procedimiento de ensayo](CORREO_PUBLICO_BREVO.md)

La anonimización de Brevo conserva la medición de aperturas y clics. Confirma
que el seguimiento esté desactivado para los mensajes transaccionales de
recuperación. Si la cuenta solo ofrece anonimización, consulta a soporte y deja
la recuperación con Brevo sin activar para usuarios reales hasta comprobar el
mensaje recibido y comprobar que el código funciona en el formulario.
[Seguimiento anónimo](https://help.brevo.com/hc/en-us/articles/11643306229906-Can-I-anonymize-the-tracking-of-opens-and-clicks-for-my-emails)

En las reglas de retención de correo transaccional, selecciona **Never store
previews** y la retención mínima disponible para los eventos. Brevo documenta
un mínimo de un mes para eventos y aplica el cambio de previsualización a
mensajes nuevos. La retención local de siete días abarca los trabajos fallidos
de recuperación de Aula Verde. En el ensayo, elimina el correo del buzón
autorizado y retira cualquier registro de prueba conservado en Brevo según sus
opciones de eliminación manual.
[Retención de Brevo](https://help.brevo.com/hc/en-us/articles/4415743225746-Configure-a-custom-retention-period-for-your-transactional-logs-and-email-previews)

Antes de sustituir la cuenta temporal, prepara un remitente del proyecto en la
cuenta definitiva y emite una clave SMTP separada. Configura seguimiento y
retención, repite el [ensayo de buzón autorizado](DOCKER.md#ensayo-aislado-de-recuperación-con-mailpit-o-brevo)
y actualiza los secretos de despliegue. Recrea los procesos que leen esos
secretos, incluido el worker de correo. Tras confirmar el cambio, revoca la clave
temporal y retira su copia local cuando ya no sea necesaria. Mantén Mailpit para
ensayos locales y el transporte de pruebas automatizadas aislado de ambos relays.

Compose usa la misma conexión MariaDB para sesiones y cuentas. Los usuarios
con sesiones previas por archivo tendrán que iniciar sesión de nuevo al
recrear la aplicación. Los archivos de sesión se conservan. Tras un cambio de
contraseña se eliminan las sesiones de esa cuenta y se rota `remember_token`.

| Límite | Variable | Predeterminado |
| --- | --- | --- |
| Solicitudes por IP en 60 s | `PASSWORD_RECOVERY_REQUESTS_PER_MINUTE` | 5 |
| Solicitudes por correo en 1 h | `PASSWORD_RECOVERY_REQUESTS_PER_EMAIL_HOUR` | 3 |
| Intervalo por correo entre emisiones y entre intentos de entrega | `PASSWORD_RECOVERY_SEND_INTERVAL` | 60 s |
| Intentos de restablecimiento por IP en 60 s | `PASSWORD_RECOVERY_RESETS_PER_MINUTE` | 5 |
| Fallos por correo en 15 min | `PASSWORD_RECOVERY_FAILURES_PER_EMAIL` | 10 |
| Vigencia del token | `PASSWORD_RECOVERY_EXPIRE_MINUTES` | 30 min |
| Entregas en 5 min | `PASSWORD_RECOVERY_DELIVERIES_PER_FIVE_MINUTES` | 10 |
| Entregas en 1 h | `PASSWORD_RECOVERY_DELIVERIES_PER_HOUR` | 100 |
| Entregas en 6 h | `PASSWORD_RECOVERY_DELIVERIES_PER_SIX_HOURS` | 50 |
| Entregas en 24 h | `PASSWORD_RECOVERY_DELIVERIES_PER_DAY` | 200 |
| Trabajos admitidos en la cola `mail` | `PASSWORD_RECOVERY_QUEUE_CAPACITY` | 100 |
| Antigüedad máxima de una solicitud o entrega en cola | `PASSWORD_RECOVERY_QUEUE_MAX_AGE` | 300 s |

Los límites temporales usan ventanas deslizantes. Cada intento de contacto
con el relay reserva presupuesto, incluidos los reintentos. En recuperación,
la espera de reintento cubre al menos el intervalo por correo. Una cola detenida
conserva sus filas hasta que el worker vuelve a consumirlas. Los trabajos
caducados se descartan al procesarlos. Puedes depurar hashes caducados con
`php artisan auth:clear-resets users`.

El techo móvil de 50 intentos en seis horas reduce el agotamiento anticipado
del presupuesto diario. El cupo sin usar no se acumula. Los techos de cinco
minutos, una hora y 24 horas y las cuotas por IP y correo se configuran por
separado. Cada reintento reserva cupo de forma atómica en todas las ventanas
aplicables. La denegación temporal conserva la respuesta pública y el estado
de la cuenta. El tráfico distribuido aún puede saturar una ventana y un pico
legítimo puede tener que esperar a que expiren los intentos anteriores.

Para monitorear el consumo, usar contadores agregados de intentos admitidos y
rechazados por ventana global, porcentaje del presupuesto diario, profundidad
y antigüedad de la cola y fallos SMTP. Alertar sobre consumo adelantado,
retrasos y ausencia de ejecuciones del scheduler. No exportar correos, IP,
claves HMAC, códigos, enlaces ni contenido de trabajos. Como protección
futura, evaluar CAPTCHA adaptativo cuando aumente el tráfico anómalo, con una
alternativa accesible. Su uso y cualquier proveedor quedan por decidir.

### Mantenimiento programado de recuperación

El servicio `scheduler` de Compose ejecuta `php artisan schedule:work` y es el
mecanismo que usa Hostinger. Inícialo con
`dc up -d --no-build --no-deps --wait scheduler` y recréalo al cambiar de
versión. Verifica el horario con `php artisan schedule:list` desde el
contenedor.

Usa un cron del host con `php artisan schedule:run` solo si la instalación no
tiene ese servicio. No ejecutes los dos a la vez.
Cada 15 minutos, `recuperacion:limpiar` usa un bloqueo en el almacén
`database`. Producción puede seguir usando `CACHE_STORE=file` como almacén
general. Para compartir el bloqueo, las réplicas y el cron deben usar la misma
base, la misma tabla de bloqueos (`cache_locks` por defecto) y el mismo `CACHE_PREFIX`. Si configuras
`DB_CACHE_LOCK_CONNECTION`, asegúrate de que sea común a todos.
La tarea elimina tokens vencidos del broker `users`, borra hasta 500 cuotas caducadas
y retira trabajos de recuperación que ya vencieron y siguen sin reservar.
Los trabajos reservados y los trabajos antiguos sin metadato de caducidad
quedan a cargo del worker al reanudarse. La limpieza de fallidos aplica
solo a los dos tipos de trabajo de recuperación en la conexión y cola `mail`.
`PASSWORD_RECOVERY_FAILED_RETENTION_DAYS` define la retención, de siete días
por defecto. Los registros de otros módulos se conservan.

Los disparadores invalidan tokens al cambiar correo, estado de cuenta o baja
lógica, incluso con escrituras masivas, y al eliminar definitivamente la
cuenta. La Issue #42 debe conservar estos disparadores, normalizar correos y
coordinar cualquier cambio de identidad o sesión con el mismo esquema.

## Comprobaciones

Antes de exponer tráfico de usuarios:

- [ ] Versión integrada, imágenes del mismo build verificadas, DNS y firewall revisados, volúmenes correctos y espacio libre suficiente.
- [ ] `dc config --quiet`, validación de variables y `nginx -t` correctos. Revisar en el modelo integrado que únicamente `nginx` tiene `ports` y `database.internal` es `true`.
- [ ] `APP_URL`, `AULA_DOMAIN`, `server_name` y el certificado corresponden al mismo dominio. Llaves y configuración privada fuera del historial Git y del contexto Docker.
- [ ] Migraciones probadas en MariaDB aislada, respaldo restaurado de prueba, recuperación documentada y responsables de guardia identificados.

Después del arranque o de una actualización, comprueba desde otra red:

```sh
curl -fsSI "http://$AULA_DOMAIN/up"       # 308 y Location canónica
curl -fsS "https://$AULA_DOMAIN/up" >/dev/null
curl -fsSI "https://$AULA_DOMAIN/login"   # TLS, cabeceras y cookies
curl -s -o /dev/null -w '%{http_code}\n' -H 'Host: incorrecto.invalid' "http://$AULA_DOMAIN/"
dc ps
dc exec -T app php artisan migrate:status
```

- [ ] Host incorrecto devuelve 421 en HTTP. Verificar rechazo de SNI desconocido y bloqueo de archivos ocultos, PHP directo y rutas privadas.
- [ ] Puertos 3306, 8081 y 9000 inaccesibles desde Internet. La sonda interna de Nginx usa `127.0.0.1:8081/up`; `/up` sobre HTTPS comprueba el arranque de Laravel y `migrate:status` comprueba la conexión y el estado de migraciones.
- [ ] Recurso versionado de Vite responde, el login funciona con una cuenta de prueba autorizada y la cookie de sesión tiene Secure, HttpOnly y SameSite=Lax. Un POST de prueba sin token y con origen ajeno o sin encabezado de origen moderno devuelve el error CSRF esperado. Confirma también un formulario legítimo desde el navegador.
- [ ] Se sirven las páginas de error de 07B y JSON de error sin trazas ni credenciales. Probar acceso autorizado a una evidencia y denegación para otra cuenta.
- [ ] Renovación ACME de prueba correcta, alertas habilitadas y fecha de caducidad visible desde fuera.

## Persistencia, respaldo y monitoreo

Respalda juntos la base y los archivos de `storage/app`. Para obtener un punto coherente, detén Nginx durante la captura y suspende cualquier otro escritor de la aplicación. `--single-transaction` requiere tablas InnoDB y ausencia de DDL concurrente. Este ejemplo usa la cuenta de la aplicación y crea un directorio que solo debe catalogarse como respaldo cuando hayan finalizado todos los comandos.

```sh
umask 077
install -d -m 0700 backups
backup=$(mktemp -d backups/produccion.XXXXXXXX)
dc exec -T db sh -ec 'export MYSQL_PWD="$MARIADB_PASSWORD"
  exec mariadb-dump --protocol=tcp --host=127.0.0.1 --user="$MARIADB_USER" \
    --single-transaction --quick --no-tablespaces --skip-add-drop-table \
    --default-character-set=utf8mb4 "$MARIADB_DATABASE"' > "$backup/database.sql"
dc exec -T app tar -C /var/www/html/storage -czf - app > "$backup/storage.tar.gz"
test -s "$backup/database.sql"
tar -tzf "$backup/storage.tar.gz" >/dev/null
(cd "$backup" && sha256sum database.sql storage.tar.gz > SHA256SUMS)
```

Comprueba cada código de salida. Registra la versión, hora y punto de recuperación. Cifra y transfiere la copia fuera del VPS. Conserva una copia separada de los secretos, los ajustes de operación y el material de recuperación ACME, con acceso restringido. Define frecuencia y retención con el equipo según la pérdida y el tiempo de indisponibilidad tolerados. Como punto de partida, haz un respaldo diario y antes de cada cambio de versión, con simulacros periódicos.

Para restaurar, usa una copia aislada del proyecto con otro nombre Compose, volúmenes nuevos, credenciales propias y sin arrancar Nginx público. Conserva la `APP_KEY` del respaldo. Comprueba las sumas dentro de la carpeta del respaldo, inspecciona que el archivo contenga rutas relativas bajo `app/` y arranca solo la BD. En la shell aislada define `dr` con el archivo de producción, su archivo privado de versión y `-p aula-verde-restauracion`. `backup` debe ser una ruta accesible con los archivos ya descifrados.

```sh
dr() {
  docker compose -p aula-verde-restauracion --env-file .docker/production/release.env \
    -f compose.prod.yaml "$@"
}
(cd "$backup" && sha256sum -c SHA256SUMS)
dr up -d --wait db
dr exec -T db sh -ec 'export MYSQL_PWD="$MARIADB_PASSWORD"
  exec mariadb --protocol=tcp --host=127.0.0.1 --user="$MARIADB_USER" \
    --default-character-set=utf8mb4 "$MARIADB_DATABASE"' < "$backup/database.sql"
dr up -d --no-build --wait app
dr exec -T app tar -C /var/www/html/storage -xzf - < "$backup/storage.tar.gz"
dr exec -T app php artisan migrate:status
```

Valida recuentos, relaciones, acceso a archivos y descifrado con la versión del respaldo antes de promover. Conserva la instancia original para análisis y elige un punto de corte con los responsables de datos. Mantén los volúmenes durante actualizaciones y recuperaciones. Los caches compilados y los logs de contenedor quedan fuera de este respaldo; las sesiones se crean de nuevo tras una restauración.

Consulta `dc logs --tail=100 nginx app db` y `dc ps`. Compose rota registros con el controlador local a 10 MiB por archivo y cinco archivos por servicio. El registro de acceso omite la consulta y el agente de usuario. Los registros de error pueden incluir rutas o datos sensibles, por lo que requieren acceso restringido y redacción antes de salir del entorno. Monitorea errores 5xx, latencia, espacio e inodos, memoria, reinicios, salud de MariaDB, caducidad TLS y antigüedad del último respaldo verificado. Usa una comprobación externa sobre `/up` y una prueba operativa autenticada por separado.

## Actualización y reversión

La [guía de Hostinger](RELEASE_HOSTINGER.md#actualización-de-la-instalación-existente) contiene los comandos. Estos criterios se aplican a cualquier instalación:

1. Ensaya la versión y sus migraciones con una restauración aislada de los datos. Trata los cambios de versión de MariaDB como una intervención separada.
2. Construye las dos imágenes con una etiqueta única y conserva el par anterior, su configuración de Nginx y Compose y los archivos privados.
3. Detén Nginx y todos los escritores, toma el respaldo de base y archivos y conserva el nombre del proyecto y los volúmenes.
4. Al terminar, recrea `app`, `nginx`, `scheduler` y `mail-worker` con la misma versión. El trabajador requiere `--profile mail` y no se inicia con los demás servicios.
5. Conserva la configuración de Nginx del servidor. Vuelve a generarla solo si cambió `nginx/production.conf`, después de compararla con el archivo montado.
6. Vuelve al código anterior solo si es compatible con el esquema. Si no lo es, restaura el respaldo en volúmenes separados junto con las imágenes anteriores. **La actualización de 46 a 51 migraciones no es compatible con el código anterior.**
7. Conserva los volúmenes sustituidos y acuerda con los responsables cómo recuperar las escrituras posteriores al respaldo.

## Validación local sin Docker Engine

Desde PowerShell se puede ejecutar `php -l scripts/check-production-env.php`, `php vendor/bin/phpunit --filter ProductionEnvironmentTest` y `docker compose -f compose.prod.yaml config --no-env-resolution --quiet`. El último comando comprueba la estructura y evita cargar los archivos privados; sobre la versión integrada comprueba también el Compose de 08A. La aceptación operativa incluye construir y arrancar los contenedores, `nginx -t`, conexión y migraciones reales en MariaDB de prueba, restauración, DNS, red pública y emisión/renovación de certificados.
