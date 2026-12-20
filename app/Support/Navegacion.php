<?php

namespace App\Support;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Symfony\Component\HttpFoundation\Response;

class Navegacion
{
    public const SECRETOS = ['password', 'password_confirmation', 'current_password', 'actual', 'clave_correo', 'gmail_clave', 'smtp_password', 'recaptcha_secret_key', 'telegram_token', 'tg_api_hash', 'tg_codigo', 'tg_clave', 'codigo', 'recaptcha_token', 'video_url'];

    private static function conservarCabeceras(Response $original, Response $nueva): Response
    {
        foreach (['Content-Security-Policy', 'X-Content-Type-Options', 'X-Frame-Options', 'Referrer-Policy', 'Permissions-Policy', 'Strict-Transport-Security', 'Cross-Origin-Opener-Policy', 'Retry-After', 'Vary'] as $cabecera) {
            if ($original->headers->has($cabecera)) {
                $nueva->headers->set($cabecera, $original->headers->get($cabecera));
            }
        }
        foreach ($original->headers->getCookies() as $cookie) {
            $nueva->headers->setCookie($cookie);
        }

        return $nueva;
    }

    public static function formulario(Request $r): string
    {
        if ($r->routeIs('login*')) {
            return route('login');
        }
        if ($r->routeIs('registro.codigo.*')) {
            return route('registro.codigo');
        }
        if ($r->routeIs('registro.guardar')) {
            return route('registro.mostrar');
        }
        if ($r->routeIs('recuperar.restablecer')) {
            return route('recuperar.codigo', ['email' => (string) $r->input('email')]);
        }
        if ($r->routeIs('recuperar.enviar')) {
            return route('recuperar.mostrar');
        }
        if ($r->routeIs('verificar.*')) {
            return route('verificar.mostrar');
        }
        if ($r->routeIs('cv-enlace.*') && $r->route('token')) {
            return route('cv-enlace.abrir', $r->route('token'));
        }
        if ($r->routeIs('solicitudes-cv.crear')) {
            return route('solicitudes-cv.nuevo');
        }
        $nombre = (string) $r->route()?->getName();
        foreach (['store' => 'create', 'update' => 'edit', 'guardar' => 'crear', 'actualizar' => 'editar'] as $accion => $pantalla) {
            if (str_ends_with($nombre, '.'.$accion)) {
                $candidato = substr($nombre, 0, -strlen($accion)).$pantalla;
                if (Route::has($candidato)) {
                    try {
                        return route($candidato, $r->route()->parameters());
                    } catch (\Throwable) {
                    }
                }
            }
        }
        $anterior = $r->header('referer') ?? ($r->hasSession() ? $r->session()->previousUrl() : null);

        return self::paginaSegura($anterior, $r) ?? self::modulo($r);
    }

    private static function paginaSegura(mixed $url, Request $r): ?string
    {
        if (! is_string($url) || str_contains($url, '\\') || preg_match('/[\x00-\x20]/', $url)) {
            return null;
        }
        $p = parse_url($url);
        $base = parse_url(url('/'));
        if ($p === false || isset($p['user']) || isset($p['pass']) || str_starts_with($url, '//')) {
            return null;
        }
        if (isset($p['host']) && (strtolower($p['host']) !== strtolower($base['host'] ?? '') || ($p['port'] ?? null) !== ($base['port'] ?? null) || ($p['scheme'] ?? '') !== ($base['scheme'] ?? ''))) {
            return null;
        }
        if (! isset($p['host']) && ! str_starts_with($url, '/')) {
            return null;
        }
        try {
            $destino = Request::create($url, 'GET');
            $ruta = app('router')->getRoutes()->match($destino);
            $destino->setRouteResolver(fn () => $ruta);
            $destino->setUserResolver(fn () => $r->user());
            $nombre = (string) $ruta->getName();
            if (! $nombre) {
                return null;
            }
            if (str_starts_with($nombre, 'api.') || str_starts_with($nombre, 'csrf.') || preg_match('/\.(estado|lista|contactos|buscar|consulta|historial)$/', $nombre) || ($nombre !== 'chat.index' && str_starts_with($nombre, 'chat.'))) {
                return self::modulo($destino);
            }

            return $url;
        } catch (\Throwable) {
            return null;
        }
    }

    public static function documento(Request $r): bool
    {
        if ($r->headers->has('Sec-Fetch-Dest')) {
            return in_array($r->header('Sec-Fetch-Dest'), ['document', 'iframe', 'frame'], true);
        }

        return $r->header('Sec-Fetch-Dest') === 'document'
            || (! $r->expectsJson() && ! $r->ajax() && str_contains(strtolower((string) $r->header('Accept')), 'text/html'));
    }

    public static function modulo(Request $r): string
    {
        $nombre = (string) $r->route()?->getName();
        $mapa = [
            'admin.monitoreo.' => 'admin.monitoreo.index',
            'solicitudes-cv.' => 'solicitudes-cv.index', 'admin.tiktok.' => 'admin.tiktok.index',
            'admin.telegram-cv.' => 'admin.telegram-cv.index', 'postulaciones.' => 'postulaciones.index',
            'admin.video-promocional.' => 'admin.video-promocional.index', 'chat.' => 'chat.index',
            'autoservicio.' => 'autoservicio.panel', 'contabilidad.' => 'contabilidad.index',
            'correos.' => 'correos.index', 'clientes.' => 'clientes.index', 'cv.' => 'clientes.index',
            'tarjetas.' => 'tarjetas.index', 'cumpleanos.' => 'cumpleanos.index', 'cartas.' => 'cartas.index', 'fotos.' => 'fotos.index',
        ];
        if ($r->routeIs('cv-enlace.*') && $r->route('token')) {
            return route('cv-enlace.abrir', $r->route('token'));
        }
        if ($r->routeIs('login*')) {
            return route('login');
        }
        if ($r->routeIs('registro*')) {
            return route('registro.mostrar');
        }
        if ($r->routeIs('recuperar*')) {
            return route('recuperar.mostrar');
        }
        if (! $r->user()) {
            return route('login');
        }
        foreach ($mapa as $prefijo => $ruta) {
            if (str_starts_with($nombre, $prefijo) && Route::has($ruta)) {
                return route($ruta);
            }
        }

        return route('dashboard');
    }

    public static function despuesLogin(Request $r): string
    {
        $url = $r->session()->pull('url.intended');
        $defecto = route('dashboard');
        if (! is_string($url) || str_contains($url, '\\') || preg_match('/[\x00-\x20]/', $url)) {
            return $defecto;
        }
        $p = parse_url($url);
        $base = parse_url(url('/'));
        if ($p === false || isset($p['user']) || isset($p['pass']) || str_starts_with($url, '//')) {
            return $defecto;
        }
        if (isset($p['host']) && (strtolower($p['host']) !== strtolower($base['host'] ?? '') || ($p['port'] ?? null) !== ($base['port'] ?? null) || ($p['scheme'] ?? '') !== ($base['scheme'] ?? ''))) {
            return $defecto;
        }
        if (! isset($p['host']) && ! str_starts_with($url, '/')) {
            return $defecto;
        }
        try {
            $destino = Request::create($url, 'GET');
            $ruta = app('router')->getRoutes()->match($destino);
            $destino->setRouteResolver(fn () => $ruta);
            $destino->setUserResolver(fn () => $r->user());
            $nombre = (string) $ruta->getName();
            if (! $nombre || preg_match('/^(login|logout|registro|recuperar|instalar)/', $nombre)) {
                return $defecto;
            }
            if (str_starts_with($nombre, 'api.') || str_starts_with($nombre, 'csrf.') || preg_match('/\.(estado|lista|contactos|buscar|consulta|historial)$/', $nombre) || ($nombre !== 'chat.index' && str_starts_with($nombre, 'chat.'))) {
                return self::modulo($destino);
            }

            return $url;
        } catch (\Throwable) {
            return $defecto;
        }
    }

    private static function vistaPropia(Response $respuesta): bool
    {
        $vista = $respuesta instanceof \Illuminate\Http\Response ? $respuesta->getOriginalContent() : null;

        // Solo vistas de la aplicación: ni las de error ni las de paquetes (como la página de depuración de Laravel).
        return $vista instanceof \Illuminate\Contracts\View\View && !str_contains($vista->name(), '::') && !str_starts_with($vista->name(), 'errors.');
    }

    public static function respuesta(Request $r, Response $respuesta): Response
    {
        $estado = $respuesta->getStatusCode();
        // Una pantalla propia del sistema (ej.: «QR en pausa», «solicitud cerrada») se muestra tal cual:
        // solo se reemplazan las páginas de error genéricas de Laravel.
        if ($estado >= 400 && self::vistaPropia($respuesta)) {
            return $respuesta;
        }
        $json = str_contains(strtolower((string) $respuesta->headers->get('Content-Type')), 'json');
        if ($estado >= 500) {
            if (self::documento($r)) {
                return self::conservarCabeceras($respuesta, response()->view('errors.'.($estado === 503 ? '503' : '500'), ['exception' => null], $estado)->header('Cache-Control', 'no-store'));
            }
            if ($json || $r->expectsJson()) {
                return self::conservarCabeceras($respuesta, response()->json(['ok' => false, 'mensaje' => 'No se pudo completar la operación. Inténtelo nuevamente o contacte a la administración.', 'message' => 'No se pudo completar la operación. Inténtelo nuevamente o contacte a la administración.'], $estado)->header('Cache-Control', 'no-store'));
            }

            return self::conservarCabeceras($respuesta, response()->view('errors.'.($estado === 503 ? '503' : '500'), ['exception' => null], $estado)->header('Cache-Control', 'no-store'));
        }
        if (! self::documento($r)) {
            return $respuesta;
        }
        if ($estado === 410 && ! $json && $r->routeIs('cv-enlace.*')) {
            return $respuesta;
        }
        if ($estado >= 400) {
            if ($r->attributes->get('micv.error_renderizado')) {
                return $respuesta;
            }
            $r->attributes->set('micv.error_renderizado', true);
            $vista = in_array($estado, [403, 404, 419, 422, 429], true) ? (string) $estado : 'generico';

            return self::conservarCabeceras($respuesta, response()->view('errors.'.$vista, ['exception' => null, 'codigo' => $estado, 'regreso' => self::modulo($r), 'segundosEspera' => (int) $respuesta->headers->get('Retry-After', 60)], $estado)
                ->withHeaders(array_filter(['Cache-Control' => 'no-store', 'Retry-After' => $respuesta->headers->get('Retry-After')])));
        }

        return $json ? self::conservarCabeceras($respuesta, redirect()->to(self::modulo($r), $r->isMethod('GET') ? 302 : 303)) : $respuesta;
    }
}
