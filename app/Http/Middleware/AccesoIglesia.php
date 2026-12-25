<?php

namespace App\Http\Middleware;

use App\Support\Iglesia;
use Closure;
use Illuminate\Http\Request;

/** Módulos de iglesia: hace falta una iglesia con el módulo activo y permiso del usuario. Uso: ->middleware('iglesia:igl_miembros'). */
class AccesoIglesia
{
    public function handle(Request $request, Closure $next, string ...$modulos)
    {
        $u = $request->user();
        abort_unless($u && ($u->esAdmin() || $u->esCyber()), 403);
        $c = Iglesia::negocio();
        abort_unless($c, 403, $u->esAdmin()
            ? 'Todavía no hay iglesias: en Negocios registre una con el tipo «Iglesia evangélica».'
            : 'Su negocio no tiene activos los módulos de iglesia.');
        $ok = collect($modulos ?: Iglesia::habilitados($c))->contains(fn ($m) => Iglesia::puede($m));
        abort_unless($ok, 403, 'Su cuenta no tiene permiso para este módulo.');

        return $next($request);
    }
}
