# POS: voucher térmico, factura A4 y reportes PDF

Versión: **2026.12-pos-documentos.1**.

En venta rápida, **Imprimir voucher** conserva el comprobante para la impresora de rollo. El ancho se toma de la configuración existente del negocio: **58 u 80 mm**. A4 es una acción secundaria; no se cambia automáticamente el formato al cobrar.

## Documentos

- Voucher en blanco y negro: identificación del negocio, cliente, cajero y caja, artículos completos, cantidades, precios, descuentos, impuestos, total, pagos, referencias y cambio. Se conservan el pie y aviso fiscal configurados.
- Código de barras **CODE128** con referencia de venta `PV` seguida del ID con al menos diez dígitos. Al escanear o escribir esa referencia en la búsqueda de Ventas, se abre el detalle autorizado, incluso si la venta pertenece a otra fecha. No altera la venta ni acredita autenticidad fiscal.
- Vista e impresión A4 opcional desde venta rápida y detalle. PDF descargable en voucher o A4 desde el detalle. Las facturas extensas continúan en varias páginas y repiten las cabeceras de artículos; el cierre agrupa totales, impuestos y referencia.
- PDF de ventas en A4: resumen financiero, margen bruto, cobros por método, todos los días con ventas del período, los 15 artículos de mayor venta, cajeros y horas de mayor actividad. Conserva la selección vertical/horizontal del exportador.
- PDF de caja: apertura, ventas pagadas y anuladas, entradas/retiros, conciliación, formas de pago, conteo si existe y observaciones. Al cerrar se mantienen los importes de arqueo guardados.
- PDF de inventario y de existencias bajas: productos activos con stock controlado, categoría, cantidades, mínimo, costo, precio y valoración actual. Para más de 5000 productos se pide usar Excel o el filtro de existencias bajas, sin entregar un reporte truncado.

Los importes de los comprobantes salen de la venta guardada. La ganancia por artículo utiliza sus impuestos y costos históricos, sin volver a calcularlos con la tasa actual del negocio. Los reportes excluyen las ventas anuladas de los ingresos; el efectivo descuenta el cambio. El gráfico en pantalla avisa si muestra solo los primeros 62 días; PDF y Excel conservan el período completo.

Los PDF se generan con Chromium en memoria y se descargan como adjuntos. No se crea un archivo permanente por venta. Se mantienen la imagen y el envío de comprobante existentes. Los nuevos documentos respetan los permisos y la separación por negocio.

## Actualizar una instalación existente

Suba los archivos del parche a su repositorio y despliegue esa versión en `/var/www/micv`, conservando su `.env`, `storage`, permisos y dependencias actuales. Luego:

```bash
cd /var/www/micv
sudo -u www-data php artisan route:clear
sudo -u www-data php artisan view:clear
```

Este parche **no contiene migraciones ni instaladores**. No necesita ejecutar comandos de instalación o reiniciar servicios. No use `migrate:fresh`, `db:wipe` ni vuelva a instalar la aplicación para aplicar esta mejora.

Se reutilizan Puppeteer/Chromium y Picqer ya incluidos en el proyecto. No se cambiaron archivos de dependencias. La ruta del navegador sigue siendo `MICV_CHROME_PATH`, si su VPS requiere una ruta explícita.

En la configuración POS seleccione el ancho real de su impresora. En su controlador de impresión elija papel de rollo del mismo ancho, escala 100 % y desactive las cabeceras/pies del navegador. La vista A4 tiene su propia impresión; no cambia el ancho térmico del negocio. No se probó físicamente una impresora en este entorno.

## Comprobación

- Suite PHP: **367 pruebas, 3371 aserciones**, todas correctas.
- Navegador y motor de PDF: **9 pruebas**, todas correctas. Vistas Blade reales con SQLite efímero: 58/80 mm, barras dentro del área imprimible, importes con descuento e impuesto, factura de 85 líneas, PDF reales de voucher, A4 y reportes.
- Revisión de tamaño real: PDF de rollo a 58/80 mm y reportes A4 vertical/horizontal. Texto de la última línea presente y cabeceras repetidas en factura extensa. Servicio PHP real comprobado hasta salida PDF binaria.
- Nuevas pruebas de aislamiento: otro negocio no accede a documentos; permiso de Ventas no concede caja ni inventario. Reimprimir y descargar no cambia stock ni vuelve a cobrar.
- Tres dashboards conservados sin cambios frente a la entrega anterior. No cambia el servicio de registro/anulación de ventas ni las migraciones.

Para repetir las pruebas del proyecto:

```bash
php vendor/bin/phpunit
MICV_CHROME_PATH=/usr/bin/chromium node --test tests/js/pos-documentos.browser.test.cjs
```

La prueba del navegador admite `MICV_PHP_PATH` si PHP está en otra ruta. Los ejemplos utilizan datos ficticios en memoria; no se conectan a la base de producción. Esta actualización está preparada y probada en el espacio de trabajo; debe desplegarse en el VPS para verla en producción.
