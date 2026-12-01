# Proyecto abierto utilizado para ampliar Mi CV

Repositorio: https://github.com/fajarghifar/laravel-point-of-sale

Commit de referencia: `0225077653ae84b6e1370ab2be4924c240ed91b7`.

Licencia MIT, copyright © 2025 Fajar Ghifari Nugroho. Se conserva el aviso completo en [referencias/pos-base/LICENSE](referencias/pos-base/LICENSE). La copia de referencia está fuera de `public/`, no se ejecuta ni instala sus dependencias en Mi CV y no se incluye en las imágenes de producción. Los secretos y archivos de ejecución se excluyen del paquete.

## Integración

Se adaptó el flujo de consulta de código de producto y generación CODE128 de `ProductController::show` y `resources/views/products/show.blade.php` a `App\Http\Controllers\Pos\EtiquetaController`. La adaptación utiliza SVG calculado en el servidor, nombres escapados, selección por negocio, permisos de Mi CV, copias y hoja imprimible A4. Las etiquetas largas ocupan dos columnas al imprimir. No se cambió el código asignado al producto.

La generación emplea **Picqer PHP Barcode Generator 3.3.1**, fijado en `composer.lock`: https://github.com/picqer/php-barcode-generator. Esta biblioteca tiene licencia **LGPL-3.0-or-later**, diferente de la licencia MIT del proyecto de referencia. Se consume sin modificaciones como dependencia Composer reemplazable; su distribución original conserva `LICENSE.md` y el código fuente. Se adjunta también el aviso en `licencias/Picqer-LGPL-3.0.md`. No se incrusta la biblioteca dentro del código de Mi CV.

| Función del proyecto de referencia | Resultado en Mi CV |
| --- | --- |
| Código de barras de producto | Adaptado: Productos e inventario → Imprimir etiquetas |
| Catálogo, categorías, clientes, proveedores | Se conserva la implementación existente y su separación por negocio |
| Caja, ventas, comprobantes y pagos | Se conserva el registro existente, sin migrar ventas a otras tablas |
| Reportes y exportación | Se conservan PDF y Excel del POS actual |
| Inventario | Se amplía con conteos físicos por lote, diferencias en kardex e historial |
| Cotizaciones y operaciones en espera | Ya disponibles; se conservan |
| Nómina, asistencia y crédito del proyecto externo | No incorporados; no se presentan como funciones disponibles de Mi CV |

No se sustituye Laravel 12 por el Laravel 10 del proyecto externo. La copia completa de referencia permite revisar su arquitectura, pero **no significa que todas sus funciones se hayan integrado**. Sus migraciones, rutas y configuración no se cargan desde la aplicación principal.

## Monitoreo independiente

Netdata: https://github.com/netdata/netdata. Agente bajo GPL-3.0; se instala como servicio independiente desde APT, sin copiar su código al núcleo Laravel. Documentación: https://learn.netdata.cloud/docs/netdata-agent/installation.

Mi CV consulta únicamente la API local de CPU de Netdata. El instalador limita el agente a `127.0.0.1:19999`, desactiva Cloud y estadísticas anónimas y configura una retención objetivo de 256 MiB. El almacenamiento total incluye también metadatos y otros archivos del agente.
