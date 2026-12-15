#!/usr/bin/env bash
# Sincronización diaria de Arjion (10.0.8.33) a Factor Humano (10.0.8.45).
#   1. Copia con rsync los documentos (sgi-dirac/archivos) y las fotos (sgi-dirac/uploads/fotos) del .33
#      a un espejo local. Solo baja lo nuevo o cambiado; no borra nada.
#   2. Corre «artisan fh:sincronizar-arjion»: usuarios y catálogos (Arjion manda), documentos nuevos y fotos.
# La lanza arjion-sincronizar.timer todos los días a la 01:30. A mano:
#   sudo arjion-sincronizar              sincroniza
#   sudo arjion-sincronizar --simular    corre todo y no guarda nada (la copia de archivos sí se hace)
#   sudo arjion-sincronizar --sin-copia  no copia archivos del .33, solo sincroniza con lo que ya hay
# Configuración: /etc/arjion/sincronizar-arjion.env · Registro: /var/log/arjion/sincronizar-arjion.log
set -uo pipefail

CONF=/etc/arjion/sincronizar-arjion.env
# shellcheck disable=SC1090
[ -r "$CONF" ] && . "$CONF"
: "${ORIGEN_SSH:=mgomezt@10.0.8.33}"
: "${ORIGEN_ARCHIVOS:=/var/www/html/sgi-dirac/archivos/}"
: "${ORIGEN_FOTOS:=/var/www/html/sgi-dirac/uploads/fotos/}"
: "${ESPEJO:=/srv/arjion/espejo-arjion}"
: "${LLAVE:=/etc/arjion/ssh/arjion33_ed25519}"
: "${APP:=/srv/arjion/fh/app/backend}"
: "${USUARIO_APP:=fh}"
: "${PHP:=php}"
: "${AVISAR:=}"
LOG=/var/log/arjion/sincronizar-arjion.log

[ "$(id -u)" -eq 0 ] || { echo "Córrelo con sudo."; exit 1; }
mkdir -p "$(dirname "$LOG")"
exec > >(tee -a "$LOG") 2>&1

# Una sola a la vez
exec 9>/run/arjion-sincronizar.lock
flock -n 9 || { echo "$(date '+%F %T') Ya hay una sincronización corriendo."; exit 0; }

COPIAR=1
ARGS=()
for a in "$@"; do
  case "$a" in
    --sin-copia) COPIAR=0 ;;
    *) ARGS+=("$a") ;;
  esac
done

echo
echo "================ $(date '+%F %T') · sincronización con Arjion ================"
AVISOS=()

copiar() { # copiar <ruta en el .33> <carpeta local> <nombre>
  local origen="$1" destino="$2" nombre="$3" salida
  mkdir -p "$destino"
  echo "-- Copiando ${nombre} de ${ORIGEN_SSH}:${origen}"
  if salida=$(rsync -a --partial --timeout=600 --stats --chown=root:"$USUARIO_APP" --chmod=D750,F640 \
      -e "ssh -i $LLAVE -o BatchMode=yes -o ConnectTimeout=20 -o StrictHostKeyChecking=accept-new -o UserKnownHostsFile=/etc/arjion/ssh/known_hosts" \
      "${ORIGEN_SSH}:${origen}" "$destino/" 2>&1); then
    echo "$salida" | grep -E "Number of (regular )?files transferred|Total transferred file size" || true
  else
    echo "$salida" | tail -5
    AVISOS+=("--aviso=No se pudieron copiar ${nombre} del .33 (rsync: $(echo "$salida" | tail -1)). Se sincronizó con la copia anterior.")
  fi
}

if [ "$COPIAR" -eq 1 ]; then
  copiar "$ORIGEN_ARCHIVOS" "$ESPEJO/archivos" "los documentos"
  copiar "$ORIGEN_FOTOS" "$ESPEJO/fotos" "las fotos"
else
  echo "-- Sin copia de archivos (--sin-copia)"
fi

echo "-- Sincronizando Factor Humano"
runuser -u "$USUARIO_APP" -- "$PHP" "$APP/artisan" fh:sincronizar-arjion --no-ansi \
  --origen="$ESPEJO/archivos" --origen-fotos="$ESPEJO/fotos" \
  ${AVISAR:+--avisar="$AVISAR"} "${AVISOS[@]}" "${ARGS[@]}"
codigo=$?
echo "== $(date '+%F %T') · terminó con código ${codigo}"
exit $codigo
