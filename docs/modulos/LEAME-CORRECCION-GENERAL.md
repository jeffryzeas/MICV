# Revisión general de errores, recepción de CV y pantallas pequeñas

Versión **2026.11-empresarial.3**. Proyecto completo para Git. Conserva los tres dashboards restaurados y las funciones de las versiones anteriores.

## Inicio de sesión y errores en todos los módulos

Se corrigió el destino guardado después del inicio de sesión: las direcciones internas de datos vuelven a la pantalla del módulo; los destinos externos o inválidos se descartan. Los errores de usuario/contraseña, validación, registro, recuperación y código de verificación regresan a su formulario.

La navegación principal del navegador recibe páginas y avisos legibles. Las consultas internas mediante Fetch siguen recibiendo JSON para que el chat, Telegram, TikTok, video y demás módulos puedan actualizar sus datos. Abrir una dirección de datos como página lleva al módulo correspondiente.

Se revisaron errores de datos inválidos, permisos, páginas inexistentes, método incorrecto, conflicto, archivos grandes, límite de intentos, sesión vencida y fallo del servidor. Los errores del servidor no muestran consultas, excepciones ni trazas al usuario, incluso si la configuración de depuración estuviera activa. Los diagnósticos permanecen en el registro del servidor. Las cabeceras de seguridad y el tiempo de reintento se conservan.

Las claves SMTP, contraseñas, secretos de reCAPTCHA y Telegram, códigos de verificación y tokens no se conservan como valores anteriores al regresar de validaciones o de una sesión vencida. Los datos no secretos del formulario se conservan cuando corresponde.

## Dónde recibir las solicitudes

**Solicitudes de CV → Recibidas → Ver solicitud → Revisar y guardar como cliente.**

- **Disponible** significa que el enlace todavía espera que la persona complete el formulario y pulse **Enviar para revisión**; no significa que ya se recibió un CV.
- Cada enlace tiene acciones visibles para **Abrir formulario**, **Copiar enlace** y consultar su detalle.
- La bandeja **Recibidas** muestra las solicitudes enviadas. **Por revisar** permite encontrar las pendientes.
- En **Ver solicitud** se consultan los datos, estudios, experiencia, habilidades, referencias, foto adjunta y diseño elegido. La ficha de cliente se crea después de revisar y guardar.
- La recepción sigue funcionando aunque el administrador cierre sesión. Los datos se guardan con la misma protección y separación por negocio existentes.
- Después de guardar, el registro enlaza a la ficha de cliente. La solicitud pendiente deja de conservar una copia de esos datos, según el comportamiento anterior.

Los enlaces conservan la caducidad y la protección de reCAPTCHA. Configure sus claves válidas en el sistema para que el formulario público pueda verificar al solicitante. La revisión no salta esa protección.

## Uso en celular

El listado de solicitudes presenta cada registro con etiquetas y acciones completas en pantallas pequeñas. El formulario por pasos conserva la navegación visible y controles táctiles. Se ajustaron los campos para evitar zoom involuntario en móviles, las vistas ampliadas y la lectura de los datos recibidos. El login tiene etiquetas asociadas y un control accesible para mostrar u ocultar la contraseña.

Se comprobó el recorrido en anchos de **320, 360, 390 y 768 px**. Los colores, tarjetas, gráficos e indicadores de los dashboards se conservan.

## Verificación realizada

- **323 pruebas PHP correctas: 3066 comprobaciones.**
- Matriz de **95 rutas fijas con tres roles**: administrador, negocio y cliente, equivalente a 285 recorridos HTTP. Comprueba páginas de módulos, redirecciones y denegaciones esperadas sin errores 500 ni JSON mostrado como página. Las descargas PDF se verifican por separado.
- **19 pruebas JavaScript correctas**, incluidas perspectiva/documentos, envío directo, cancelar/reintentar, QR, campos laborales y cálculo de escenas/narración del video.
- **20 pruebas de Telegram, 37 de TikTok y 4 del instalador correctas.**
- Vistas Blade compiladas y verificadas con PHP para detectar errores de sintaxis.
- Prueba adicional en Chromium: login incorrecto, destino antiguo de API después de login, sesión vencida, crear enlace, completar los nueve pasos, enviar, recibir, consultar y guardar la ficha desde celular. Sin errores JavaScript.
- Generación de un PDF real con Chromium y el diseño seleccionado. En este entorno administrado, que bloquea la entrada `file://`, la prueba usa un adaptador local con el mismo HTML; no cambia el motor PDF del proyecto ni la configuración de su VPS.

Las pruebas usan datos ficticios y adaptadores de servicios: no enviaron correos ni mensajes externos. La matriz de páginas y las suites verifican el código local; la conexión y configuración reales del VPS deben comprobarse después de actualizar.

## Actualizar el VPS

Incorpore el código a su repositorio y actualice la carpeta del proyecto. Conserve `.env`, `storage`, las credenciales y la base de datos. Si ya instaló la versión empresarial anterior, esta revisión no agrega migraciones ni dependencias:

```bash
cd /var/www/micv
sudo -u www-data /usr/bin/php artisan optimize:clear
```

Recargue el navegador. El ZIP contiene el CSS compilado y las instrucciones; excluye claves, sesiones, bases de datos, vendor, node_modules y archivos temporales.

Si viene de una versión anterior a la empresarial o prepara otro VPS, use el [instalador general](LEAME-INSTALADOR-GENERAL.md) para aplicar las dependencias, migraciones y servicios pendientes.
