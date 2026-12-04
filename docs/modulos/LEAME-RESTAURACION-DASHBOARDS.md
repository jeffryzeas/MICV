# Restauración de dashboards y botones visibles

> **Instalación protegida:** consulte [LEAME-INSTALACION-PROTEGIDA.md](LEAME-INSTALACION-PROTEGIDA.md). El modo existente no migra por defecto; `--migrar` exige un respaldo previo verificado.

Versión **2026.11-empresarial.1**. Proyecto completo para Git; corrige la simplificación visual de la entrega empresarial anterior.

## Cambios

- Se restauró el dashboard del administrador y del negocio a la vista anterior: bienvenida con sus colores, accesos rápidos con iconos, tarjetas, indicadores y gráfica de seis meses.
- Se restauró el panel del cliente: bienvenida, fotografía, indicador circular de avance y enlace al siguiente paso. Conserva el aviso de correo pendiente para las cuentas verificadas por Telegram.
- Se recuperó la apariencia anterior de otras pantallas afectadas por la normalización automática, incluidos los componentes compartidos de formularios, fotos, autoservicio, perfil y punto de venta. Se retiraron las reglas globales que cambiaban tipografía, sombras y paneles o escondían iconos en toda la aplicación.
- Correo, Telegram y TikTok muestran enlaces como botones completos, con texto visible. La acción principal Enviar o Registrar está arriba, alineada a la derecha. El historial, la configuración y las consultas están accesibles sin abrir el desplegable Acciones.
- Se conservan los listados con alta en página separada, los envíos directos sin borrador, la verificación por código y todas las correcciones funcionales de la entrega anterior.

No se modificaron controladores, trabajos, modelos, migraciones ni rutas para esta corrección visual.

## Actualizar

Incorpore el código del ZIP a su repositorio y actualice la copia del VPS. No reemplace su `.env`, su base de datos ni los archivos de `storage`.

Si ya instaló la versión **2026.11-empresarial**, no hay migraciones nuevas. Después de actualizar el código:

```bash
cd /var/www/micv
sudo -u www-data /usr/bin/php artisan optimize:clear
```

Recargue con **Ctrl+F5**. El ZIP ya incluye el CSS compilado. No necesita volver a conectar Telegram ni cambiar las credenciales.

Si todavía viene de una versión anterior a la empresarial, aplique el instalador general para instalar sus dependencias y migración de verificación por Telegram:

```bash
cd /var/www/micv
sudo bash bin/completar-sistema.sh
```

Consulte [LEAME-EMPRESARIAL.md](LEAME-EMPRESARIAL.md) para esas funciones y [LEAME-INSTALADOR-GENERAL.md](LEAME-INSTALADOR-GENERAL.md) para instalar otro VPS.

## Comprobación

- Comparación con el ZIP anterior a la simplificación: vista del dashboard administrativo/negocio restaurada; panel de cliente restaurado conservando únicamente el nuevo aviso funcional de verificación.
- PHPUnit: 289 pruebas correctas y 2836 comprobaciones.
- Chromium: 9 pruebas correctas de envío directo, cancelar/reintentar, errores de destinatario, QR y campos laborales.
- Revisión adicional de los tres roles, botones de Telegram/correo/TikTok y pantallas pequeñas, con datos ficticios y sin envíos externos.

El ZIP contiene el código, dependencias declaradas y estilos compilados; no incluye contraseñas, sesiones, base de datos, vendor ni node_modules. Esta entrega no instala automáticamente la corrección en su VPS.
