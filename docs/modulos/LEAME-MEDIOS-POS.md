# Mi CV · 2026.11-medios-pos.2

## Actualización del VPS

Suba el código completo a su repositorio o servidor conservando `.env`, `storage` y los archivos de sus usuarios. Esta entrega contiene la ampliación del POS actual; no instala otro sistema de ventas separado.

```bash
cd /var/www/micv
sudo bash bin/completar-sistema.sh --monitoreo
```

El comando conserva configuración y servicios existentes y no migra por defecto. Para aplicar tablas pendientes use `sudo bash bin/completar-sistema.sh --migrar`; primero crea un respaldo verificado y se detiene si el respaldo falla. Consulte [LEAME-INSTALACION-PROTEGIDA.md](LEAME-INSTALACION-PROTEGIDA.md).

## TikTok: reproducción y diagnóstico

- El reproductor detecta cuando no llegan imágenes, muestra el problema y limita los reintentos. Los eventos repetidos de carga no pueden prolongar indefinidamente la pantalla negra.
- Una URL pública renovada dentro de la misma sala cambia la dirección interna del reproductor y permite reconectar.
- Se prefieren variantes HLS de definición estándar cuando la respuesta pública las incluye; se actualizan los metadatos de video cada 90 segundos.
- **Probar señal** comprueba desde el VPS que llegue un manifiesto HLS válido. Esta prueba no afirma que sus segmentos o códecs se puedan decodificar.
- Detener la vista deja funcionando el monitoreo de comentarios. Los mensajes distinguen errores de sesión, sala terminada y ausencia de imágenes.

La reproducción depende de que TikTok entregue un stream público utilizable al VPS. No se eluden restricciones de perfiles ni de transmisiones. La prueba local con HLS real funcionó; no se ha certificado una sala real desde su VPS en esta entrega.

## Dos tipos de video

En **Video promocional** encontrará el tutorial existente y **Promocionar CV gratis**. La nueva opción permite escribir quién ofrece el servicio y el contacto público. Produce cinco escenas con CV lateral y foto ficticia, narración, subtítulos por frases, música y animación. Puede generarse aunque el registro público esté cerrado; no instruye a registrarse ni cobra por el servicio anunciado.

Ambos modos mantienen su último resultado separado. Una sola generación por administrador puede estar activa para evitar saturar el servidor. Se conserva el progreso real y la descarga MP4 directa. El motor de voz configurado en el VPS sigue siendo el que se utiliza.

## Monitoreo del VPS

Nuevo acceso exclusivo de administrador: **Monitoreo del VPS**. Muestra CPU e historial con Netdata, RAM, swap disponible en el estado, disco, carga, tiempo encendido, servicios, colas y número de trabajos fallidos. Actualiza cada diez segundos, con lectura del servidor reutilizada durante cinco segundos.

El agente escucha solo en `127.0.0.1:19999`. El panel no permite ejecutar comandos, reiniciar servicios ni consultar URLs elegidas por visitantes. Si Netdata no está disponible, siguen funcionando las métricas básicas. En servidores sin systemd se muestra que esa lista no está disponible.

## Ampliación del punto de venta

Se clonó una referencia de código abierto con licencia MIT y se adaptó su función de códigos de barras al POS de Mi CV. Consulte [REFERENCIAS-POS.md](REFERENCIAS-POS.md) para el repositorio, commit, licencias y alcance exacto.

- **Productos e inventario → Imprimir etiquetas:** búsqueda, copias por artículo, precio opcional y hoja A4 con CODE128. Los códigos deben tener de 1 a 48 caracteres ASCII imprimibles. No se guardan archivos de etiquetas.
- **Productos e inventario → Conteos de inventario:** historial separado y botón **Registrar conteo**. Cada formulario permite contar hasta 40 artículos y vence a los 30 minutos.
- Cantidad vacía significa que no se contó; 0 significa existencia cero. Cada diferencia queda en el kardex, con responsable y motivo.
- El guardado es transaccional, comprueba que el inventario no haya cambiado desde que se abrió el formulario y admite reintentar sin duplicar ajustes. Un artículo cambiado invalida todo el conteo de esa página.
- Cada negocio conserva su inventario, clientes, caja y ventas. Los conteos requieren el permiso de ajustar inventario. Las etiquetas usan el permiso de ver productos.

No se incorporaron nómina ni ventas a crédito del proyecto externo. Las funciones existentes de cotizaciones, ventas en espera, compras, comprobantes, permisos y exportaciones permanecen en Mi CV.

## Diseño y compatibilidad

Se mantienen los tres dashboards y sus vistas. Los botones de los módulos nuevos muestran iconos y texto; los componentes compartidos agregan iconos a acciones reconocibles como guardar, registrar, enviar, cancelar y descargar. Continúan las acciones visibles y los formularios separados de sus listados. Las pantallas nuevas se revisaron a 320, 390 y 1440 píxeles.

Laravel permanece en la rama 12; se actualizaron dependencias compatibles y se fijó la resolución Composer para PHP 8.2. La copia externa permanece fuera del directorio público y no carga su framework ni sus migraciones.

Consulte [infra/LEAME.md](infra/LEAME.md) para los servicios nativos y la definición alternativa de Compose, cuya construcción integral queda pendiente de validación.

## Comprobaciones de esta entrega

344 pruebas PHP, 24 JavaScript, 38 del capturador TikTok, 20 de Telegram y 15 del instalador: **441 pruebas**, además de 18 recorridos visuales en navegador.

Se ejecutaron pruebas PHP de módulos y permisos, las pruebas JavaScript del reproductor y flujos existentes, los capturadores Python y el plan del instalador. También se generó un MP4 real de cinco escenas: H.264/AAC, 1080 × 1920, 30 fps, 53,67 segundos con la voz eSpeak de pruebas. Esa voz de prueba no reemplaza la configuración neuronal de su VPS.

La comprobación visual recorrió seis pantallas nuevas o modificadas en tres tamaños, sin desbordamiento de página ni excepciones JavaScript. Las pruebas HLS incluyen reproducción real de un stream local en Chromium y casos de espera infinita, renovación de URL, sesión denegada y detención de la vista.

No se enviaron correos ni mensajes Telegram reales, ni se ejecutaron cambios en su VPS desde este entorno.
