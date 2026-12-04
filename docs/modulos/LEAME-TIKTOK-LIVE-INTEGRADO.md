# TikTok: reproductor único y búsqueda de sala desde el usuario

Versión `2026.12-tiktok-live-integrado.1`.

## Cambios de uso

Se retiró el apartado **Visor de enlace FLV**, su formulario y sus rutas de entrada manual. La reproducción vuelve a estar únicamente en **TikTok → cuenta monitoreada → Transmisión → Reproducir LIVE**. No hay que pegar enlaces de video.

El capturador recibe las fuentes públicas de la sala conectada. Si entrega HLS, el reproductor lo abre; si entrega FLV, lo adapta automáticamente a HLS H.264/AAC con Python y FFmpeg. Si una señal HLS no entrega cuadros y existe una fuente FLV de esa misma sala, intenta esa adaptación una vez. Se mantienen los controles de detener y probar señal, la vigilancia de cuadros y los errores visibles.

Las **Fuentes alternativas del LIVE** admiten los @usuarios conocidos, tanto anfitriones como invitados. Ya no desactivan el video ni ocultan el reproductor. El perfil principal se sigue consultando y el historial identifica la fuente y el ID real de cada sala.

## Resolver una sala sin conocer al anfitrión

El nombre del anfitrión no es necesario para abrir un chat: sí hace falta un ID de sala que TikTok publique y una conexión que el servicio acepte.

La búsqueda desde cada @usuario comprueba:

1. Las referencias de LIVE del SDK y de la API de usuario.
2. Los estados JSON públicos de la página del perfil y de `/live`.
3. La sala raíz publicada en `/live`, aunque el titular sea otra cuenta o no venga su nombre.
4. El `common.room_id` del JSON de metadatos de transmisión asociado al usuario consultado. No se deduce del nombre del FLV.
5. La sala raíz activa devuelta por la API de sala consultada con ese usuario, aunque falte el titular.

Cada candidato pasa por la comprobación de LIVE y la conexión WebSocket del SDK. Las recomendaciones, IDs de archivos de video, números con precisión perdida y referencias de otras cuentas no se convierten en salas. La presencia en una sala no se afirma únicamente porque su título mencione un nombre.

Cuando se conecta, los comentarios se guardan y aparecen aunque el titular no venga informado. La vista indica **Anfitrión no identificado** y conserva la cuenta consultada y el ID de sala. Si posteriormente se consulta otra cuenta que lleva a otra sala, sus comentarios se archivan con su propia procedencia.

La ausencia de video, foto o nombre del anfitrión no impide guardar mensajes de un chat conectado. Los comentarios públicos de personas con perfil privado se normalizan como los demás; no se accede al contenido privado de esos perfiles.

## Qué se comprobó con los usuarios indicados

Se consultó `@jenygonzalezofc` directamente, sin solicitar al usuario un enlace o el nombre del anfitrión. Las pruebas de conexión ejecutadas desde el entorno de desarrollo **no abrieron un chat ni recibieron comentarios**.

Hubo respuestas HTML sin perfil legible y respuestas que permitían leer datos de su sala propia. La API devolvió una sala propia marcada como finalizada. La búsqueda terminó con `sala_no_publicada / SalaNoDeterminada`, etapa `api_sala`: no se obtuvo una referencia verificable de la sala actual donde pudiera estar como invitada. Una consulta pública adicional de detalle de perfil tampoco entregó un ID de sala.

Esto describe lo recibido por esta máquina durante la prueba, no determina si Jeny estaba participando en un LIVE ni sustituye una prueba desde el VPS. La versión no simula una conexión para mostrar éxito y no afirma que ese caso esté resuelto. Si TikTok no publica la asociación del invitado con una sala, el @ por sí solo no permite calcularla. La búsqueda automática conserva el usuario y los reintentos.

El usuario confirmó posteriormente que Jeny ya no estaba activa y facilitó `@c1l2b2`, indicando que estaba como invitado. Se ejecutó el capturador con ese @, sin enlaces ni un nombre de anfitrión. No abrió un WebSocket ni recibió comentarios. El diagnóstico posterior obtuvo HTTP 200 en las cuatro consultas: las dos páginas no contenían un perfil legible, y las dos API indicaban sala finalizada. El JSON del stream incluía un `room_id` de esa sala, pero no una referencia verificable del LIVE actual como invitado. No se presenta como perfil privado ni como conexión exitosa.

La comprobación adicional en el navegador automatizado no pudo cargar TikTok por `ERR_CERT_AUTHORITY_INVALID` en este entorno. No se desactivó la validación de certificados. Esta limitación del entorno tampoco demuestra que el usuario no esté en LIVE.

## Diagnóstico y reducción de consultas

La pantalla **Diagnóstico de conexión** conserva las respuestas HTTP, los errores JSON con línea/columna/posición, el texto HTML saneado, los candidatos encontrados en metadatos y los hashes. Sigue permitiendo descargar el JSON directamente.

El capturador reutiliza durante 20 segundos las respuestas públicas de perfil/LIVE dentro de un mismo intento. Esto evita que el SDK lea una página y la recuperación vuelva a pedir la misma inmediatamente. No se comparte contenido entre cuentas ni se guardan esas páginas en la base. HTTP 401/403/429 interrumpe las consultas del intento y se respeta la espera; los errores no se etiquetan como perfil privado por defecto.

Referencia del SDK utilizado, sin cambiar su versión: [TikTokLive](https://github.com/isaackogan/TikTokLive), [conexión mediante room_id](https://github.com/isaackogan/TikTokLive/blob/master/TikTokLive/client/client.py).

## Actualizar el VPS existente

Actualice los archivos del código mediante su repositorio o el ZIP completo. El parche contiene los cambios desde `Mi-CV-TikTok-Diagnostico-FLV.zip`.

```bash
cd /var/www/micv
sudo -u www-data php artisan route:clear
sudo -u www-data php artisan view:clear
sudo systemctl restart micv-tiktok
```

Esta entrega no requiere instalador, migraciones ni cambios de `.env`. Los ZIP excluyen datos, configuraciones privadas, dependencias y archivos de usuarios. Los tres dashboards se conservan.

La versión completa retira estos archivos del código:

```text
public/js/tiktok-flv.js
resources/views/admin/tiktok/visor-flv.blade.php
```

Si aplica solamente el parche, pueden quedar físicamente en la instalación anterior, pero no tienen rutas ni se cargan. Puede retirar esas dos rutas al incorporar los cambios en Git. El archivo `ARCHIVOS-RETIRADOS-TIKTOK.json` documenta únicamente estas bajas; no es un script de borrado ni afecta datos.

## Seguridad y recursos de la reproducción

La preparación solo acepta la fuente FLV que el capturador haya recibido para un LIVE conectado de esa cuenta. Se rechazó la entrada libre de URLs. Laravel crea una referencia temporal cifrada, vinculada al administrador, a la cuenta y al LIVE. Las rutas de sus segmentos requieren autorización y dejan de estar disponibles cuando la captura deja de estar activa.

La preparación se reutiliza para el mismo administrador/sala/fuente, con exclusión mutua para evitar conversiones duplicadas. La señal se procesa en el servicio existente `micv-tiktok`, con un cupo separado del chat. No se archiva el LIVE completo: seis segmentos rotativos y uno adicional durante la eliminación. El cierre de la vista deja de mantener la conversión; esta se detiene tras unos 45 segundos de inactividad. La limpieza de temporales ocurre después de cinco minutos mientras el servicio está ejecutándose.

Se reutilizan el Python de TikTokLive/HTTPX y FFmpeg existentes. No se instalaron proxies, servicios de pago ni sistemas para eludir verificaciones. Un rechazo, un enlace vencido, la ausencia de FFmpeg o una señal incompatible siguen produciendo una incidencia visible sin deshacer los comentarios guardados.

## Validación

Las pruebas cubren salas con titular distinto o ausente, lectura del ID del JSON de transmisión, perfiles y procedencias separados, comentarios guardados sin video, preparación privada vinculada al LIVE, cancelación durante preparación, recuperación desde HLS y reproducción de cuadros reales en Chromium. Las transmisiones sintéticas se identifican como pruebas y no certifican una conexión real a Jeny.

Consulte [PRUEBAS-TIKTOK-LIVE-INTEGRADO.md](PRUEBAS-TIKTOK-LIVE-INTEGRADO.md). La vista se verificó a 320, 390 y 1440 píxeles y conserva el diseño del sistema. No se desplegó en el VPS durante esta preparación.
