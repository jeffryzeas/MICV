<?php

namespace App\Http\Middleware;

use App\Support\Reciclaje;
use Closure;
use Illuminate\Http\Request;

/**
 * Módulos de reciclaje: hace falta un negocio con el módulo activo y permiso del usuario.
 * Uso: ->middleware('reciclaje:rec_boletas'); sin módulo = cualquiera de los de reciclaje.
 */
class AccesoReciclaje
{
    public function handle(Request $request, Closure $next, ?string $modulo = null)
    {
        $u = $request->user();
        abort_unless($u && ($u->esAdmin() || $u->esCyber()), 403);
        $c = Reciclaje::negocio();
        if (!$c) {
            abort(403, $u->esAdmin()
                ? 'Todavía no hay recicladoras: active los módulos de reciclaje a un negocio en Negocios.'
                : 'Su negocio no tiene activos los módulos de reciclaje.');
        }
        $ok = $modulo
            ? Reciclaje::puede($modulo)
            : collect(Reciclaje::habilitados($c))->contains(fn ($m) => Reciclaje::puede($m));
        abort_unless($ok, 403, 'Su cuenta no tiene permiso para este módulo.');

        return $next($request);
    }
}
