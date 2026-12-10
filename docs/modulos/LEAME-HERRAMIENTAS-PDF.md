# Herramientas PDF

Módulo con 16 herramientas para documentos: convertir (PDF ↔ Word, imagen ↔ PDF),
organizar (ordenar, eliminar, rotar, unir, dividir), editar y firmar (editor visual)
y optimizar (comprimir, marca de agua, numerar, proteger y quitar contraseña).

## Acceso
- Solo el **administrador** por defecto.
- En *Herramientas PDF → ¿Quién puede usar…?* el admin habilita **negocios** y/o **clientes**.
- En los negocios, el encargado entra directo; su personal necesita el permiso
  «Herramientas PDF» (en *Mi equipo*). El perfil «Operador» ya lo trae.

## Instalación en el servidor
```bash
sudo bash bin/instalar-pdf.sh
```
Instala LibreOffice (sin interfaz), crea `storage/app/pdf-venv` con
`resources/pdf/requirements.txt`, ejecuta la migración y agrega `MICV_PDF_PYTHON` al `.env`.

## Cómo funciona
- Cada archivo se sube por separado a un **trabajo** privado
  (`storage/app/private/pdf/{uuid}`), así ninguna petición pasa del límite de 25 MB.
- `App\Services\MotorPdf` ejecuta `resources/pdf/herramientas.py` con límite de
  tiempo (`MICV_PDF_TIEMPO`) y de memoria (`MICV_PDF_MEMORIA_MB`).
- Se revisa el contenido real de cada archivo (no solo la extensión).
- Cada trabajo es solo de quien lo creó; los archivos se borran solos con
  `php artisan pdf:limpiar` (cada 30 minutos, a las `MICV_PDF_HORAS` horas).
- Imagen → PDF inserta los JPG y PNG sin recomprimir (misma calidad) y respeta el
  giro EXIF de las fotos del celular.
- El editor escribe derecho aunque la página esté girada, y si un texto no cabe alarga
  la caja antes de achicar la letra.

## Variables (.env)
| Variable | Por defecto |
|---|---|
| `MICV_PDF_PYTHON` | `storage/app/pdf-venv/bin/python` |
| `MICV_SOFFICE` | se busca `soffice` en el sistema |
| `MICV_PDF_MAX_MB` | 25 |
| `MICV_PDF_MAX_ARCHIVOS` | 40 por trabajo |
| `MICV_PDF_MAX_PAGINAS` | 500 |
| `MICV_PDF_TIEMPO` | 240 segundos |
| `MICV_PDF_HORAS` | 2 |

## Pruebas
```bash
php artisan test --filter=HerramientasPdfTest
storage/app/pdf-venv/bin/python -I -m unittest discover -s tests/python -p 'test_pdf*.py'
```

## Licencias
Ver `licencias/HERRAMIENTAS-PDF.md` (PyMuPDF AGPL-3.0, pdf2docx GPL-3.0).
