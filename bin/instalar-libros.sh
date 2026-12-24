#!/usr/bin/env bash
# Instala o repara SOLO el trabajador de Libros KDP (micv-libros): escribe capítulos con Gemini y arma
# el PDF, la portada y el EPUB. No reinstala el sistema ni toca los demás servicios.
# Uso: sudo bash bin/instalar-libros.sh            (opcional: MICV_USUARIO=www-data MICV_PHP_BIN=/usr/bin/php)
set -Eeuo pipefail
micv_raiz="$(cd -- "$(dirname -- "${BASH_SOURCE[0]}")/.." && pwd)"
cd "$micv_raiz"
[[ $EUID -eq 0 ]] || { echo 'Ejecútelo con sudo: sudo bash bin/instalar-libros.sh' >&2; exit 1; }
[[ -f .env && -f vendor/autoload.php ]] || { echo 'Ejecútelo dentro del sistema instalado (con .env y vendor).' >&2; exit 1; }
micv_php="${MICV_PHP_BIN:-$(command -v php)}"
micv_usuario="${MICV_USUARIO:-www-data}"
[[ "$micv_php" =~ ^/[A-Za-z0-9_./+-]+$ ]] || { echo 'Ruta de PHP inválida.' >&2; exit 1; }
id "$micv_usuario" >/dev/null
command -v systemctl >/dev/null || { echo 'Este servidor no usa systemd.' >&2; exit 1; }

echo '[0/4] Herramientas PDF (poppler-utils y qpdf)…'
if ! command -v pdfinfo >/dev/null || ! command -v pdftotext >/dev/null || ! command -v qpdf >/dev/null; then
    DEBIAN_FRONTEND=noninteractive apt-get install -y poppler-utils qpdf
fi
echo '[1/4] Base de datos al día…'
runuser -u "$micv_usuario" -- "$micv_php" artisan migrate --force
runuser -u "$micv_usuario" -- "$micv_php" artisan optimize:clear >/dev/null

echo '[2/4] Creando el servicio micv-libros…'
micv_tmp="$(mktemp -d)"
trap 'rm -rf -- "$micv_tmp"' EXIT
python3 resources/instalacion/servicios.py --raiz "$micv_raiz" --php "$micv_php" --usuario "$micv_usuario" --destino "$micv_tmp" >/dev/null
[[ -f "$micv_tmp/micv-libros.service" ]] || { echo 'No se generó micv-libros.service. Actualice el código (git pull).' >&2; exit 1; }
install -m 644 "$micv_tmp/micv-libros.service" /etc/systemd/system/micv-libros.service
systemd-analyze verify /etc/systemd/system/micv-libros.service
systemctl daemon-reload

echo '[3/4] Encendiéndolo (y que arranque solo al reiniciar el servidor)…'
systemctl enable micv-libros >/dev/null
systemctl restart micv-libros
sleep 2

echo '[4/4] Comprobación'
if systemctl is-active --quiet micv-libros; then
    echo '✓ micv-libros está corriendo.'
else
    echo '✗ micv-libros no arrancó. Últimas líneas del registro:' >&2
    journalctl -u micv-libros -n 20 --no-pager >&2 || true
    exit 1
fi
runuser -u "$micv_usuario" -- "$micv_php" artisan optimize >/dev/null
micv_pend="$(runuser -u "$micv_usuario" -- "$micv_php" artisan tinker --execute 'echo DB::table("jobs")->where("queue","libros")->count();' 2>/dev/null | tail -1)"
echo "Tareas de libros en espera: ${micv_pend:-0} (se procesan solas, una por una)."
echo 'Para ver cómo avanza: sudo journalctl -u micv-libros -f'
