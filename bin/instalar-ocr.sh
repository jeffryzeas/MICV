#!/usr/bin/env bash
# Instala lo necesario para «Importar CV (PDF o foto)»:
#  - poppler-utils: leer el texto, las columnas y la foto de los PDF.
#  - tesseract-ocr (+ español e inglés): leer CV escaneados o en imagen (PNG/JPG).
# Uso: sudo bash bin/instalar-ocr.sh
set -Eeuo pipefail
[[ $EUID -eq 0 ]] || { echo 'Ejecute: sudo bash bin/instalar-ocr.sh' >&2; exit 1; }

if command -v apt-get >/dev/null; then
  export DEBIAN_FRONTEND=noninteractive
  apt-get update
  apt-get install -y --no-install-recommends poppler-utils tesseract-ocr tesseract-ocr-spa tesseract-ocr-eng
elif command -v dnf >/dev/null; then
  dnf install -y poppler-utils tesseract tesseract-langpack-spa tesseract-langpack-eng
else
  echo 'Instale manualmente: poppler-utils, tesseract-ocr y el idioma español (spa).' >&2
  exit 1
fi

echo '→ Comprobando'
for b in pdftotext pdftoppm pdfimages pdfinfo tesseract; do
  command -v "$b" >/dev/null || { echo "Falta $b" >&2; exit 1; }
done
tesseract --list-langs 2>&1 | grep -qx spa || { echo 'Falta el idioma español de Tesseract (tesseract-ocr-spa).' >&2; exit 1; }
echo "Listo: $(tesseract --version 2>&1 | head -1) · $(pdftotext -v 2>&1 | head -1)"
echo 'Ya puede usar «Clientes → Importar CV (PDF o foto)».'
