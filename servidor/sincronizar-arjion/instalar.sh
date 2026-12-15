#!/usr/bin/env bash
# Instala la sincronización diaria de Arjion (.33) a Factor Humano en el servidor 10.0.8.45.
#   sudo bash instalar.sh
# Se puede repetir: no pisa la configuración ni la llave que ya existan.
set -euo pipefail
[ "$(id -u)" -eq 0 ] || { echo "Córrelo con sudo: sudo bash instalar.sh"; exit 1; }
AQUI="$(cd "$(dirname "$0")" && pwd)"
CONF=/etc/arjion/sincronizar-arjion.env
LLAVE=/etc/arjion/ssh/arjion33_ed25519
ESPEJO=/srv/arjion/espejo-arjion
USUARIO_APP=fh

id "$USUARIO_APP" >/dev/null 2>&1 || { echo "No existe el usuario $USUARIO_APP: ¿ya se instaló Factor Humano en este servidor?"; exit 1; }
command -v rsync >/dev/null || apt-get install -y rsync

echo "1) Script en /usr/local/sbin/arjion-sincronizar"
install -m 0750 -o root -g root "$AQUI/arjion-sincronizar.sh" /usr/local/sbin/arjion-sincronizar

echo "2) Configuración en $CONF"
mkdir -p /etc/arjion
if [ ! -f "$CONF" ]; then
  cat > "$CONF" <<'CONF'
# Sincronización diaria de Arjion (.33) a Factor Humano. La lee /usr/local/sbin/arjion-sincronizar.
ORIGEN_SSH=mgomezt@10.0.8.33
ORIGEN_ARCHIVOS=/var/www/html/sgi-dirac/archivos/
ORIGEN_FOTOS=/var/www/html/sgi-dirac/uploads/fotos/
ESPEJO=/srv/arjion/espejo-arjion
APP=/srv/arjion/fh/app/backend
# Correo al que llega el reporte cuando algo falla (vacío: no se avisa)
AVISAR=
CONF
  chmod 600 "$CONF"
else
  echo "   ya existía: no se cambió"
fi

echo "3) Llave SSH para leer del .33"
mkdir -p /etc/arjion/ssh && chmod 700 /etc/arjion/ssh
[ -f "$LLAVE" ] || ssh-keygen -q -t ed25519 -N "" -C "arjion-sincronizar@10.0.8.45" -f "$LLAVE"

echo "4) Espejo de archivos en $ESPEJO"
mkdir -p "$ESPEJO"
chown root:"$USUARIO_APP" "$ESPEJO" && chmod 750 "$ESPEJO"
# La copia de la migración inicial (14/12) se reutiliza para no volver a bajar ~9 GB
for par in "archivos:/srv/arjion/migracion/archivos" "fotos:/srv/arjion/migracion/fotos"; do
  nombre="${par%%:*}"; viejo="${par#*:}"
  if [ ! -e "$ESPEJO/$nombre" ] && [ -d "$viejo" ]; then
    echo "   moviendo $viejo -> $ESPEJO/$nombre"
    mv "$viejo" "$ESPEJO/$nombre"
    chown -R root:"$USUARIO_APP" "$ESPEJO/$nombre"
    find "$ESPEJO/$nombre" -type d -exec chmod 750 {} + && find "$ESPEJO/$nombre" -type f -exec chmod 640 {} +
  fi
  mkdir -p "$ESPEJO/$nombre" && chown root:"$USUARIO_APP" "$ESPEJO/$nombre" && chmod 750 "$ESPEJO/$nombre"
done

echo "5) Temporizador diario (01:30) y rotación del registro"
install -m 0644 "$AQUI/arjion-sincronizar.service" /etc/systemd/system/arjion-sincronizar.service
install -m 0644 "$AQUI/arjion-sincronizar.timer" /etc/systemd/system/arjion-sincronizar.timer
mkdir -p /var/log/arjion
cat > /etc/logrotate.d/arjion-sincronizar <<'ROT'
/var/log/arjion/sincronizar-arjion.log {
    weekly
    rotate 12
    compress
    missingok
    notifempty
}
ROT
systemctl daemon-reload
systemctl enable --now arjion-sincronizar.timer >/dev/null

cat <<FIN

Listo. Próxima ejecución:
$(systemctl list-timers arjion-sincronizar.timer --no-pager | sed -n 2p)

FALTA UN PASO: autorizar la llave en el .33. Desde este servidor corre (pide la contraseña de mgomezt una vez):

  sudo cat $LLAVE.pub | ssh mgomezt@10.0.8.33 'mkdir -p ~/.ssh && chmod 700 ~/.ssh && sed "s/^/from=\"10.0.8.45\",no-pty,no-port-forwarding,no-agent-forwarding,no-X11-forwarding /" >> ~/.ssh/authorized_keys && chmod 600 ~/.ssh/authorized_keys'

Después pruébalo sin guardar nada:   sudo arjion-sincronizar --simular
Correo de avisos (opcional):         sudo nano $CONF   (AVISAR=tu@correo)
Registro:                            sudo tail -100 /var/log/arjion/sincronizar-arjion.log
FIN
