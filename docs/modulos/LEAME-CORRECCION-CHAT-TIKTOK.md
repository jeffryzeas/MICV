# TikTok · captura de comentarios y detección pública

Versión `2026.12-tiktok-chat.1`.

## Aplicar en el VPS existente

Suba los archivos del parche sobre la instalación existente en `/var/www/micv`, conservando `.env`, `storage` y la base. El parche no incluye esos datos ni cambia las dependencias.

```bash
cd /var/www/micv
sudo systemctl restart micv-tiktok
journalctl -u micv-tiktok -n 60 --no-pager
```

**Esta corrección no requiere ejecutar el instalador ni migraciones.** Solo se reinicia el servicio de captura para que PHP y Python carguen el código nuevo. El reinicio interrumpe brevemente las conexiones activas; el monitoreo se reanuda automáticamente y el historial permanece.

## Qué mostraban los registros

Los errores `JSONDecodeError`, `ValueError` y `TypeError` ocurrían durante intentos de conexión o detección. No confirmaban que se hubiera abierto el chat. `SalaNoDeterminada` tampoco demostraba que un perfil fuese privado. Un `AgeRestrictedError` es una denegación de acceso del servicio y se sigue respetando.

## Correcciones

- Los errores de interpretación anteriores al establecimiento del chat permiten continuar con la detección alternativa pública. Si ya se estableció la conexión o el fallo está en el servicio de firma, no se inicia una cadena adicional de consultas de perfiles.
- Se leen estados públicos de la página del perfil y de `/live`, incluidos los bloques `LiveRoom.liveRoomUserInfo.user`. Se comprueba que correspondan al usuario solicitado y no se utilizan recomendaciones ni salas de otras cuentas.
- Si la página no proporciona un perfil legible, se informa `perfil_no_legible`; no se presenta como una ausencia confirmada de LIVE. Las respuestas incompatibles o ilegibles esperan dos minutos antes de reintentar.
- Metadatos vacíos, JSON inválido, fallos de transporte o respuestas 5xx de la consulta opcional de sala no bloquean por sí solos la apertura del chat público. Permanecen las comprobaciones del SDK y las denegaciones 401/403, los límites 429 y los avisos restrictivos.
- Los fallos de caché de video, cola de fotos o preparación de notificaciones Telegram quedan separados de la transacción que guarda los comentarios. Se registran como incidencias auxiliares y no revierten el LIVE ni sus mensajes.
- El panel distingue el servicio activo de un chat confirmado y puede mostrar comentarios sin señal de video.
- El diagnóstico agrega la etapa: `sala_html`, `sala_api`, `comprobacion_live`, `firma`, `perfil_html` o `live_html`. No imprime firmas, cookies, URLs privadas ni cuerpos remotos.

## Interpretar el siguiente intento

- `LIVE guardado` significa que Laravel recibió la apertura y registró una sala. La cantidad de comentarios aumenta con los mensajes entregados por TikTok.
- `perfil_no_legible` indica que no hubo información suficiente en la respuesta pública; no confirma que no exista un LIVE.
- Un fallo en la etapa `firma` identifica un problema anterior a la apertura del chat en el servicio de firma o su respuesta. No se soluciona fabricando una sala o presentando una conexión falsa.
- `acceso_live_pendiente` mantiene el monitoreo y respeta la denegación del servicio. Esta corrección no ofrece acceso a transmisiones restringidas.

La captura depende de que TikTok y el proveedor de firma entreguen acceso al chat público desde el VPS. Se verificó con respuestas y eventos simulados y con pruebas de persistencia y navegador; no se afirma que una sala real de su VPS haya conectado desde este entorno.

## Validación

Pruebas Python de lectura y conexión pública, pruebas PHP de captura e integridad, regresión del sistema y pruebas de navegador que comprueban la presentación de comentarios sin video y la diferencia entre servicio activo y chat pendiente. No se enviaron mensajes reales a Telegram ni se modificó la base del VPS.
