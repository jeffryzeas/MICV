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

        $inicio = collect($planos)->firstWhere('id', 'dashboard') ?? ($planos[0] ?? null);
        $migas = $inicio ? [['Inicio', $inicio['url']]] : [];
        if ($activo === 'dashboard' || !$inicio) {
            return [];
        }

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

        // Registro que se está viendo (cliente, tarjeta, carta…): enlaza a su ficha si la tiene.
        $registro = collect($params)->first(fn ($v) => $v instanceof Model);
        if ($registro && !in_array($accion, self::SIN_REGISTRO, true)) {
            $etiqueta = self::nombre($registro);
            $base = implode('.', $partes);
            $ficha = null;
            foreach ([$base.'.show', $base.'.ver'] as $r) {
                if (Route::has($r) && $r !== $nombre) {
                    try {
                        $ficha = route($r, $registro);
                        break;
                    } catch (\Throwable) {
                        // otra firma
                    }
                }
            }
            if ($etiqueta !== '') { // sin ficha propia queda como texto («Usuarios › ADMIN › Editar usuario»)
                $migas[] = [$etiqueta, in_array($accion, ['show', 'ver'], true) ? null : $ficha];
            }
        }

        // Si la última miga ya es esta misma página (p. ej. «Config. y medidas del CV»), la reemplaza el título completo.
        $aqui = $limpia(request()->url());
        if (count($migas) > 2 && $limpia(end($migas)[1]) === $aqui && $titulo !== '' && !in_array($accion, ['show', 'ver'], true)) {
            array_pop($migas);
        }
        // Página actual: el título, si no repite la última miga.
        $ultima = end($migas);
        $norm = fn (string $t) => mb_strtolower(trim($t));
        if (($titulo !== '' && $norm($titulo) !== $norm((string) $ultima[0]) && !in_array($accion, ['show', 'ver'], true)) || count($migas) === 1) {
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
        foreach (['nombre', 'name', 'titulo', 'asunto', 'numero', 'codigo'] as $a) {
            $v = trim((string) ($m->getAttribute($a) ?? ''));
            if ($v !== '') {
                return mb_strimwidth($v, 0, 48, '…');
            }
        }

        return '#'.$m->getKey();
    }
}
