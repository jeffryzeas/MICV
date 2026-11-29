# Corrección de vinculación QR · 2026.11-solicitudes.2

En la revisión de diseño, el identificador HTML `tgcv-qr-status` se reemplazó accidentalmente por clases de presentación. JavaScript no encontraba el estado y fallaba antes de dibujar el QR; también dejaba de mostrar los errores del capturador. El registro podía permanecer en `esperando` aunque no apareciera ninguna imagen.

Se restaura el identificador, se separan los atributos funcionales de las clases y se admite la plantilla anterior en caché. El QR se genera localmente, se renueva y se retira al terminar o caducar. Si falta la biblioteca o el servicio devuelve un error, el panel muestra el motivo y permite volver a intentar. Si había un código de acceso pendiente, ahora puede elegir **Conectar con QR en lugar de código** sin volver a copiar el api_hash guardado.

## Aplicar la versión desde Git

Incorpore el contenido del paquete a su repositorio y publique los cambios. En su VPS:

```bash
cd /var/www/micv
git pull --ff-only
sudo -u www-data php artisan optimize:clear
```

No hace falta reinstalar Python ni cambiar permisos de `/var/www` para este fallo de pantalla. Abra **Telegram del sistema** y recargue completamente la página con **Ctrl + F5**. Si el intento anterior venció, cancele la vinculación o vuelva a generar un QR. Desde el teléfono: **Telegram → Ajustes → Dispositivos → Vincular dispositivo**. Si Telegram solicita verificación en dos pasos, introdúzcala en el formulario que aparecerá después de aprobar el QR.

## Diagnóstico sin Tinker

```bash
cd /var/www/micv
sudo -u www-data php artisan micv:telegram-diagnostico --python
```

Este comando consulta el último estado y comprueba que Python y Telethon estén disponibles. No inicia sesión, no contacta Telegram, no muestra números, credenciales ni tokens y no modifica la cuenta. No necesita crear la carpeta de configuración de PsySH/Tinker. Un código de salida 1 señala una comprobación pendiente o el error del último intento, no necesariamente un fallo de instalación.

Si el intento permanece `en_cola`, compruebe el servicio:

```bash
systemctl is-active micv-telegram-login
journalctl -u micv-telegram-login -n 35 --no-pager
```

Que un trabajo termine como DONE no acredita que la cuenta haya quedado conectada. La confirmación real se refleja como `conectada`; `esperando` significa que la vinculación espera aprobación. El QR sigue siendo temporal y la sesión aprobada queda a nivel del sistema.

## Verificación

**271 pruebas PHP, 2668 aserciones**, y **4 pruebas de Chromium** sobre el HTML real de Blade: cola, QR visible y renovación; compatibilidad con la vista antigua; errores del proceso; biblioteca no disponible. También se verifican cambio de código a QR, contraseña en dos pasos, cuenta compartida, cancelación, expiración, permisos y diagnóstico sin filtrar credenciales. Las pruebas utilizan datos ficticios y no vinculan cuentas reales.
