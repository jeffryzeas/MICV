<?php

namespace App\Http\Middleware;

use App\Support\HerramientasPdf;
use Closure;
use Illuminate\Http\Request;

/** Herramientas PDF: el admin siempre; negocios y clientes solo si el admin lo habilitó. */
class AccesoPdf
{
    public function handle(Request $request, Closure $next)
    {
        abort_unless(HerramientasPdf::puedeUsar($request->user()), 403, 'Las herramientas PDF no están habilitadas para su cuenta.');

        return $next($request);
    }
}
