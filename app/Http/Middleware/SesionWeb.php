<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Contracts\Cache\Factory;
use Illuminate\Http\Request;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\Session\SessionManager;

class SesionWeb extends StartSession
{
    public function __construct(SessionManager $manager, Factory $cache)
    {
        parent::__construct($manager, fn () => $cache);
    }

    protected function handleStatefulRequest(Request $request, $session, Closure $next)
    {
        return parent::handleStatefulRequest($request, $session, function (Request $request) use ($next) {
            $response = $next($request);
            $response = \App\Support\Navegacion::respuesta($request, $response);
            $request->attributes->set('micv.pagina_html', $response->isSuccessful()
                && str_contains(strtolower((string) $response->headers->get('Content-Type')), 'text/html'));

            return $response;
        });
    }

    protected function storeCurrentUrl(Request $request, $session): void
    {
        // Fetch no envía X-Requested-With por defecto. Sus lecturas JSON y las
        // vistas embebidas no son la página a la que debe regresar un formulario.
        $destino = $request->header('Sec-Fetch-Dest');
        if (! $request->attributes->get('micv.pagina_html', false)
            || $request->expectsJson() || ($destino !== null && $destino !== 'document')) {
            return;
        }

        parent::storeCurrentUrl($request, $session);
    }
}
