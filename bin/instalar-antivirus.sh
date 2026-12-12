#!/usr/bin/env bash
# Instala ClamAV como servicio para revisar los archivos del chat.
# Uso (desde la carpeta del sistema):   cd /var/www/micv && sudo bash bin/instalar-antivirus.sh
set -euo pipefail
[ "$(id -u)" -eq 0 ] || { echo "Ejecútelo con sudo: sudo bash bin/instalar-antivirus.sh"; exit 1; }
APP="$(cd "$(dirname "$0")/.." && pwd)"
USUARIO_WEB="${USUARIO_WEB:-www-data}"
echo "→ Carpeta del sistema: $APP"

echo "→ Instalando ClamAV…"
apt-get update -qq
DEBIAN_FRONTEND=noninteractive apt-get install -y -qq clamav clamav-daemon clamav-freshclam

echo "→ Descargando la base de virus (puede tardar unos minutos)…"
systemctl stop clamav-freshclam || true
freshclam || echo "  (freshclam avisó algo; se reintentará solo con el servicio)"
systemctl enable --now clamav-freshclam

echo "→ Permitiendo revisar archivos de hasta 1 GB…"
CONF=/etc/clamav/clamd.conf
for k in MaxFileSize MaxScanSize StreamMaxLength; do
  if grep -qE "^#?\s*$k\b" "$CONF"; then sed -i -E "s/^#?\s*$k\b.*/$k 1100M/" "$CONF"; else echo "$k 1100M" >> "$CONF"; fi
done
systemctl enable clamav-daemon
systemctl restart clamav-daemon

echo "→ Creando /usr/local/bin/micv-antivirus…"
cat > /usr/local/bin/micv-antivirus <<'SH'
#!/bin/sh
exec /usr/bin/clamdscan --fdpass "$@"
SH
chmod 755 /usr/local/bin/micv-antivirus

echo "→ Configurando $APP/.env…"
if grep -q '^CHAT_ANTIVIRUS=' "$APP/.env"; then
  sed -i 's#^CHAT_ANTIVIRUS=.*#CHAT_ANTIVIRUS=/usr/local/bin/micv-antivirus#' "$APP/.env"
else
  echo 'CHAT_ANTIVIRUS=/usr/local/bin/micv-antivirus' >> "$APP/.env"
fi
(cd "$APP" && sudo -u "$USUARIO_WEB" php artisan config:cache >/dev/null)

echo "→ Esperando a que el servicio cargue la base de virus…"
for i in $(seq 1 60); do [ -S /run/clamav/clamd.ctl ] && break; sleep 2; done

echo "→ Probando…"
T=$(mktemp -d); chmod 755 "$T"
echo hola > "$T/limpio.txt"
printf 'X5O!P%%@AP[4\\PZX54(P^)7CC)7}$EICAR-STANDARD-ANTIVIRUS-TEST-FILE!$H+H*' > "$T/eicar.txt"
chmod 644 "$T"/*
set +e
sudo -u "$USUARIO_WEB" /usr/local/bin/micv-antivirus --no-summary --infected "$T/limpio.txt" >/dev/null; A=$?
sudo -u "$USUARIO_WEB" /usr/local/bin/micv-antivirus --no-summary --infected "$T/eicar.txt" >/dev/null; B=$?
set -e
rm -rf "$T"
if [ "$A" -eq 0 ] && [ "$B" -eq 1 ]; then
  echo "✔ Antivirus listo: los archivos del chat ya se revisan."
else
  echo "✘ Algo falló (limpio=$A, virus=$B; se esperaba 0 y 1)."
  echo "  Si dice que no puede conectar, espere 1 minuto y vuelva a correr este script."
  echo "  Estado del servicio:  systemctl status clamav-daemon"
  exit 1
fi
