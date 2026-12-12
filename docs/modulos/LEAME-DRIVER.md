# Driver

Unidad de archivos del administrador, al estilo Google Drive, integrada al sistema.

## Quién lo usa
- **Administrador:** dueño de todo (Mi unidad, Compartidos, Recientes, Favoritos, Enlaces públicos, Actividad, Papelera).
- **Clientes y negocios (sucursales):** solo ven lo que el admin les comparte, en «Compartido conmigo».
  - Se comparte con una persona o con **todo un negocio**.
  - Permisos: **ver** (con o sin descarga) o **editar** (subir, crear carpetas, renombrar, nuevas versiones, papelera).
  - Opcional: fecha de vencimiento. Se avisa por el chat (la campanita).
- **Enlaces públicos** (`/d/{token}`), para quien no tiene cuenta: contraseña, vencimiento, sin descarga
  (solo vista previa), máximo de descargas, pausar/activar; cuenta visitas y descargas con fecha e IP.

## Lo que hace
- Subida por partes (8 MB o lo que permita PHP), con reintentos, varias a la vez y panel de progreso.
  Sin límite de tamaño más allá del disco (siempre deja 1 GB libre).
- Arrastrar archivos o **carpetas completas**, pegar capturas con Ctrl+V.
- Cuadrícula con miniaturas o lista; ordenar; buscar por nombre y tipo; selección múltiple (Ctrl/Mayús, mantener presionado en el celular).
- Menú del clic derecho, arrastrar para mover, Ctrl+C / Ctrl+X / Ctrl+V, F2, Supr, colores de carpeta, favoritos.
- **Versiones:** subir un archivo con el mismo nombre ofrece «nueva versión» o «conservar ambos»; volver a una versión anterior.
- **Papelera** 30 días (con «Deshacer»), ZIP de carpetas o de varios elementos.
- **Vista previa de todo:** fotos (también HEIC/TIFF, con zoom y pellizco), PDF y Word/Excel/PowerPoint página por página,
  texto y CSV, audio y video.
- **Reproductor propio:** línea de tiempo con miniaturas al pasar el mouse, velocidades, repetir, imagen en imagen,
  pantalla completa, atajos como YouTube (k, j, l, flechas, m, f, 0-9), doble toque para ±10 s y recuerda dónde quedó.
  Los videos que el navegador no reproduce (HEVC de iPhone, AVI, WMV, MKV…) se convierten solos a MP4 H.264,
  con el avance a la vista.
- **Herramientas PDF:** «Editar o firmar» un PDF y guardarlo de vuelta como nueva versión o archivo nuevo;
  «Convertir a PDF» documentos e imágenes.

## Seguridad
- Archivos en `storage/app/private/driver` con nombre aleatorio `.bin` (nunca ejecutables).
- HTML, JS y código se muestran como texto plano; SVG con CSP `sandbox`; lo desconocido se descarga.
- Cada acción revisa el permiso (incluido lo heredado de las carpetas) y el vencimiento.
- Contraseñas de enlaces cifradas y con límite de intentos.

## Instalación
```bash
sudo bash bin/instalar-driver.sh
```
Instala ffmpeg y `pillow-heif`, ejecuta la migración y crea el servicio `micv-driver`
(cola `driver`, hasta 4 horas por video). En Docker es el servicio `driver` de `infra/compose.yaml`.

## Pruebas
```bash
php artisan test --filter=DriverTest
storage/app/pdf-venv/bin/python -I -m unittest discover -s tests/python -p 'test_driver*.py'
```
