<?php

namespace App\Support;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Route;

/**
 * Ruta de navegación (migas de pan): «Inicio › Clientes › Juan Pérez › Editar cliente».
 * Se arma sola con el menú, el nombre de la ruta y el registro que se está viendo, para poder volver a cualquier nivel.
 * Una vista puede darla a mano: <x-layout :migas="[['Clientes', route('clientes.index')], ['Juan', null]]">.
 *
 * @return array<int, array{0: string, 1: ?string}>  [etiqueta, url|null] — la última es la página actual (sin enlace)
 */
class Migas
{
    /** Acciones que no son un registro: la miga final es el título de la página. */
    private const SIN_REGISTRO = ['index', 'create', 'crear', 'nuevo', 'store'];

    public static function armar(array $menu, string $activo, string $titulo): array
    {
        $planos = [];
        foreach ($menu as $item) {
            if (!empty($item['hijos'])) {
                foreach ($item['hijos'] as $k => $h) {
                    $planos[] = $h + ['grupo' => $item['label'], 'grupoUrl' => $item['hijos'][0]['url'] ?? null, 'primero' => $k === 0];
                }
            } elseif (!empty($item['url'])) {
                $planos[] = $item;
            }
        }
        $limpia = fn (?string $u) => $u ? rtrim(strtok($u, '?'), '/') : null;
        $porUrl = fn (?string $u) => $u ? collect($planos)->first(fn ($i) => empty($i['onclick']) && $limpia($i['url'] ?? null) === $limpia($u)) : null;

        $inicio = collect(['dashboard', 'mi-panel', 'mi-cv'])->map(fn ($id) => collect($planos)->firstWhere('id', $id))->filter()->first() ?? ($planos[0] ?? null);
        if (!$inicio) {
            return [];
        }
        $aqui = $limpia(request()->url());
        if ($activo === 'dashboard' || $limpia($inicio['url']) === $aqui) {
            return [['Inicio', null]]; // ya está en el inicio
        }
        $migas = [['Inicio', $inicio['url']]];

        $ruta = Route::current();
        $nombre = (string) ($ruta?->getName() ?? '');
        $partes = explode('.', $nombre);
        $accion = count($partes) > 1 ? array_pop($partes) : '';
        $params = $ruta?->parameters() ?? [];

        // Módulo: la lista de la sección (p. ej. «clientes.index»), aunque se haya entrado por «Registrar cliente».
        $item = collect($planos)->firstWhere('id', $activo);
        $modulo = null;
        for ($p = $partes; $p && !$modulo; array_pop($p)) {
            $indice = implode('.', $p).'.index';
            if (Route::has($indice)) {
                try {
                    $modulo = $porUrl(route($indice, array_intersect_key($params, array_flip(Route::getRoutes()->getByName($indice)->parameterNames()))));
                } catch (\Throwable) {
                    // la lista necesita datos que no hay aquí
                }
            }
        }
        $modulo ??= $item;
        if ($modulo && ($modulo['grupo'] ?? null)) {
            $migas[] = [$modulo['grupo'], $modulo['grupoUrl']];
            if (!$modulo['primero']) {
                $migas[] = [$modulo['label'], $modulo['url']];
            }
        } elseif ($modulo) {
            $migas[] = [$modulo['label'], $modulo['url']];
        }
        if ($item && $modulo && $item['id'] !== $modulo['id']) {
            if (($item['grupo'] ?? null) && ($item['grupo'] !== ($modulo['grupo'] ?? null))) {
                $migas[] = [$item['grupo'], $item['grupoUrl']];
            }
            $migas[] = [$item['label'], $item['url']];
        }

        // Registro que se está viendo (cliente, producto, usuario…): enlaza a su ficha si la tiene.
        // No se pone si la página es un destino del menú (p. ej. «Mi tarjeta»: es la de uno mismo).
        $registro = collect($params)->first(fn ($v) => $v instanceof Model);
        $esFicha = $registro && in_array($accion, ['show', 'ver'], true); // ficha con el nombre del registro como última miga
        $destinoMenu = $item && ($limpia($item['url']) === $aqui || mb_strtolower(trim($item['label'])) === mb_strtolower(trim($titulo)));
        if ($registro && !in_array($accion, self::SIN_REGISTRO, true) && !$destinoMenu) {
            $etiqueta = self::nombre($registro);
            $ficha = $esFicha ? null : self::ficha($ruta, $nombre, $partes, $registro);
            // Sin ficha y con el nombre ya en el título («Movimientos: Coca-Cola»), sobra.
            $repetido = !$ficha && !$esFicha && self::comparten($etiqueta, $titulo);
            if ($etiqueta !== '' && !$repetido) {
                $migas[] = [$etiqueta, $ficha];
            }
        }

        // Si la última miga ya es esta misma página (p. ej. «Config. y medidas del CV»), la reemplaza el título completo.
        if (count($migas) > 1 && $limpia(end($migas)[1]) === $aqui && $titulo !== '' && !$esFicha) {
            array_pop($migas);
        }
        // Página actual: el título, si no repite la última miga.
        $ultima = end($migas);
        $norm = fn (string $t) => mb_strtolower(trim($t));
        if (($titulo !== '' && $norm($titulo) !== $norm((string) $ultima[0]) && !$esFicha) || count($migas) === 1) {
            $migas[] = [$titulo, null];
        }
        // La última nunca es enlace (ya está ahí).
        $migas[count($migas) - 1][1] = null;
        // Quitar repetidas seguidas.
        $res = [];
        foreach ($migas as $m) {
            if (!$res || $norm($m[0]) !== $norm(end($res)[0])) {
                $res[] = $m;
            }
        }

        return count($res) > 1 ? $res : [];
    }

    /** Ficha del registro: «.show/.ver», si no la página de edición, si no la ruta del mismo módulo que termina en el registro. */
    private static function ficha($ruta, string $nombre, array $partes, Model $registro): ?string
    {
        $base = implode('.', $partes);
        foreach ([$base.'.show', $base.'.ver', $base.'.edit', $base.'.editar'] as $r) {
            if ($r !== $nombre && Route::has($r)) {
                try {
                    return route($r, $registro);
                } catch (\Throwable) {
                    // otra firma
                }
            }
        }
        // P. ej. «admin/tiktok/cuentas/{cuenta}/auditoria» → «admin/tiktok/cuentas/{cuenta}».
        $param = collect($ruta->parameters())->search(fn ($v) => $v === $registro);
        $uri = $ruta->uri();
        $corte = strpos($uri, '{'.$param.'}');
        if ($param === false || $corte === false) {
            return null;
        }
        $raiz = substr($uri, 0, $corte + strlen($param) + 2);
        if ($raiz === $uri) {
            return null;
        }
        foreach (Route::getRoutes()->getRoutesByMethod()['GET'] ?? [] as $r) {
            if ($r->uri() === $raiz && $r->getName()) {
                try {
                    return route($r->getName(), array_intersect_key($ruta->parameters(), array_flip($r->parameterNames())));
                } catch (\Throwable) {
                    return null;
                }
            }
        }

        return null;
    }

    /** ¿Comparten alguna palabra (3+ letras o números)? */
    private static function comparten(string $a, string $b): bool
    {
        $palabras = fn (string $t) => array_filter(preg_split('/[^\p{L}\p{N}]+/u', mb_strtolower($t)), fn ($w) => mb_strlen($w) >= 3);

        return (bool) array_intersect($palabras($a), $palabras($b));
    }

    /** Nombre legible de un registro. */
    public static function nombre(Model $m): string
    {
        foreach (['nombreCompleto', 'nombreVisible', 'etiqueta'] as $f) {
            if (method_exists($m, $f)) {
                try {
                    $v = trim((string) $m->{$f}());
                    if ($v !== '') {
                        return mb_strimwidth($v, 0, 48, '…');
                    }
                } catch (\Throwable) {
                    // sigue con otro
                }
            }
        }
        foreach (['nombre', 'name', 'titulo', 'asunto', 'numero', 'consecutivo', 'codigo', 'usuario', 'correo', 'email'] as $a) {
            $v = $m->getAttribute($a);
            $v = is_scalar($v) ? trim((string) $v) : ''; // «usuario» puede ser una relación
            if ($v !== '') {
                return mb_strimwidth($a === 'usuario' && !str_starts_with($v, '@') && $m->getTable() !== 'users' ? '@'.$v : $v, 0, 48, '…');
            }
        }
        // «Caja N.º 1», «Cuenta N.º 3»…
        $clase = trim(preg_replace('/(?<!^)[A-Z]/', ' $0', preg_replace('/^Pos(?=[A-Z])/', '', class_basename($m))));

        return $clase.' N.º '.$m->getKey();
    }
}
