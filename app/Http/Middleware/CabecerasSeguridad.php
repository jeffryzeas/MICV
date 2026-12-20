<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Cabeceras de seguridad en todas las respuestas: evitan que el sitio se
 * meta dentro de páginas ajenas (clickjacking), que el navegador "adivine"
 * tipos de archivo, y limitan de dónde se pueden cargar scripts.
 */
class CabecerasSeguridad
{
    public function handle(Request $request, Closure $next): Response
    {
        $r = $next($request);

        $h = $r->headers;
        $h->set("X-Content-Type-Options", "nosniff");
        $h->set("X-Frame-Options", "SAMEORIGIN");
        if (!$h->has("Referrer-Policy")) {
            $h->set("Referrer-Policy", "strict-origin-when-cross-origin");
        }
        $h->set(
            "Permissions-Policy",
            "camera=(self), microphone=(self), geolocation=(), payment=(), usb=()",
        );
        // La ventana de Meta («Vincular con Meta») necesita comunicarse con esta página.
        $h->set("Cross-Origin-Opener-Policy", $request->routeIs("whatsapp.conexion") ? "same-origin-allow-popups" : "same-origin");
        if ($request->isSecure()) {
            $h->set(
                "Strict-Transport-Security",
                "max-age=31536000; includeSubDomains",
            );
        }
        // Política de contenido: solo recursos propios, más Google reCAPTCHA cuando está activo.
        if (
            !$h->has("Content-Security-Policy") &&
            str_contains((string) $h->get("Content-Type"), "text/html")
        ) {
            // Módulo NASA: imágenes, mapas y videos se cargan directo de los servidores de la NASA.
            $nasa = $request->routeIs('nasa.*');
            $imgNasa = $nasa ? " https://*.nasa.gov https://exoplanetarchive.ipac.caltech.edu" : "";
            // WhatsApp → «Vincular con Meta» abre la ventana oficial de Facebook (SDK de JavaScript).
            $meta = $request->routeIs('whatsapp.conexion');
            $h->set(
                "Content-Security-Policy",
                implode("; ", [
                    "default-src 'self'",
                    // Reciclaje (pantallas de REI): Alpine.js (copia local) evalúa sus expresiones en la página.
                    "script-src 'self' 'unsafe-inline'" . ($request->routeIs('reciclaje.*') ? " 'unsafe-eval'" : "") . " https://www.google.com https://www.gstatic.com https://www.recaptcha.net" . ($meta ? " https://connect.facebook.net" : ""),
                    "style-src 'self' 'unsafe-inline'",
                    "img-src 'self' data: blob:" . $imgNasa . ($meta ? " https://*.facebook.com https://*.fbcdn.net" : ""),
                    "font-src 'self' data:",
                    "media-src 'self' blob:" . ($nasa ? " https://*.nasa.gov" : ""),
                    "connect-src 'self' data: blob: https://www.google.com" . ($meta ? " https://*.facebook.com https://connect.facebook.net" : ""),
                    "frame-src 'self' blob: https://www.google.com https://www.recaptcha.net" . ($request->routeIs('admin.tiktok.cuenta') ? " https://www.tiktok.com" : "") . ($nasa ? " https://www.youtube-nocookie.com https://player.vimeo.com" : "") . ($meta ? " https://*.facebook.com" : ""),
                    "frame-ancestors 'self'",
                    "object-src 'none'",
                    "base-uri 'self'",
                    "form-action 'self'",
                    "manifest-src 'self'",
                    "worker-src 'self'",
                ]),
            );
        }
        return $r;
    }
}
