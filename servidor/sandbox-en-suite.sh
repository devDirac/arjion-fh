#!/usr/bin/env bash
# Publica el Sandbox SGI dentro del sitio de la suite: https://suite.arjion.com/sandbox/ (puerto 443).
# El sitio de Factor Humano reenvía /sandbox/ al sitio del Sandbox (puerto 8443, solo dentro del servidor),
# que no cambia. Se puede repetir; también hay que repetirlo si se vuelve a correr crear-app.sh fh.
#   sudo bash /srv/arjion/fh/app/servidor/sandbox-en-suite.sh
set -euo pipefail
[ "$(id -u)" -eq 0 ] || { echo "Córrelo con sudo."; exit 1; }

SITIO=/etc/nginx/sites-available/arjion-fh.conf
SNIPPET=/etc/nginx/snippets/arjion-sandbox.conf
IP_REAL=/etc/nginx/conf.d/01-arjion-ip-real.conf
PUERTO_SANDBOX="${PUERTO_SANDBOX:-8443}"
[ -f "$SITIO" ] || { echo "No existe $SITIO (¿está publicado Factor Humano?)."; exit 1; }

respaldo="$SITIO.antes-sandbox-$(date +%Y%m%d%H%M%S)"
cp "$SITIO" "$respaldo"

cat >"$SNIPPET" <<CONF
# Sandbox SGI dentro del sitio de la suite (servidor/sandbox-en-suite.sh de arjion-fh)
location = /sandbox  { return 301 /sandbox/app/; }
location = /sandbox/ { return 301 /sandbox/app/; }
location ^~ /sandbox/ {
    proxy_pass https://127.0.0.1:${PUERTO_SANDBOX};
    proxy_http_version 1.1;
    proxy_set_header Host \$host;
    proxy_set_header X-Real-IP \$remote_addr;
    proxy_set_header X-Forwarded-For \$proxy_add_x_forwarded_for;
    proxy_set_header X-Forwarded-Proto https;
    proxy_read_timeout 600s;   # la detección de formatos con IA puede tardar
    proxy_send_timeout 600s;
}
CONF

# El sitio del Sandbox ve la IP real del usuario cuando la petición viene de este mismo servidor
# (para los límites de intentos y la bitácora). Solo aplica a conexiones desde 127.0.0.1.
cat >"$IP_REAL" <<'CONF'
set_real_ip_from 127.0.0.1;
real_ip_header X-Real-IP;
CONF

grep -q 'snippets/arjion-sandbox.conf' "$SITIO" \
  || sed -i '0,/include snippets\/arjion-tls.conf;/s//&\n    include snippets\/arjion-sandbox.conf;/' "$SITIO"
grep -q 'snippets/arjion-sandbox.conf' "$SITIO" || { echo "No encontré dónde agregarlo en $SITIO."; exit 1; }

if nginx -t 2>&1; then
  systemctl reload nginx
  rm -f "$respaldo"
  echo
  echo "Listo: el Sandbox queda en https://suite.arjion.com/sandbox/app/"
  echo "Prueba local: $(curl -sk -o /dev/null -w '%{http_code}' -H 'Host: suite.arjion.com' https://127.0.0.1/sandbox/app/) (debe ser 200)"
else
  echo "nginx marcó error: se regresa la configuración anterior."
  cp "$respaldo" "$SITIO"; rm -f "$SNIPPET" "$IP_REAL"
  nginx -t && systemctl reload nginx
  exit 1
fi
