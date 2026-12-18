# Candidata de Aula Verde para Hostinger VPS

## Actualización de la instalación existente

La instalación de [aulaverde.tech](https://aulaverde.tech) tiene HTTPS y redirección de WWW según el equipo operador. El registro público permanece bloqueado por Nginx. La candidata local y sus datos ficticios requieren una autorización separada para cualquier transferencia. Para actualizar, usa esta sección y el procedimiento de respaldo que aparece al final de la guía.

1. Conserva la composición existente, el nombre de proyecto, los volúmenes, la configuración privada, los certificados y el archivo Nginx efectivo. Registra las imágenes vigentes y prepara la composición de la candidata en una copia privada. Reutiliza el vhost existente, incluidos el bloqueo de registro, las redirecciones y la configuración TLS. Comprueba que Compose monta ese vhost en el destino esperado.
2. Construye las imágenes en la copia privada. Restaura el respaldo de producción en otra red y otros volúmenes. Aplica las migraciones y ensaya la configuración Nginx en ese entorno sin puertos públicos. Comprueba el bloqueo de `GET /register` y `POST /register`, incluidas las variantes con barra final y con parámetros. Confirma el estado del registro y la ausencia de altas en MariaDB.
3. Con autorización, toma el respaldo consistente durante la ventana de corte. Ejecuta desde el directorio operativo con la función `dc` del proyecto existente y su configuración privada revisada. Conserva la identidad de Compose y sus volúmenes.

```sh
dc config --quiet
dc build app nginx
dc --profile mail stop nginx scheduler mail-worker app
# Ejecuta aquí el respaldo del apartado final y valida sus sumas.
dc run --rm --no-deps app php artisan migrate --force --no-interaction
dc run --rm --no-deps app php artisan migrate:status
dc up -d --no-build --no-deps --wait app
dc exec -T app php artisan optimize
dc run --rm --no-deps nginx nginx -t
dc up -d --no-build --no-deps --force-recreate --wait nginx scheduler
curl -fsS https://aulaverde.tech/up
curl -sSI https://www.aulaverde.tech/
curl -sS -o /dev/null -w '%{http_code}\n' https://aulaverde.tech/register
```

Comprueba que el estado de bloqueo de la última solicitud coincide con el observado antes del corte. Si cualquiera de las comprobaciones falla, sigue el procedimiento de reversión. La apertura del registro es un cambio posterior con su propia aprobación y requerirá verificar el flujo de registro en el dominio definitivo.

Guía operativa para instalar una copia revisada de `v1.0.0-rc.1` en Linux con Docker Compose. Los comandos asumen una cuenta operadora autorizada, DNS de un dominio dedicado, TCP 80 y 443 disponibles para Nginx y una copia del código aprobada en `/srv/aula-verde`. Hostinger ofrece una plantilla Ubuntu 24.04 con Docker. Instalar una plantilla reemplaza el sistema operativo del VPS elegido. [Plantilla Docker de Hostinger](https://www.hostinger.com/support/8306612-how-to-use-the-docker-vps-template-at-hostinger/)

## Primera instalación

Instala Certbot en el VPS autorizado. Ajusta `AULA_DOMAIN` al FQDN publicado en DNS y conserva la misma ruta del proyecto para la renovación. El ejemplo usa dos redes de Compose y publica exclusivamente los puertos de Nginx.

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
AULA_RELEASE=v1.0.0-rc.1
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

Conserva únicamente el rol global del Superadministrador en la cuenta creada por el operador. Para un VPS nuevo el operador puede utilizar `dc exec app php artisan aula-verde:crear-primer-superadministrador --help` y ejecutar el comando interactivo siguiendo la matriz de perfiles. Durante una actualización reutiliza la base, el archivo de variables y el volumen de la instalación. El perfil `mail` queda apagado hasta validar el canal SMTP. [Matriz de perfiles y aprovisionamiento](SUPERADMINISTRACION_GLOBAL.md)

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

## Respaldo, actualización y restauración

Detén los escritores de aplicación antes de respaldar. Conserva el directorio anterior de versión, las imágenes y ambos volúmenes. Primero restaura el respaldo en otra instancia con red privada, comprueba sumas, ejecuta allí las migraciones y verifica las filas anteriores y los recorridos.

```sh
dc --profile mail stop nginx scheduler mail-worker app
umask 077
install -d -m 0700 backups
backup=$(mktemp -d backups/produccion.XXXXXXXX)
dc exec -T db sh -ec 'export MYSQL_PWD="$MARIADB_ROOT_PASSWORD"
  exec mariadb-dump -uroot --single-transaction --quick --no-tablespaces --triggers --routines --events --hex-blob "$MARIADB_DATABASE"' > "$backup/database.sql"
dc run -T --rm --no-deps --entrypoint tar app -C /var/www/html/storage -czf - app > "$backup/storage.tar.gz"
test -s "$backup/database.sql"
tar -tzf "$backup/storage.tar.gz" >/dev/null
(cd "$backup" && sha256sum database.sql storage.tar.gz > SHA256SUMS && sha256sum -c SHA256SUMS)
```

Aplica las migraciones con Nginx y los escritores detenidos, usando los comandos de la primera instalación y el nuevo tag. Si falla una comprobación de integridad, conserva los volúmenes originales y restaura en volúmenes separados antes de promover. Configura la renovación con el gancho de la guía general, copia los respaldos cifrados fuera del VPS y verifica una restauración periódica. [HTTPS, gancho de Certbot y restauración](DESPLIEGUE_PRODUCCION.md)
