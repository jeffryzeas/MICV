# 2026.12-tema-unificado.1 — Diseño unificado en Laravel

## Qué cambió
- Toda la presentación vive en `resources/css/tema.css` (Tailwind, compilado a `public/css/tema.css`).
  Se retiraron las hojas paralelas `gestion.css`, `postulaciones.css`, `modulos.css`, `telegram-cv.css`,
  `solicitudes-cv.css`, `video-promocional.css` y `app.css`; sus reglas pasaron al tema como componentes.
- Las vistas usan las piezas del tema: `x-layout`, `x-ui.panel`, `x-ui.field`, `x-ui.button`, `.campo`,
  `.label-campo`, `.tabla`, `.toolbar`, `.page-heading`.
- Se quitó el título duplicado dentro de las páginas (la barra superior ya lo muestra).
- Reescritas en Blade legible: avisos y supervisión de SMS JZ, llaves de acceso, Mi equipo (lista y formulario).
- El chat SMS JZ conserva su formato, pero usa la paleta del sistema (azul-800, oro-500, grises) y su tipografía.
- Se retiró el código del módulo de escritorio que ya no se cargaba (controladores, modelos, middleware,
  servicios, `routes/desktop.php`, `config/desktop.php` y sus pruebas). Las migraciones se conservan.
- Se retiraron vistas huérfanas del diseño antiguo (`layouts/app`, `layouts/publico`, `clientes/form`,
  `clientes/_fila-*`, `welcome`).
- Los LEAME y notas sueltas de la raíz se ordenaron en `docs/` (`docs/modulos`, `docs/historial`).

## Actualizar en el VPS
```bash
php artisan migrate --force   # no hay migraciones nuevas; es seguro
php artisan optimize:clear && php artisan view:cache
```
El CSS ya va compilado. Si edita `resources/css/tema.css`, ejecute `npm run css`.

## Verificación
- `php artisan test`: 371 pruebas en verde.
- Recorrido de todas las páginas con administrador, negocio y cliente: sin errores 500, sin errores de
  JavaScript y sin desbordes horizontales.
