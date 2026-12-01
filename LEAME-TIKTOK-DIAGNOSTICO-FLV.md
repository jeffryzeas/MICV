# TikTok: diagnóstico de conexión y visor FLV

Versión: 2026.12-tiktok-diagnostico-flv.1

## Actualizar un VPS que ya utiliza Mi CV

Suba los archivos de esta versión o incorpórelos a su repositorio y actualice el código en `/var/www/micv`. El parche contiene las diferencias desde **Mi-CV-TikTok-Chat-Corregido.zip**; si su código es anterior, use la versión completa y revise las diferencias en Git antes de aplicarlas. Los ZIP no incluyen `.env`, datos, sesiones, dependencias instaladas ni archivos de usuarios.

Después de actualizar el código:

```bash
cd /var/www/micv
sudo -u www-data php artisan route:clear
sudo -u www-data php artisan view:clear
sudo systemctl restart micv-tiktok
```

Esta actualización no necesita ejecutar instaladores ni migraciones, reemplazar `.env`, vaciar la base, actualizar Composer/NPM o crear servicios nuevos. El CSS está compilado. Conserva los tres dashboards y los módulos anteriores.

## Qué cambia en la detección

- Si una cuenta tiene fuentes alternativas, el capturador también comprueba su usuario principal. Las alternativas y sus tiempos de espera se conservan; ya no sustituyen al principal.
- La conexión del perfil principal utiliza el modo normal del SDK. Las fuentes adicionales continúan como salas independientes; sus comentarios no demuestran que el usuario principal sea un invitado de esa sala.
- Después de los formatos públicos del SDK y las páginas HTML, se consulta la API pública de sala por usuario. Solo se acepta una sala activa cuyo propietario coincide, conservando las comprobaciones de acceso y de LIVE del SDK.
- `room has finished` / estado 4 se informa como sala finalizada. No se etiqueta como restricción de edad por contener el campo `prompts`.
- Los errores de video continúan separados del chat. No se simulan conexiones ni comentarios.

En los registros aportados, `@jenygonzalezofc` estaba consultando la fuente alternativa `@araselis.rodrguez02`. Esto explica una parte de la búsqueda, pero no certifica que sea la única causa del fallo en su VPS.

## Ver el error exacto desde el VPS

Abra **TikTok → cuenta monitoreada → Diagnóstico de conexión**. Elija primero el perfil principal y pulse **Ejecutar comprobación**.

La vista, con los componentes existentes del sistema, muestra:

- Estado del capturador y de cada fuente, con el principal identificado.
- Hasta cuatro consultas: página de perfil, página LIVE, API de usuario y API de sala.
- HTTP, tamaño, tiempo, cabeceras seleccionadas y versión de Python/TikTokLive.
- Mensaje, línea, columna y posición del error JSON.
- JSON saneado, texto visible del HTML y presencia de estados de perfil; los scripts no se ejecutan.
- SHA-256 de los bytes originales. El informe descargado es una vista saneada y acotada; no contiene los bytes originales íntegros ni constituye una certificación forense de identidad o autenticidad.
- Descarga directa de un JSON del diagnóstico, sin guardarlo en el servidor.

Las consultas tienen tiempos de espera y se detienen ante HTTP 401, 403 o 429. No se saltan controles de acceso. Un HTTP 200 que contiene “Please wait...” no confirma que se haya recibido un perfil ni una sala.

Alternativa de consola, sin Tinker y sin escribir capturas:

```bash
sudo -u www-data php artisan micv:tiktok-diagnostico jenygonzalezofc
```

Las comprobaciones públicas desde el entorno de desarrollo recibieron HTML sin estado de perfil y una API que indicaba una sala propia finalizada. Son observaciones de otra máquina y momento, no el resultado de su VPS ni una prueba sobre participación actual como invitado. Use esta pantalla para ver la respuesta de su servidor durante el LIVE.

## Ver una transmisión FLV

En la misma pantalla encontrará **Visor de enlace FLV**. Pegue una URL HTTPS FLV vigente de TikTok CDN y pulse **Preparar video compatible**. Si el diagnóstico encuentra fuentes FLV en los campos de transmisión de la API, también ofrecerá botones para prepararlas.

El enlace facilitado en la conversación corresponde a otro LIVE y solo se utilizó como ejemplo de formato. No está incorporado al código, atribuido a Jeny ni guardado como credencial.

El adaptador hace lo siguiente:

1. Laravel crea una referencia temporal privada para el administrador. La URL firmada se guarda cifrada y no se entrega al reproductor ni al JSON descargable.
2. El servicio existente `micv-tiktok` inicia Python al solicitar la vista. Python lee el FLV por HTTPS, valida el origen/las redirecciones y respeta rechazos del servidor.
3. FFmpeg convierte el video a H.264 y, si existe audio, AAC. Produce HLS de hasta 720 píxeles de ancho, a 25 fps, para el navegador.
4. El reproductor usa hls.js o HLS nativo. Los segmentos se sirven mediante rutas privadas de Laravel; no es necesario abrir puertos adicionales.
5. Los datos del adaptador muestran estado, código/HTTP de error cuando existe y metadatos disponibles del video convertido: códec, resolución, tasa de cuadros y bytes recibidos en la preparación/finalización.

Una URL FLV no proporciona por sí sola el ID verificable de la sala de chat, la lista de invitados ni los comentarios. Los nombres numéricos del archivo no se convierten en IDs de sala. Un enlace procedente de una sala antigua puede haber caducado aunque todavía aparezca en una respuesta.

## Recursos, requisitos y caducidad

Se reutilizan el Python configurado en `TIKTOK_PYTHON`, HTTPX del entorno TikTokLive y el FFmpeg configurado en `MICV_VIDEO_FFMPEG` (o `ffmpeg` en PATH). `ffprobe`, cuando está disponible junto a FFmpeg, aporta metadatos locales; su ausencia no impide convertir. No se añade una biblioteca de Python nueva ni se requiere modificar `.env`.

La ventana mantiene seis segmentos de unos dos segundos y un segmento adicional durante la rotación. No archiva el LIVE completo. La conversión usa dos hilos de FFmpeg; por defecto se permite un video simultáneo para todo el servicio. La variable opcional `TIKTOK_VIDEOS_SIMULTANEOS` admite 1 o 2 si decide configurarla después; las conexiones de chat tienen su propio cupo.

- **Detener visor** solicita el cierre del adaptador sin pausar la captura de comentarios.
- Al cerrar o abandonar la vista, el adaptador se detiene tras unos 45 segundos sin solicitudes de la vista.
- Los archivos temporales de esta función se limpian tras cinco minutos de inactividad mientras `micv-tiktok` está ejecutándose. No se eliminan capturas ni comentarios.
- Una referencia caduca a los 30 minutos; el enlace del origen puede caducar antes. Prepare otro enlace vigente cuando corresponda.
- Si el adaptador no prepara video en 25 segundos, la vista se detiene con un mensaje. La reproducción también detecta ausencia de cuadros y errores fatales; no queda mostrando carga indefinida.

Si falla, expanda **Datos del adaptador**. Un 403 puede indicar enlace vencido o acceso rechazado; un 429 requiere esperar. `adaptador_interrumpido` indica que Python terminó sin producir estado. Verifique FFmpeg/dependencias o consulte:

```bash
journalctl -u micv-tiktok -n 80 --no-pager
```

El diagnóstico y las pruebas locales no garantizan que TikTok entregue un LIVE o su chat desde la IP del VPS. La versión expone esas incidencias y reproduce fuentes compatibles que el origen autorice, sin intentar eludir perfiles privados o verificaciones.

## Validación de esta entrega

- PHPUnit: 355 pruebas, 3243 comprobaciones.
- Python TikTok: 61 pruebas, incluyendo FLV real convertido a H.264/AAC, rotación de segmentos, URLs/redirecciones, HTTP 403, detección por propietario y sala finalizada.
- JavaScript: 30 pruebas, con HLS real en Chromium, diagnóstico incremental, errores, HTML inerte, envíos y QR existentes.
- Vista Blade real comprobada a 320, 390 y 1440 píxeles sin desbordamiento horizontal ni errores JavaScript.
- Pruebas de instalación conservadora y Telegram mantenidas; esta entrega no ejecuta instalación alguna en el VPS.

Las transmisiones de prueba son locales. No se certificó una conexión real al LIVE de Jeny desde el VPS ni se desplegaron los archivos allí.
