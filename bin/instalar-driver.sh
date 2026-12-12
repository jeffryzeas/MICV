#!/usr/bin/env bash
# Instala el Driver: ffmpeg (videos), motor de vistas previas (Python) y su trabajador en segundo plano.
# Uso: sudo bash bin/instalar-driver.sh
set -Eeuo pipefail
micv_raiz="$(cd -- "$(dirname -- "${BASH_SOURCE[0]}")/.." && pwd)"
micv_php="${MICV_PHP_BIN:-$(command -v php)}"
micv_usuario="${MICV_WEB_USUARIO:-www-data}"
[[ $EUID -eq 0 ]] || { echo 'Ejecute: sudo bash bin/instalar-driver.sh' >&2; exit 1; }
[[ "$micv_raiz" != *[[:space:]]* && "$micv_php" != *[[:space:]]* ]] || { echo 'Use rutas sin espacios.' >&2; exit 1; }
[[ -f "$micv_raiz/.env" && -f "$micv_raiz/vendor/autoload.php" ]] || { echo 'Falta el proyecto base instalado (.env y vendor).' >&2; exit 1; }
id "$micv_usuario" >/dev/null
cd "$micv_raiz"

echo '→ ffmpeg (portadas, miniaturas de la línea de tiempo y conversión de videos)'
if command -v apt-get >/dev/null; then
  export DEBIAN_FRONTEND=noninteractive
  apt-get update
  apt-get install -y --no-install-recommends ffmpeg
fi
command -v ffmpeg >/dev/null && command -v ffprobe >/dev/null || { echo 'Instale ffmpeg y ffprobe.' >&2; exit 1; }

echo '→ Motor de vistas previas (usa el entorno de Herramientas PDF)'
micv_venv="$micv_raiz/storage/app/pdf-venv"
if [[ ! -x "$micv_venv/bin/python" ]]; then
  bash "$micv_raiz/bin/instalar-pdf.sh"
fi
"$micv_venv/bin/python" -m pip install --disable-pip-version-check --no-cache-dir -r resources/driver/requirements.txt
"$micv_venv/bin/python" -I -c 'import fitz, PIL, pillow_heif; print("Vistas previas listas (HEIC incluido)")'

echo '→ Carpeta privada del Driver'
mkdir -p storage/app/private/driver
chown -R "$micv_usuario:$micv_usuario" storage/app/private/driver
chmod 700 storage/app/private/driver

echo '→ Configuración'
grep -q '^MICV_FFMPEG=' .env || printf '\nMICV_FFMPEG=%s\nMICV_FFPROBE=%s\n' "$(command -v ffmpeg)" "$(command -v ffprobe)" >> .env
runuser -u "$micv_usuario" -- "$micv_php" artisan migrate --force --path=database/migrations/2026_12_12_000001_driver.php
runuser -u "$micv_usuario" -- "$micv_php" artisan optimize:clear

echo '→ Trabajador en segundo plano (videos y vistas previas)'
cat > /etc/systemd/system/micv-driver.service <<EOF2
[Unit]
Description=Driver: vistas previas y videos - Mi CV
After=network.target
[Service]
Type=simple
User=$micv_usuario
WorkingDirectory=$micv_raiz
ExecStart=$micv_php $micv_raiz/artisan queue:work driver --queue=driver --sleep=2 --tries=1 --timeout=14700 --max-time=21600 --memory=1024
Restart=always
RestartSec=5
KillMode=mixed
TimeoutStopSec=60
Nice=10
UMask=0077
[Install]
WantedBy=multi-user.target
EOF2
systemctl daemon-reload
systemctl enable --now micv-driver.service
systemctl restart micv-driver.service

cat <<MSG

Driver instalado.
  • Entre como administrador a «Driver» en el menú.
  • Los archivos se suben por partes de hasta 8 MB: no hay límite de tamaño más allá del disco.
  • La papelera se vacía sola a los 30 días (driver:limpiar, todos los días a las 3:40). Debe estar activo el cron:
      * * * * * cd $micv_raiz && php artisan schedule:run >> /dev/null 2>&1
  • Estado del trabajador:  systemctl status micv-driver
MSG
