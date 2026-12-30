#!/bin/sh
# Ejecuta Nginx con nginx/production.conf y conexiones desde direcciones IPv4 e IPv6 reales.
# Usa un contenedor temporal sin red externa, puertos publicados ni volúmenes.
# Requiere Docker, OpenSSL y tar. Admite otra imagen de Nginx como argumento.
set -eu
root=$(CDPATH='' cd -- "$(dirname -- "$0")/.." && pwd)
imagen=${1:-nginxinc/nginx-unprivileged:stable-alpine}
temporal=$(mktemp -d)
trap 'rm -rf "$temporal"' EXIT
# Git Bash para Windows no debe convertir las rutas del contenedor ni el nombre del certificado.
export MSYS_NO_PATHCONV=1

openssl req -x509 -newkey rsa:2048 -nodes -days 1 -subj /CN=aula.invalid -keyout - -out - > "$temporal/par.pem" 2>/dev/null
tar -cf - -C "$root" nginx/production.conf tests/Integration/nginx -C "$temporal" par.pem |
    docker run --rm -i --network none --user 0 --cap-add NET_ADMIN \
        --sysctl net.ipv6.conf.all.disable_ipv6=0 --entrypoint sh "$imagen" \
        -c 'mkdir /prueba && tar -xf - -C /prueba && exec sh /prueba/tests/Integration/nginx/comprobar.sh'
