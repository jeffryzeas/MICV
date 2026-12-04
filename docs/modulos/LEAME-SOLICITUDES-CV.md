# Solicitudes de CV por enlace · 2026.11-solicitudes.2

> **Instalación protegida:** consulte [LEAME-INSTALACION-PROTEGIDA.md](LEAME-INSTALACION-PROTEGIDA.md). El modo existente no migra por defecto; `--migrar` exige un respaldo previo verificado.

El paquete incluye el sistema completo y los cambios anteriores. No contiene .env, datos de usuarios, credenciales, sesiones, bases de datos ni dependencias instaladas.

## Actualizar desde Git

Guarde una copia de su base de datos, .env y storage. Incorpore el código a su repositorio y publique los cambios en la rama que despliega. El paquete no ha sido publicado en un repositorio remoto desde este entorno.

En el VPS:

```bash
cd /var/www/micv
git pull --ff-only
sudo bash bin/completar-sistema.sh
```

El instalador aplica las migraciones y actualiza los trabajadores, incluido `micv-telegram-cv`. Conserva APP_KEY y las credenciales existentes. Para un VPS nuevo y las opciones del instalador, consulte [LEAME-INSTALADOR-GENERAL.md](LEAME-INSTALADOR-GENERAL.md). Resuelva los cambios locales antes del pull; no descarte su configuración con `git reset --hard`.

## Activación y uso

1. Como administrador, configure y active las llaves de **Google reCAPTCHA v3** en **Configuración → reCAPTCHA**, registrando el dominio real. `APP_URL` debe contener el mismo dominio. Si falta la configuración o Google no confirma la verificación, el formulario no recibe datos.
2. Abra **Solicitudes de CV**. Admin y usuarios de cyber con permiso **Autoservicio QR** pueden generar enlaces. Los usuarios de cyber necesitan un negocio activo; cada negocio ve solo sus solicitudes. El administrador puede asignar el receptor o recibirlo en Administración.
3. Escriba una referencia interna, elija la vigencia y copie el enlace. Admite desde 15 minutos hasta 30 días. La lista ofrece plazos habituales; el servidor valida el límite. Cada enlace permite **una recepción** y puede revocarse.
4. La persona verifica reCAPTCHA, elige entre **41 diseños**, amplía los ejemplos y completa nueve pasos: diseño, datos personales, contacto, perfil/empleo, estudios, experiencia, habilidades/idiomas, referencias/foto y revisión. No necesita una cuenta. Los ejemplos contienen datos ficticios.
5. El enlace comprueba su vigencia al abrir, consultar ejemplos y enviar. Una pestaña abierta no prolonga el plazo. Cerrar la sesión del administrador no interrumpe la recepción. Un enlace utilizado, revocado o vencido responde con HTTP 410 y no acepta datos.
6. En **Por revisar**, use **Revisar y guardar**. Hace falta el permiso de crear/editar clientes. Se abre **Registrar cliente** con los datos recibidos. Corrija y guarde: solo entonces se crea o completa la ficha mediante las reglas existentes. La foto se transfiere al cliente y el diseño, paleta e idioma quedan como preferencia en su perfil. La revisión interna sigue disponible aunque haya vencido el enlace público.
7. Las solicitudes recibidas no notifican automáticamente por correo o Telegram. Coordine aclaraciones con la persona por los medios habituales. Descartar una solicitud elimina sus datos recibidos y foto privada, conservando el registro de atención.

Los datos de las solicitudes y sus tokens se cifran en la base de datos; las fotos se normalizan y guardan en almacenamiento privado. Las páginas no se indexan ni almacenan en caché y no envían el enlace como referente. Las fotos admiten JPG, PNG o WEBP de hasta 8 MB. Al devolver errores se conserva el texto escrito; por seguridad del navegador, la foto debe seleccionarse de nuevo. No hay publicación automática de perfiles.

## Diez diseños adicionales

Aurora, Marea, Azulejo, Coral, Oliva, Zafiro, Amatista, Ocre, Pétalo y Bosque. Son composiciones originales con fondos de color, cabeceras, columnas y tipografía distinta; no requieren Canva ni servicios externos. Se integran en los selectores existentes, las vistas previas y el PDF de Chromium. Se agregan cinco paletas: Océano, Índigo, Coral, Oliva y Rosa empolvado. El contenido visual continúa ajustándose a una hoja; ATS conserva su comportamiento de texto legible.

## Tarjetas por Telegram

- Abra **Tarjetas de presentación** o **Mi tarjeta de presentación**. Guarde o edite los datos y pulse **Enviar tarjeta por Telegram**. El editor guarda los cambios antes de abrir el envío.
- Indique un número con `+` y código de país. Se utiliza **Telegram del sistema**, la cuenta compartida que administra el administrador. Debe estar conectada y el destinatario debe permitir su localización en Telegram.
- Primero se prepara un borrador con el destinatario real y el PDF. Revise ambos antes de **Confirmar y enviar**. El envío corre en `micv-telegram-cv` aunque cierre la página.
- La tarjeta se envía como documento PDF del tamaño de la tarjeta. Los usuarios normales comparten su tarjeta con un saludo formal generado por el sistema; el administrador puede personalizarlo. No se envían mensajes durante la vista previa.
- El PDF temporal se elimina al finalizar. Se conserva el historial, la huella SHA-256 y las opciones de diseño. Al descargar después, se genera otra tarjeta con **los datos actuales de la tarjeta guardada y el diseño elegido en el envío**, sin almacenar copias históricas. Los borradores y colas pendientes caducan según la política general de 24 horas.

## Verificación

**269 pruebas PHP (2645 aserciones)**, **20 pruebas Python de Telegram/QR**, **4 del instalador** y **2 pruebas de navegador de campos laborales**.

Se verificaron los permisos y el aislamiento entre negocios, el cierre por vencimiento/revocación/recepción, reCAPTCHA estricto, datos cifrados, validación completa, foto privada y aprobación sin duplicados. Chromium comprobó el formulario en escritorio/móvil y las vistas ampliadas. Los envíos de Telegram se comprobaron con un adaptador simulado y un PDF real; no se enviaron mensajes reales.

## Diseño de los módulos

Solicitudes de CV y Telegram utilizan la plantilla Blade del sistema y los mismos paneles, controles, botones e iconos de Registrar cliente. Se comparten `x-form-panel`, `x-form-section` y `x-ui`. Los formularios mantienen las secciones separadas y las tablas usan filas, encabezados y acciones uniformes. El asistente público usa los mismos campos del registro, sin cabeceras promocionales. Los estilos específicos se limitan al tamaño de las vistas previas, el QR y el funcionamiento de los pasos.
