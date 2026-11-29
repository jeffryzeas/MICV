# Corrección de regreso al revocar enlaces y navegación del chat

Versión **2026.11-empresarial.2**. Conserva los dashboards restaurados, botones visibles y funciones de la versión anterior.

## Causa comprobada

La campana de mensajes consulta `/mensajes/lista` mediante Fetch y recibe JSON. Laravel estaba guardando esas consultas automáticas como la última URL de la sesión porque Fetch no envía `X-Requested-With` por defecto.

Los enlaces temporales usan `Referrer-Policy: no-referrer` para proteger su información. Al pulsar Revocar, `back()` no tenía una dirección de origen y utilizaba la URL de la sesión: terminaba mostrando el JSON de mensajes. Se reprodujo el fallo antes de aplicar la corrección.

## Correcciones

- Revocar y Descartar vuelven explícitamente a Solicitudes de CV y muestran su confirmación, aunque la sesión ya tenga guardada la URL equivocada.
- Crear enlaces y los errores de acceso/verificación regresan a su formulario correspondiente.
- El seguimiento de navegación de la sesión solo registra páginas HTML exitosas de navegación principal. Las consultas JSON, las vistas embebidas, las imágenes, las descargas y los errores no reemplazan el destino de regreso de los formularios. No necesita renovar ni borrar sus sesiones existentes.
- Abrir `/mensajes/lista` directamente en el navegador lleva a la pantalla `/mensajes`. Las peticiones internas que solicitan JSON siguen recibiendo la lista normal. Los permisos y la autenticación se mantienen.
- El nuevo middleware utiliza la sesión nativa de Laravel y conserva su fábrica de caché, incluido el bloqueo de concurrencia. No se modificó vendor ni se eliminaron los datos del chat.

Los diseños, dashboards, hojas de estilo y botones se conservan sin cambios respecto a **2026.11-empresarial.1**.

## Actualizar el VPS

Incorpore esta versión a Git y actualice el código instalado. No reemplace `.env`, `storage`, credenciales ni base de datos. Si ya está usando la versión empresarial, esta corrección no requiere migraciones ni npm:

```bash
cd /var/www/micv
sudo -u www-data /usr/bin/php artisan optimize:clear
```

Después recargue la página. Si viene de una versión anterior a la empresarial, consulte el instalador general para aplicar las dependencias y migraciones que le falten.

## Verificación realizada

- Diez pruebas nuevas: consultas automáticas, sesiones antiguas con regreso incorrecto, revocar, descartar, acceso directo a la lista, protección sin autenticación, vistas embebidas, descargas, errores y bloqueo de concurrencia.
- Suite completa: **299 pruebas correctas, 2892 comprobaciones**.
- En Chromium, con datos ficticios: abrir el listado con `no-referrer`, consultar el chat en segundo plano, confirmar Revocar y Descartar, regresar al listado HTML y abrir directamente la dirección interna del chat. Sin errores JavaScript.
- El enlace revocado responde HTTP 410 al abrirlo sin sesión.
- Comparación con el ZIP anterior para comprobar que no cambiaron las vistas ni los estilos.

El ZIP es el proyecto completo para Git; excluye claves, sesiones, bases de datos, vendor, node_modules y archivos temporales. Las comprobaciones se realizaron localmente; la actualización del VPS debe aplicarse con esta entrega.
