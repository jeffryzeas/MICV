#!/usr/bin/env bash
# Instala el motor de Herramientas PDF (PyMuPDF, pdf2docx, Pillow y LibreOffice).
# Uso: sudo bash bin/instalar-pdf.sh
set -Eeuo pipefail
micv_raiz="$(cd -- "$(dirname -- "${BASH_SOURCE[0]}")/.." && pwd)"
micv_php="${MICV_PHP_BIN:-$(command -v php)}"
micv_usuario="${MICV_WEB_USUARIO:-www-data}"
[[ $EUID -eq 0 ]] || { echo 'Ejecute: sudo bash bin/instalar-pdf.sh' >&2; exit 1; }
[[ "$micv_raiz" != *[[:space:]]* && "$micv_php" != *[[:space:]]* ]] || { echo 'Use rutas sin espacios.' >&2; exit 1; }
[[ -f "$micv_raiz/.env" && -f "$micv_raiz/vendor/autoload.php" ]] || { echo 'Falta el proyecto base instalado (.env y vendor).' >&2; exit 1; }
id "$micv_usuario" >/dev/null
cd "$micv_raiz"

echo '→ Paquetes del sistema (Python y LibreOffice sin interfaz gráfica)'
if command -v apt-get >/dev/null; then
  export DEBIAN_FRONTEND=noninteractive
  apt-get update
  apt-get install -y --no-install-recommends python3 python3-venv libreoffice-writer-nogui libreoffice-calc-nogui libreoffice-impress-nogui fonts-dejavu fonts-liberation fonts-crosextra-carlito fonts-crosextra-caladea \
    || apt-get install -y --no-install-recommends python3 python3-venv libreoffice-writer libreoffice-calc libreoffice-impress fonts-dejavu fonts-liberation
else
  command -v python3 >/dev/null || { echo 'Instale python3 y python3-venv.' >&2; exit 1; }
  command -v soffice >/dev/null || echo 'Aviso: no se encontró LibreOffice (soffice). Word → PDF no funcionará hasta instalarlo.' >&2
fi

echo '→ Entorno de Python del motor PDF'
micv_venv="$micv_raiz/storage/app/pdf-venv"
python3 -m venv "$micv_venv"
"$micv_venv/bin/python" -m pip install --disable-pip-version-check --no-cache-dir --upgrade pip
"$micv_venv/bin/python" -m pip install --disable-pip-version-check --no-cache-dir -r resources/pdf/requirements.txt
"$micv_venv/bin/python" -I -c 'import fitz, pdf2docx, PIL; print("Motor PDF listo:", fitz.VersionBind)'

echo '→ Carpeta privada de trabajos'
mkdir -p storage/app/private/pdf
chown -R "$micv_usuario:$micv_usuario" storage/app/private/pdf "$micv_venv"
chmod 700 storage/app/private/pdf

echo '→ Configuración'
if grep -q '^MICV_PDF_PYTHON=' .env; then
  sed -i "s#^MICV_PDF_PYTHON=.*#MICV_PDF_PYTHON=$micv_venv/bin/python#" .env
else
  printf '\nMICV_PDF_PYTHON=%s\n' "$micv_venv/bin/python" >> .env
fi
soffice_ruta="$(command -v soffice || true)"
if [[ -n "$soffice_ruta" ]] && ! grep -q '^MICV_SOFFICE=' .env; then printf 'MICV_SOFFICE=%s\n' "$soffice_ruta" >> .env; fi

runuser -u "$micv_usuario" -- "$micv_php" artisan migrate --force --path=database/migrations/2026_12_10_000001_herramientas_pdf_acceso.php
runuser -u "$micv_usuario" -- "$micv_php" artisan optimize:clear

echo '→ Prueba rápida'
tmp="$(mktemp -d)"
"$micv_venv/bin/python" -I -c "import fitz; d=fitz.open(); d.new_page().insert_text((72,72),'Mi CV'); d.save('$tmp/p.pdf')"
"$micv_venv/bin/python" -I resources/pdf/herramientas.py info --entrada "$tmp/p.pdf" --salida "$tmp/s"
printf 'Hola' > "$tmp/n.txt"
"$micv_venv/bin/python" -I resources/pdf/herramientas.py word_a_pdf --entrada "$tmp/n.txt" --salida "$tmp/s" || echo 'Aviso: Word → PDF falló; revise LibreOffice.' >&2
rm -rf "$tmp"

cat <<MSG

Herramientas PDF instaladas.
  • Entre como administrador a «Herramientas PDF» en el menú.
  • Ahí decide si las habilita para negocios y clientes.
  • Los archivos se borran solos (pdf:limpiar cada 30 minutos). Debe estar activo el cron:
      * * * * * cd $micv_raiz && php artisan schedule:run >> /dev/null 2>&1
  • Peso máximo por archivo: MICV_PDF_MAX_MB (25 MB). Debe caber en upload_max_filesize de PHP y en client_max_body_size de Nginx.
MSG
