# Mi CV · Instalación nueva y modo protegido

La versión actual separa dos operaciones. Consulte [LEAME-INSTALACION-PROTEGIDA.md](LEAME-INSTALACION-PROTEGIDA.md) para las comprobaciones y respaldos.

## VPS existente

Conserve `.env`, `storage` y su base al incorporar el código de esta versión. Después:

```bash
cd /var/www/micv
sudo bash bin/completar-sistema.sh
```

Solo completa componentes ausentes. No reemplaza `.env`, APP_KEY, las credenciales, Nginx, HTTPS ni las unidades existentes. No reinicia trabajadores existentes. Si instalar dependencias requiere sustituir versiones, se detiene y lo informa. Por defecto no ejecuta migraciones.

Para aplicar migraciones pendientes, con respaldo obligatorio de la base y de la configuración antes de ejecutarlas:

```bash
sudo bash bin/completar-sistema.sh --migrar
```

El respaldo se guarda privado en `storage/app/private/respaldos-instalacion/`. Si falla, no se inicia ninguna migración. No hay restauración ni reinicio automático de la base. Los archivos de usuarios se conservan en su lugar; el respaldo previo a migrar no sustituye una copia externa de `storage`.

## VPS nuevo

Sobre el código limpio, sin configuración ni archivos de una instalación anterior:

```bash
cd /var/www/micv
sudo bash bin/instalar-nuevo.sh --dominio micv.su-dominio.com --https-correo administrador@su-dominio.com
```

Este flujo instala desde cero PHP/FPM, Nginx, Node, Chromium, FFmpeg, voz y los trabajadores. Inicia con SQLite privado y permite crear el primer administrador. Rechaza una carpeta que ya tenga `.env`, caché de configuración, bases o archivos de ejecución existentes. No elimine esos archivos para sortear el bloqueo.

Una instalación ya configurada para MySQL se gestiona con el modo protegido; no se redirige automáticamente a SQLite. Al trasladar un sistema real a otro VPS, restaure su base, `.env`, APP_KEY y `storage` originales y luego complete la infraestructura. No utilice el instalador nuevo sobre la copia restaurada.

## Opciones

```bash
# Vista previa, sin cambios:
bash bin/completar-sistema.sh --plan
bash bin/instalar-nuevo.sh --plan

# Diagnóstico de la conexión existente, sin instalar ni migrar:
sudo bash bin/completar-sistema.sh --comprobar

# Completar Netdata solo si no existe:
sudo bash bin/completar-sistema.sh --monitoreo

# No instalar paquetes APT:
sudo bash bin/completar-sistema.sh --sin-paquetes
```

`bin/instalar-sistema.sh` permanece como entrada compatible al instalador **nuevo exclusivamente** y ahora rechaza sistemas existentes antes de hacer cambios. Las opciones de dominio, HTTPS o generación de claves no están disponibles en el modo protegido.

## Diseño del CV y formularios

En el perfil, **A Telegram** aparece junto a **A mi correo**. Se conservan diseño, colores, idioma y fotografía al abrir el envío. El formulario también permite cambiar esas opciones con la misma galería de 31 diseños y vista previa del perfil. Los usuarios continúan utilizando la cuenta de Telegram del sistema, sin configurar una cuenta propia.

Las pantallas de envío usan componentes Blade, campos nativos, secciones separadas, iconos y estilos de gestión compartidos con Mi CV. El historial del correo ya no carga automáticamente un PDF archivado al abrirlo: presenta el registro y un botón de regeneración.

## PDF temporales y registro de envíos

**Al actualizar se retiran los PDF archivados de envíos terminados**, tanto de correo a empresas como de Telegram. Se conservan destinatario, fecha, texto, diseño/opciones, resultado, tamaño y hash del archivo preparado como metadatos del registro. Las copias ya entregadas permanecen en el destino y las fotos/documentos originales del perfil no se eliminan por esta limpieza.

El PDF se mantiene temporalmente durante preparación, revisión, cola y envío, para que el archivo confirmado coincida con el que se transmite. Se elimina al terminar en enviado, fallido o incierto. Una limpieza cada minuto reintenta eliminaciones pendientes, caduca borradores/colas de más de 24 horas y retira temporales de procesos interrumpidos de más de quince minutos, marcándolos como inciertos para revisión.

**Generar CV con datos actuales** usa el perfil actual y el diseño/opciones guardados en el registro, genera los bytes en memoria y los descarga; no guarda otro PDF ni una copia histórica de los datos del perfil. La descarga regenerada puede diferir del archivo enviado anteriormente. El hash del registro corresponde al archivo preparado original y no se sustituye por el de la descarga nueva. Se requieren permisos vigentes sobre el perfil para regenerarlo.

Esta política no cambia la conservación de comentarios/fotos originales de TikTok. Sus informes PDF/ZIP siguen caducando a los cinco minutos conforme al módulo de auditoría.

## Diagnóstico y comprobación

```bash
sudo -u www-data php artisan micv:comprobar-servidor --pdf
sudo -u www-data php artisan micv:cv-limpiar-temporales
systemctl status micv-postulaciones micv-video micv-telegram-cv micv-telegram-login --no-pager -l
systemctl list-timers 'micv-*' --no-pager
journalctl -u micv-postulaciones -u micv-video -u micv-telegram-cv -n 80 --no-pager
```

Verificación: **269 pruebas PHP (2645 aserciones)**, **4 pruebas del instalador**, **20 del adaptador Telegram/QR** y **37 del capturador TikTok**.

El código y las pruebas están preparados localmente. Se verificaron sintaxis de scripts, plantillas de servicios, modo plan sin cambios, conservación de claves/configuración, eliminación limitada de PDF, estados/colas y regeneración con permisos. Chromium comprobó selector, colores/idioma/foto, acciones del perfil, móvil/oscuro y envíos simulados con PDF real. No se enviaron mensajes reales ni se aprovisionó un VPS nuevo desde este entorno; las descargas, systemd, Nginx, DNS y certificados se comprueban al ejecutar en el servidor.
