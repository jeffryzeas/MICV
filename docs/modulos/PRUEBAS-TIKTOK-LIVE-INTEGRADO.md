# Validación de 2026.12-tiktok-live-integrado.1

- PHPUnit: **357 pruebas y 3271 comprobaciones**, todas correctas.
- Python TikTok: **70 pruebas**, todas correctas.
- JavaScript/Chromium: **32 pruebas**, todas correctas.
- Vista Blade a **320, 390 y 1440 píxeles**: sin desbordamiento horizontal ni errores JavaScript. El reproductor está visible con fuentes alternativas y no existe el visor manual.
- Reproducción real de HLS local y conversión de un FLV sintético a H.264/AAC, con ventana rotativa de segmentos.
- Recuperación de HLS mediante la fuente FLV de la misma sala, cancelación durante preparación y error visible cuando no llega video.
- Comentarios guardados con anfitrión desconocido, procedencia de la cuenta invitada preservada y perfil principal separado.
- Acceso privado y vinculación de la preparación al administrador/LIVE; pausa de captura invalida el acceso al video sin borrar comentarios.
- `git diff --check` y comprobación sintáctica de los JavaScript modificados sin incidencias.

## Pruebas externas y límites

La ejecución real contra `@jenygonzalezofc` y `@c1l2b2` desde la máquina de desarrollo **no abrió un chat ni recibió comentarios**. En el segundo caso, los cuatro HTTP devolvieron 200, pero las páginas carecían de perfil legible y las API indicaban sala finalizada. No se confirmó una referencia pública a su sala como invitado. El usuario confirmó que Jeny ya no estaba activa y describió el segundo usuario como invitado.

La comprobación adicional del navegador se detuvo por un error de certificado del entorno; no se deshabilitó su validación. Las pruebas sintéticas acreditan los comportamientos del código, no una conexión real a esas cuentas ni el resultado desde la IP del VPS. No se instalaron archivos en el VPS.
