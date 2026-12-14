<?php

namespace App\Http\Middleware;

use App\Support\ModuloNasa;
use Closure;
use Illuminate\Http\Request;

class AccesoNasa
{
    public function handle(Request $request, Closure $next)
    {
        abort_unless(ModuloNasa::puedeUsar($request->user()), 403, 'El módulo NASA no está habilitado para su cuenta.');

        return $next($request);
    }
}
