# Herramientas PDF y Driver: licencias

El módulo **Herramientas PDF** usa un motor aparte, escrito en Python
(`resources/pdf/herramientas.py`). El sistema Laravel lo ejecuta como un programa
independiente (`MotorPdf` lo llama por línea de comandos y lee su respuesta en JSON).

| Componente | Uso | Licencia |
|---|---|---|
| PyMuPDF 1.25.5 (MuPDF) | Leer, dibujar y modificar PDF | AGPL-3.0 (o licencia comercial de Artifex) — `PyMuPDF-AGPL-3.0.txt` |
| pdf2docx 0.5.8 | PDF → Word | GPL-3.0 — `pdf2docx-GPL-3.0.txt` |
| Pillow | Imágenes | MIT-CMU |
| python-docx, fonttools | Dependencias de pdf2docx | MIT |
| OpenCV (headless), fire | Dependencias de pdf2docx | Apache-2.0 |
| NumPy, lxml | Dependencias de pdf2docx | BSD |
| LibreOffice | Word/Excel/PowerPoint → PDF (programa externo) | MPL-2.0 |
| pillow-heif (Driver) | Fotos de iPhone (HEIC) | BSD-3; incluye libheif y libde265 (LGPL-3.0) y x265 (GPL-2.0) |
| ffmpeg (Driver, programa externo) | Portadas, miniaturas y conversión de video | LGPL-2.1 / GPL según la compilación del sistema |

## Qué implica

- `resources/pdf/herramientas.py` y `resources/driver/vistas.py` se distribuyen bajo **AGPL-3.0**,
  compatible con la GPL-3.0 de pdf2docx y la GPL-2.0-o-posterior de x265.
- La AGPL pide que quien use el servicio por la red pueda obtener el código fuente del
  programa cubierto **si se modifica**. Este repositorio ya contiene el código del motor.
  Si se publica el sistema para terceros, conviene enlazar este código (o su repositorio)
  desde la página de las herramientas.
- No se modifica PyMuPDF ni pdf2docx: se instalan tal cual desde PyPI
  (`resources/pdf/requirements.txt`).
- Para evitar la AGPL por completo se puede comprar la licencia comercial de PyMuPDF a
  Artifex; el resto del sistema no cambia.

> Este resumen no es asesoría legal.
