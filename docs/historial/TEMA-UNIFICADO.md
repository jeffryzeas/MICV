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

---

# 2026.12-tema-unificado.2 — Capturador de TikTok más resistente y resto del diseño

## Capturador de LIVE público (`resources/tiktok/capturar.py`)
- **Vías independientes.** Antes, un 403 en el perfil (frecuente desde un VPS) bloqueaba todas las demás
  consultas y la búsqueda terminaba con error aunque el LIVE fuera público. Ahora un 401/403 bloquea solo esa
  ruta y se siguen probando la API del usuario, la página `/@usuario/live` y la consulta directa de sala.
  Solo un 429 (límite) detiene todo, para respetar la espera.
- **Reintentos internos.** Tiempos agotados, fallos de red, del servicio de firma o respuestas raras se
  reintentan 3 veces (5, 15 y 40 s) dentro del mismo proceso antes de informar el error.
- **Reconexión automática.** Si un LIVE en curso se corta sin terminar, vuelve a conectar al instante
  (hasta 30 veces seguidas; una sesión estable de 10 min reinicia el contador).
- **El video ya no tumba el chat.** Un fallo al leer la señal de video (opcional) cortaba la captura de
  comentarios. Ahora se registra como diagnóstico y el chat sigue.
- **Más datos públicos del usuario en cada comentario:** foto (varias resoluciones de respaldo), `sec_uid`,
  cantidad de seguidores y si sigue al anfitrión. Se guardan en `datos_publicos` y entran en el hash.
- El diagnóstico ya no se detiene en el primer 403 e indica si hay clave de firma configurada.

### Clave del servicio de firma (recomendada)
TikTokLive firma la conexión con Euler Stream. Sin clave usa el plan gratuito, que limita y falla a ratos.
Agregue en `.env`:
```
TIKTOK_SIGN_API_KEY=su_clave
```
Luego `php artisan config:cache` y reinicie el servicio `micv-tiktok`.

## Diseño
- TikTok ya no carga `tiktok.css` ni `tiktok-auditoria.css`: sus reglas pasaron a `tema.css` con la escala de
  letra, esquinas y colores del tema (incluido modo oscuro). Solo quedan `tema.css` y `chat-jz.css`.
- Vistas que estaban en una sola línea ahora son Blade legible (TikTok, negocios, municipios, tarjeta de
  Telegram, acceso a solicitud de CV). Se comprobó que el HTML generado es el mismo.
- Municipios usa las piezas del tema. 116 campos y botones sueltos pasaron a `.campo` / `.btn`.
- Modo oscuro: los títulos y acentos azules dentro de componentes ahora se aclaran (antes quedaban ilegibles).
- Celular: los filtros de las barras ocupan todo el ancho; casillas de aceptación ya no se aplastan.

## Verificación
- `php artisan test`: 371 pruebas en verde.
- Pruebas Python del capturador: 78 en verde (`python -m unittest discover -s tests/python`).
  El original tenía 5 fallando.
- Recorrido de las tres cuentas, modo oscuro, ancho de celular y páginas públicas: sin errores.

---

# 2026.12-tema-unificado.3 — Capturador: anfitriones que conectaban "a ratos"

- **La comprobación de LIVE sin respuesta ya no cancela la búsqueda.** Cuando TikTok detecta el VPS, la
  comprobación de la librería devuelve "sin datos" (`MissingRoomIdInResponse`). Antes eso terminaba en error
  sin probar las otras vías; ahora sigue con la API del usuario, `/@usuario/live` y la consulta de sala.
- **Conexión directa a la sala del propio @usuario** cuando esa comprobación no responde. Si TikTok dice
  claramente "no está en vivo", no se fuerza. Una sala terminada tampoco se registra: los metadatos de la
  sala la rechazan antes de abrir el chat.
- **Proxies con rotación.** `TIKTOK_PROXY` acepta uno o varios proxies HTTP(S) separados por coma. Cada
  reintento usa el siguiente; un 429 de TikTok (por IP) salta al siguiente proxy. El límite del servicio de
  firma (por clave) se sigue respetando.
- Se mantiene: una restricción de acceso (+18) o un bloqueo explícito no se reintenta por otras vías.

## Configuración recomendada en `.env`
```
TIKTOK_SIGN_API_KEY=su_clave_de_eulerstream
TIKTOK_PROXY=http://usuario:clave@proxy1:puerto,http://usuario:clave@proxy2:puerto
```
Después: `php artisan config:cache` y reiniciar el servicio `micv-tiktok`.
Use proxies residenciales o móviles: TikTok bloquea con frecuencia las IP de centros de datos.

## Verificación
- `php artisan test`: 371 en verde. Pruebas Python del capturador: 82 en verde.

---

# 2026.12-tema-unificado.4 — Caso @yaneysitacruz (diagnóstico del 2026-12-04)

Diagnóstico real: HTML del perfil y de `/live` con la pantalla anti-bot "Please wait"; la API del usuario sí
publicaba la sala en vivo (status 2); la información de la sala respondía `status_code 4003110` con
`prompts` vacío. El capturador interpretaba cualquier `prompts` como restricción de acceso y no abría el chat.

- Ahora `4003110` con aviso vacío se trata como metadatos negados (opcionales) y se intenta el chat.
  Un aviso con texto (restricción real) se sigue respetando.
- El diagnóstico identifica la pantalla anti-bot (`pagina_antibot`) y los metadatos negados
  (`metadatos_negados`) con una explicación clara.
- Prueba con las respuestas reales: falla con el código anterior y conecta con el nuevo.
- Verificación: 371 pruebas de Laravel y 84 del capturador en verde.

---

# 2026.12-tema-unificado.5 — El diagnóstico prueba el chat

- Nuevo paso 5, **Prueba del chat en vivo**: si la API publica una sala en vivo, el diagnóstico abre el chat
  público unos 12 segundos con la misma secuencia del capturador (comprobación de LIVE y, si no responde,
  conexión directa). Indica si conectó, cuántos comentarios llegaron y, si falla, el motivo: firma limitada,
  firma fallida, acceso restringido o chat rechazado. Solo cuenta eventos; no guarda ningún comentario.
- El límite del servicio de firma (`SignAPIError` con motivo `RATE_LIMIT`) se trata como límite: el capturador
  respeta la espera en vez de reintentar.
- Tiempo máximo del diagnóstico ampliado a 120 s.
