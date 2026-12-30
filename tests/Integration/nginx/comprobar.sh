#!/bin/sh
# Se ejecuta dentro del contenedor temporal que crea scripts/probar-origen-nginx.sh.
set -eu
cd /prueba
fallos=0

mkdir -p /etc/nginx/certs/current
cp par.pem /etc/nginx/certs/current/fullchain.pem
cp par.pem /etc/nginx/certs/current/privkey.pem
cp nginx/production.conf /etc/nginx/conf.d/default.conf
cp tests/Integration/nginx/diagnostico.conf /etc/nginx/conf.d/diagnostico.conf
grep -Ev '^(#|$)' tests/Integration/nginx/direcciones.txt | tr -d '\r' > casos

awk '{print $3}' casos | sort -u | while read -r ip; do
    case $ip in *:*) ip -6 addr add "$ip/128" dev lo ;; *) ip addr add "$ip/32" dev lo ;; esac
done
nginx -t 2>&1 | tail -n 1
nginx -g 'daemon off;' > /tmp/acceso.log 2> /tmp/errores.log &
i=0
until curl -s -o /dev/null http://127.0.0.1:8090/; do
    i=$((i + 1)); [ "$i" -lt 50 ] || { cat /tmp/errores.log; exit 1; }
    sleep 0.1
done

# 1. Dos direcciones comparten clave si, y solo si, pertenecen a la misma red.
# Las comillas vacías obligan a awk a comparar texto: «0001» y «001.» son el mismo número.
: > claves
while read -r entrada red ip; do
    : > /tmp/claves.log
    case $ip in *:*) destino="[$ip]" ;; *) destino=$ip ;; esac
    case $entrada in mapeada) puerto=8091; vista="::ffff:$ip" ;; *) puerto=8090; vista=$ip ;; esac
    curl -s -m 5 -o /dev/null --interface "$ip" "http://$destino:$puerto/"
    registro=$(cat /tmp/claves.log)
    [ "${registro%% *}" = "$vista" ] || { echo "FALLO: Nginx vio ${registro%% *} y se esperaba $vista"; fallos=1; }
    printf '%s\t%s\t%s\n' "$red" "$vista" "${registro#* }" >> claves
done < casos
awk -F '\t' '
    { red[NR] = $1 ""; ip[NR] = $2; clave[NR] = $3 "" }
    END {
        for (i = 1; i <= NR; i++) for (j = i + 1; j <= NR; j++) {
            pares++
            if ((red[i] == red[j]) != (clave[i] == clave[j])) {
                mal++
                print "FALLO: " ip[i] " y " ip[j] (red[i] == red[j] ? " deberían compartir origen" : " no deberían compartir origen")
            }
        }
        print "claves: " NR " direcciones, " pares " parejas, " mal + 0 " errores"
        exit mal > 0
    }' claves || fallos=1

# 2. Una misma red IPv6 comparte los límites reales, que siguen en observación.
n=1
while [ "$n" -le 150 ]; do printf 'url = https://aula.invalid/.%s\noutput = /dev/null\n' "$n"; n=$((n + 1)); done > rafaga
for ip in 2001:db8:1:2::1 2001:db8:1:2:a:b:c:d; do
    curl -sk --interface "$ip" --resolve "aula.invalid:443:[$ip]" --connect-to "::[$ip]:8443" \
        -Z --parallel-max 25 -w '%{http_code}\n' -K rafaga > "estados.$ip" &
    pids="${pids:-} $!"
done
for pid in $pids; do wait "$pid" || fallos=1; done
respuestas=$(cat estados.* | sort | uniq -c | tr -s ' ' | tr '\n' ';')
[ "$respuestas" = ' 300 403;' ] || { echo "FALLO: respuestas$respuestas se esperaban 300 con 403"; fallos=1; }
admitidas=$(grep -c 'rate=PASSED' /tmp/acceso.log || true)
previstos=$(grep -c 'rate=REJECTED_DRY_RUN' /tmp/acceso.log || true)
echo "ráfaga: 300 solicitudes desde dos direcciones de una red, $admitidas admitidas y $previstos rechazos previstos sin aplicar"
# Dos contadores separados admitirían al menos 180.
[ "$previstos" -gt 0 ] && [ "$admitidas" -lt 180 ] || { echo 'FALLO: las dos direcciones no comparten el límite'; fallos=1; }

[ "$fallos" -eq 0 ] && echo 'ORIGEN CORRECTO EN NGINX' || { echo 'ORIGEN INCORRECTO EN NGINX'; exit 1; }
