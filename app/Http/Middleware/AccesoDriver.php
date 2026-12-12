<?php

namespace App\Http\Middleware;

use App\Services\Driver\Acceso;
use Closure;
use Illuminate\Http\Request;

/** Driver: el admin siempre; los demás solo si el admin les compartió algo. */
class AccesoDriver
{
    public function handle(Request $request, Closure $next)
    {
        abort_unless(Acceso::puedeEntrar($request->user()), 403, 'No tiene archivos compartidos en Driver.');

        return $next($request);
    }
}
