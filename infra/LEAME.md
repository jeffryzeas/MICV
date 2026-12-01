# Infraestructura de Mi CV

## VPS actual: instalación nativa recomendada

Después de subir esta versión completa a `/var/www/micv`, conservando `.env` y `storage`:

```bash
cd /var/www/micv
sudo bash bin/instalar-sistema.sh --monitoreo
```

El instalador existente prepara dependencias PHP/Node/Python, Chromium, FFmpeg, eSpeak y voz neuronal cuando el servidor es compatible; ejecuta migraciones y configura Nginx y los nueve trabajadores del sistema, además del planificador y la limpieza frecuente de informes. `--monitoreo` incorpora el agente Netdata local. No reescribe un sitio HTTPS existente. Gmail y Telegram se vinculan desde el panel y sus credenciales existentes se conservan.

En un VPS nuevo utilice `--dominio su-dominio.com --https-correo su-correo@example.com --monitoreo`. Las plantillas revisables de los servicios y del sitio están en `resources/instalacion/servicios.py`. Para revisar el plan sin instalar nada:

```bash
bash bin/instalar-sistema.sh --plan --monitoreo
```

Para añadir solamente el agente a una instalación ya preparada:

```bash
sudo bash bin/instalar-monitoreo.sh
```

## Docker Compose: despliegue alternativo

Se incluyen definiciones de infraestructura para una instalación **separada**: PHP 8.4-FPM, Nginx, MySQL 8.4, Chromium, FFmpeg, eSpeak, Python para TikTok/Telegram, nueve trabajadores, planificador y limpieza. El POS utiliza la misma aplicación y base de datos; no arranca el proyecto Laravel 10 de referencia.

**Validación pendiente:** se validó la definición de Compose, pero no se completó la construcción ni el arranque integral de sus imágenes en este entorno. La primera construcción agotó el espacio disponible; los siguientes intentos con una base menor encontraron errores de acceso a los repositorios de Alpine dentro de Docker. Para el VPS actual utilice la instalación nativa indicada arriba. No trate la variante Docker como un despliegue ya probado.

Requiere Docker Engine y Compose v2, espacio para construir imágenes con Chromium y memoria suficiente para los trabajos de video. No ejecute el despliegue alternativo contra la base de datos nativa existente sin preparar una migración y respaldo.

```bash
bash bin/infraestructura.sh preparar
# Editar infra/.env: APP_URL y, si corresponde, SESSION_SECURE_COOKIE=true.
bash bin/infraestructura.sh validar
bash bin/infraestructura.sh construir
bash bin/infraestructura.sh iniciar
bash bin/infraestructura.sh estado
```

`preparar` genera claves aleatorias una sola vez y no reemplaza una configuración existente. No publique ni suba a Git `infra/.env`: contiene la clave de cifrado que permite leer los datos privados del sistema. Conserve una copia privada junto al respaldo de base de datos y archivos.

El HTTP se publica por defecto solamente en `127.0.0.1:8088`, para colocar el proxy HTTPS del VPS delante. MySQL y PHP-FPM no publican puertos. Los volúmenes `datos` y `archivos` conservan la base de datos y `storage`. El servicio `preparar` ejecuta migraciones antes de iniciar los demás procesos. Acceda a `/instalar` para crear el primer administrador; no se crean credenciales predeterminadas.

```bash
bash bin/infraestructura.sh logs
# Después de actualizar el código:
bash bin/infraestructura.sh actualizar
```

La actualización construye primero, luego detiene solamente este proyecto y recrea los servicios y migraciones. Prevea una ventana de mantenimiento y respalde previamente. No elimine los volúmenes para actualizar.

Los registros de contenedores rotan a 3 archivos de 10 MB por servicio. Los informes TikTok mantienen la limpieza de archivos temporales a los cinco minutos; las capturas y la base de datos conservan su historial. Las copias históricas de CV enviados continúan sin almacenarse.

El panel de monitoreo dentro de un contenedor muestra los recursos que expone ese entorno y las colas. Los servicios systemd y el Netdata de `127.0.0.1` corresponden a la instalación nativa; no se presentan como métricas del host desde una red Docker aislada. Utilice también `docker compose ps` y `logs` para revisar los contenedores.

La imagen incluye eSpeak. Las voces neuronales y modelos opcionales requieren su propia instalación compatible; no se afirma que estén incluidos en esta imagen.

Para entornos con proxy/CA propios, el Dockerfile admite el secreto BuildKit opcional `micv_build_ca` en los pasos de instalación. Se consulta mediante un montaje temporal; no se copia al código ni a las capas de la imagen. Mantenga la verificación TLS activa.
