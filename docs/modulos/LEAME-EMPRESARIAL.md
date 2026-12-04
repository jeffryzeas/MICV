# Mi CV · Interfaz de gestión y envíos directos

> **Instalación protegida:** consulte [LEAME-INSTALACION-PROTEGIDA.md](LEAME-INSTALACION-PROTEGIDA.md). El modo existente no migra por defecto; `--migrar` exige un respaldo previo verificado.

Versión **2026.11-empresarial.1**. La corrección visual de esta revisión se explica en [LEAME-RESTAURACION-DASHBOARDS.md](LEAME-RESTAURACION-DASHBOARDS.md). Proyecto completo para incorporar a Git y actualizar un VPS. Incluye las correcciones anteriores del QR de Telegram, instalador general, solicitudes por enlace, diseños de CV y PDF temporales.

## Actualizar el VPS

Respalde la base de datos y su `.env`. Incorpore este código a su repositorio y actualice el proyecto instalado. En la carpeta del proyecto:

```bash
cd /var/www/micv
sudo bash bin/completar-sistema.sh
```

El instalador instala las dependencias, ejecuta las migraciones, compila los estilos y reinicia los servicios. Conserva el `.env` y la `APP_KEY` existentes. **No genere otra APP_KEY**: protege las credenciales y sesiones cifradas guardadas. Esta versión requiere la migración `2026_11_29_000015_registro_telegram.php`; no basta con reemplazar las vistas.

En un VPS ya preparado, una actualización manual puede aplicar `composer install`, `npm ci`, `npm run css`, `php artisan migrate --force`, `php artisan optimize:clear` y reiniciar los trabajadores instalados. El procedimiento recomendado es el instalador general, que mantiene todos los servicios juntos. Consulte [LEAME-INSTALADOR-GENERAL.md](LEAME-INSTALADOR-GENERAL.md) para un VPS nuevo y sus opciones.

Después, recargue el navegador con Ctrl+F5. El ZIP no incluye credenciales, bases de datos, sesiones de Telegram, archivos enviados, vendor ni node_modules.

## Interfaz

Se usa el diseño existente de Mi CV con Laravel Blade, Tailwind, campos, botones y alertas compartidos. Se conserva la identidad visual original de los dashboards, tarjetas y componentes de formulario. Los iconos de cada acción se presentan junto a su texto.

- Correo a empresas y Telegram: botones visibles para historial, nuevo envío, contactos y configuración según los permisos. Enviar queda destacado arriba a la derecha, sin un desplegable de Acciones.
- TikTok: botones visibles para cuentas, alta, captura, salas, comentarios, participantes e informes. Se conserva la auditoría sin generar PDF y el acceso exclusivamente administrativo.
- Solicitudes de CV, cuentas de TikTok, lista privada y proveedores: el acceso inicial muestra el listado; **Registrar** abre el formulario separado y permite regresar.
- Categorías del punto de venta: alta separada del catálogo de productos. Países y municipios: tablas uniformes con acciones por registro.
- Dashboard y Mi CV: diseño original restaurado, con sus colores, tarjetas, iconos e indicadores de avance.
- Barra de botones adaptable a pantallas pequeñas, conservando los estilos originales del sistema y el modo oscuro.

### Alcance de la revisión

Se revisaron las vistas interactivas y los componentes compartidos de Usuarios, Clientes, Correos, Empresas, Gmail, Telegram, Solicitudes, TikTok, Países, Municipios, Cybers, Equipo, Contabilidad, Punto de venta, configuración, documentos, fotos, tarjetas, cartas y el portal Mi CV. Los editores, herramientas y pantallas de configuración conservan sus formularios al entrar; la separación listado/alta corresponde a registros y catálogos.

Se comprobaron en Chromium doce listados y los recorridos de alta separados, botones visibles, envío directo por ambos canales, registro por Telegram y vista móvil/oscura. No se modificó el diseño interno de los CV, tarjetas, correos impresos ni informes forenses por esta normalización de la interfaz.

## Enviar sin borradores

1. Elija el destinatario, la persona y el diseño del CV. Revise el mensaje en el mismo formulario.
2. Pulse **Enviar**. Telegram comprueba la identidad localizable del número; correo muestra el destinatario de la empresa y el remitente.
3. Confirme una vez. Se crea directamente el registro **En cola** y el trabajador lo envía. No hay pantalla intermedia de borrador ni segunda confirmación de salida.

El estado sigue disponible aunque cierre la página. Una confirmación caduca a los dos minutos y queda vinculada al usuario, los datos del formulario y la cuenta de envío. Cambiar el destinatario, mensaje o diseño exige confirmarlo nuevamente. Repetir una misma confirmación no duplica el envío.

Los borradores de versiones anteriores siguen accesibles para confirmar o descartar; los formularios nuevos no los crean. Los PDF se generan temporalmente para adjuntarlos y se eliminan al terminar según la retención existente. El historial conserva el registro y el diseño elegido; al regenerar un CV antiguo usa los datos actuales del perfil.

Telegram requiere la cuenta compartida del sistema conectada, un número localizable y `micv-telegram-cv` activo. Gmail requiere una cuenta configurada con contraseña de aplicación y `micv-postulaciones` activo. El estado **Aceptado** significa aceptación del servicio, no prueba de lectura. Un envío incierto exige revisar Telegram o Enviados de Gmail antes de enviar otra vez.

## Registro con código por correo o Telegram

El usuario elige el medio. Telegram aparece cuando está conectada la cuenta del sistema y reCAPTCHA está configurado. Debe escribir el número en formato internacional, por ejemplo `+50688887777`.

- Se crea un registro pendiente, no una cuenta activa. El código vence en quince minutos y admite cinco intentos.
- Telegram usa el trabajador existente `micv-telegram-cv`; el trabajo que transporta el código está cifrado. La pantalla muestra si está en cola, enviado o con incidencia, sin exponer códigos ni credenciales.
- Reenviar rota el código y descarta trabajos anteriores. Hay espera mínima y límites por número, IP y sistema.
- Confirmar por Telegram verifica **el número**; el correo queda pendiente. El usuario puede entrar con su nombre de usuario o número verificado. Debe verificar el correo antes de usarlo para iniciar sesión, recuperar contraseña o recibir sus documentos personales.
- Confirmar por correo verifica el correo y conserva el funcionamiento existente.
- La administración puede comprobar el estado de los servicios con `systemctl status micv-telegram-cv micv-telegram-login micv-postulaciones --no-pager`.

Las pruebas locales usan datos ficticios y adaptadores simulados; no se enviaron mensajes externos ni se modificó su VPS desde esta entrega. Las restricciones de privacidad de Telegram y TikTok siguen vigentes.

## Validación de esta entrega

- PHPUnit: **289 pruebas, 2836 comprobaciones correctas**.
- Chromium automatizado: **9 pruebas correctas** para envío directo, cancelar/reintentar, errores de destinatario, QR y permisos de campos laborales.
- Instalador: **4 pruebas correctas** de generación de servicios y programación de limpieza.
- Vistas Blade, registro de rutas, sintaxis JavaScript y CSS compilados correctamente.
- Recorrido adicional en navegador: doce listados, altas separadas, botones visibles, correo y Telegram con PDF real de Chromium, código de registro por Telegram y revisión móvil/oscura. Las conexiones externas de envío se simularon.
