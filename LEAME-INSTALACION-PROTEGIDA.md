# Dos comandos separados · 2026.11-medios-pos.2

## Para su VPS actual

Después de subir **esta versión**, conservando `.env`, `storage` y su base:

```bash
cd /var/www/micv
sudo bash bin/completar-sistema.sh
```

El modo protegido comprueba la conexión de la instalación existente antes de instalar componentes. Si no puede comprobarla, falta la clave original o no reconoce las tablas del sistema, se detiene. No crea una base alternativa ni intenta recuperar el acceso cambiando credenciales.

Por defecto:

- Conserva el contenido de `.env`, APP_KEY, la conexión SQL, Gmail y las sesiones de Telegram.
- No ejecuta migraciones, inicializa tablas, crea usuarios SQL ni cambia contraseñas.
- No reconfigura Nginx, HTTPS, los permisos de archivos existentes ni las unidades systemd ya instaladas. Conserva también unidades del proveedor, enmascaradas o pausadas.
- No detiene ni reinicia trabajadores existentes. Solo agrega y activa unidades que realmente falten; si hay migraciones pendientes, difiere esas unidades hasta aplicarlas.
- Solicita a APT únicamente paquetes ausentes, simula primero la operación y se detiene si requiere actualizar o eliminar componentes existentes.
- Conserva los árboles de dependencias existentes. Composer solo agrega paquetes si su plan no actualiza ni elimina los instalados. Si reparar un entorno requiere reemplazar versiones, se detiene y lo informa.
- No borra `node_modules`, no cambia versiones Python que ya funcionan ni modifica la configuración de voz.

Los trabajadores siguen realizando sus operaciones normales: procesar trabajos, registrar capturas y aplicar la limpieza programada previamente configurada. El modo protegido no desactiva esas funciones del sistema.

Si faltan herramientas de diagnóstico o una ruta personalizada apunta a un ejecutable inexistente, el comando puede detenerse con una indicación concreta. No intenta resolverlo reemplazando su configuración. Requiere una instalación existente con `.env` y `vendor`.

Puede comprobar primero, sin instalar nada:

```bash
bash bin/completar-sistema.sh --plan
sudo bash bin/completar-sistema.sh --comprobar
```

## Tablas nuevas: opción explícita con respaldo obligatorio

El comando anterior no aplica cambios de esquema. Si esta versión necesita tablas nuevas, use:

```bash
sudo bash bin/completar-sistema.sh --migrar
```

Antes de migrar crea un respaldo de la base conectada, `.env` y la configuración en caché, cuando exista. Lo guarda en:

```text
storage/app/private/respaldos-instalacion/FECHA-identificador/
```

El directorio es privado (`0700`), los archivos son `0600` y se genera `verificacion.json` con sus hashes SHA-256. SQLite se copia mediante su API de respaldo y se verifica su integridad. MySQL/MariaDB requiere `mariadb-dump` o `mysqldump`; se comprueban la salida satisfactoria y el archivo producido. Las credenciales del cliente no se pasan como argumentos visibles del proceso.

**Si el respaldo falla, no se inicia la migración.** Las migraciones pendientes se ejecutan como el usuario web. No se ejecutan comandos que reinicien, refresquen o vacíen la base. Si una migración falla, se conserva el respaldo y no se intenta una restauración automática que pueda sobrescribir operaciones posteriores. Los cambios de esquema no siempre son transaccionales en MySQL.

Este respaldo protege la base y la configuración antes de migrar; no sustituye su copia externa de fotos y demás archivos de `storage`. Los archivos de los usuarios se conservan en su lugar y no se incluyen dentro del ZIP de código.

## Para otro VPS realmente nuevo

Sobre una copia limpia del código, sin configuración ni datos anteriores:

```bash
cd /var/www/micv
sudo bash bin/instalar-nuevo.sh --dominio micv.su-dominio.com --https-correo administrador@su-dominio.com
```

Instala desde cero y prepara inicialmente SQLite privado y la primera cuenta administrativa. Se detiene antes de hacer cambios si encuentra `.env` —incluso vacío o enlazado—, configuración en caché, una base local o archivos de ejecución dentro de `storage`.

**No elimine `.env`, su base o archivos para superar ese bloqueo.** Si es una copia de un sistema anterior, restaure su base, configuración, APP_KEY y `storage` originales y use el modo protegido. Una clave nueva no permite recuperar las sesiones y credenciales cifradas con la anterior.

La entrada antigua `bin/instalar-sistema.sh` queda restringida al mismo flujo nuevo; no es un comando de actualización para un VPS existente.

## Monitoreo opcional

```bash
sudo bash bin/completar-sistema.sh --monitoreo
```

Conserva Netdata si ya existe. Para instalarlo por primera vez usa el modo de paquetes faltantes y la configuración local. No reescribe la configuración de un agente existente.

## Verificación

Se verificaron 11 pruebas PHP de instalación/configuración y 15 pruebas del instalador, además de la suite PHP completa. Las pruebas cubren bloqueos de instalación nueva con datos presentes, falta de `.env`, conservación de claves y base, respaldo SQLite consistente, fallo de respaldo, invocación del cliente MySQL sin contraseña en argumentos, rechazo de actualizaciones APT y conservación de unidades personalizadas o enmascaradas. Se utilizaron SQLite y herramientas simuladas; esta entrega no ejecutó el instalador en su VPS ni restauró un respaldo de su MySQL real.
