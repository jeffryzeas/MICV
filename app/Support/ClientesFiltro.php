<?php

namespace App\Support;

use App\Models\Cliente;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;

/**
 * Filtros, orden y búsqueda de la lista de clientes. Los usan la lista, la exportación y las acciones en lote,
 * así lo que se ve, lo que se exporta y lo que se cambia siempre coinciden.
 */
class ClientesFiltro
{
    public const ORDENES = [
        'recientes' => 'Más recientes',
        'antiguos' => 'Más antiguos',
        'nombre' => 'Nombre (A-Z)',
        'nombre_desc' => 'Nombre (Z-A)',
        'actualizados' => 'Actualizados hace poco',
        'edad' => 'Menor edad',
        'edad_desc' => 'Mayor edad',
    ];

    public const CUENTAS = [
        'con' => 'Con cuenta propia',
        'sin' => 'Sin cuenta',
        'verificada' => 'Cuenta verificada',
        'pendiente' => 'Cuenta sin verificar',
        'desactivada' => 'Cuenta desactivada',
        'nunca' => 'Nunca ha ingresado',
    ];

    public const POR_PAGINA = [20, 50, 100];

    /** @var array<string,string> */
    public array $f;

    public function __construct(public User $u, array $entrada)
    {
        $txt = fn ($k, $max = 80) => is_string($entrada[$k] ?? null) ? mb_substr(trim($entrada[$k]), 0, $max) : '';
        $en = fn ($k, array $validos) => in_array($entrada[$k] ?? '', $validos, true) ? $entrada[$k] : '';
        $fecha = fn ($k) => preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) ($entrada[$k] ?? '')) ? $entrada[$k] : '';
        $paises = array_keys(Nacionalidades::lista());
        $this->f = [
            'q' => $txt('q', 120),
            'sexo' => $en('sexo', ['M', 'F', 'O']),
            'tipo_documento' => $txt('tipo_documento', 40),
            'cyber_id' => $u->esAdmin() && ctype_digit((string) ($entrada['cyber_id'] ?? '')) ? (string) $entrada['cyber_id'] : '',
            'pais_nacimiento' => $en('pais_nacimiento', $paises),
            'nacionalidad' => $en('nacionalidad', $paises),
            'cuenta' => $en('cuenta', array_keys(self::CUENTAS)),
            'estado' => $en('estado', ['activo', 'mantenimiento']),
            'foto' => $en('foto', ['con', 'sin']),
            'desde' => $fecha('desde'),
            'hasta' => $fecha('hasta'),
            'orden' => $en('orden', array_keys(self::ORDENES)) ?: 'recientes',
            // Selección de la lista (exportar o cambiar solo esos): «12,45,78».
            'ids' => implode(',', array_slice(array_unique(array_filter(array_map('intval', is_array($entrada['ids'] ?? null) ? $entrada['ids'] : explode(',', (string) ($entrada['ids'] ?? ''))))), 0, 1000)),
            'por_pagina' => in_array((int) ($entrada['por_pagina'] ?? 0), self::POR_PAGINA, true) ? (string) (int) $entrada['por_pagina'] : '20',
        ];
    }

    public static function desde(Request $r): self
    {
        return new self($r->user(), $r->query() + $r->post());
    }

    /** Clientes que esta persona puede ver, sin filtros (para los totales). */
    public function base(): Builder
    {
        return Cliente::query()->personas()->visiblesPara($this->u)
            ->when($this->f['cyber_id'] !== '', fn ($w) => $w->whereHas('cybers', fn ($x) => $x->where('cybers.id', $this->f['cyber_id'])));
    }

    public function consulta(): Builder
    {
        $f = $this->f;
        $q = $this->base();
        if ($f['q'] !== '') {
            $limpio = \App\Services\ClienteGuardar::limpiar($f['q']);
            $esc = fn ($s) => '%'.$s.'%';
            $q->where(function ($x) use ($f, $limpio, $esc) {
                $x->where(function ($n) use ($f, $esc) {
                    foreach (preg_split('/\s+/', $f['q']) as $p) {
                        $n->where(fn ($y) => $y->where('primer_nombre', 'like', $esc($p))
                            ->orWhere('segundo_nombre', 'like', $esc($p))
                            ->orWhere('primer_apellido', 'like', $esc($p))
                            ->orWhere('segundo_apellido', 'like', $esc($p)));
                    }
                });
                if ($limpio !== '') {
                    $x->orWhere('numero_documento', 'like', $esc($limpio));
                }
                $x->orWhere('numero_documento', 'like', $esc(mb_strtoupper($f['q'])))
                    ->orWhere('correo', 'like', $esc($f['q']))
                    ->orWhere('telefono', 'like', $esc(preg_replace('/\D/', '', $f['q']) ?: $f['q']))
                    ->orWhere('profesion', 'like', $esc($f['q']));
            });
        }
        $q->when($f['ids'] !== '', fn ($w) => $w->whereIn('clientes.id', explode(',', $f['ids'])))
            ->when($f['sexo'] !== '', fn ($w) => $w->where('sexo', $f['sexo']))
            ->when($f['tipo_documento'] !== '', fn ($w) => $w->where('tipo_documento', $f['tipo_documento']))
            ->when($f['pais_nacimiento'] !== '', fn ($w) => $w->where('pais_nacimiento', $f['pais_nacimiento']))
            ->when($f['nacionalidad'] !== '', function ($w) use ($f) {
                [, $m, $fe] = Nacionalidades::lista()[$f['nacionalidad']];
                $w->whereIn('nacionalidad', array_unique([$m, $fe]));
            })
            ->when($f['estado'] !== '', fn ($w) => $w->where('activo', $f['estado'] === 'activo'))
            ->when($f['foto'] === 'con', fn ($w) => $w->whereNotNull('foto')->where('foto', '!=', ''))
            ->when($f['foto'] === 'sin', fn ($w) => $w->where(fn ($x) => $x->whereNull('foto')->orWhere('foto', '')))
            ->when($f['desde'] !== '', fn ($w) => $w->where('created_at', '>=', $f['desde'].' 00:00:00'))
            ->when($f['hasta'] !== '', fn ($w) => $w->where('created_at', '<=', $f['hasta'].' 23:59:59'));
        match ($f['cuenta']) {
            'con' => $q->whereNotNull('user_id'),
            'sin' => $q->whereNull('user_id'),
            'verificada' => $q->whereHas('usuario', fn ($u) => $u->where(fn ($x) => $x->whereNotNull('email_verified_at')->orWhereNotNull('telegram_verificado_en')->orWhereNotNull('whatsapp_verificado_en'))),
            'pendiente' => $q->whereHas('usuario', fn ($u) => $u->whereNull('email_verified_at')->whereNull('telegram_verificado_en')->whereNull('whatsapp_verificado_en')),
            'desactivada' => $q->whereHas('usuario', fn ($u) => $u->where('activo', false)),
            'nunca' => $q->whereHas('usuario', fn ($u) => $u->whereNull('ultimo_acceso')),
            default => null,
        };
        match ($f['orden']) {
            'antiguos' => $q->orderBy('created_at')->orderBy('id'),
            'nombre' => $q->orderBy('primer_nombre')->orderBy('primer_apellido')->orderBy('id'),
            'nombre_desc' => $q->orderByDesc('primer_nombre')->orderByDesc('primer_apellido')->orderByDesc('id'),
            'actualizados' => $q->orderByDesc('updated_at')->orderByDesc('id'),
            'edad' => $q->orderByRaw('fecha_nacimiento IS NULL')->orderByDesc('fecha_nacimiento'),
            'edad_desc' => $q->orderByRaw('fecha_nacimiento IS NULL')->orderBy('fecha_nacimiento'),
            default => $q->orderByDesc('created_at')->orderByDesc('id'),
        };

        return $q;
    }

    /** Filtros activos para mostrarlos como etiquetas que se pueden quitar: [clave => texto]. */
    public function activos(\Illuminate\Support\Collection $cybers): array
    {
        $f = $this->f;
        $paises = Nacionalidades::paises();
        $tipos = collect(Pais::todos())->flatMap(fn ($p) => $p['documentos'])->all();
        $a = [
            'q' => $f['q'] !== '' ? '«'.$f['q'].'»' : null,
            'sexo' => ['M' => 'Hombres', 'F' => 'Mujeres', 'O' => 'Otro sexo'][$f['sexo']] ?? null,
            'tipo_documento' => $f['tipo_documento'] !== '' ? ($tipos[$f['tipo_documento']] ?? $f['tipo_documento']) : null,
            'cyber_id' => $f['cyber_id'] !== '' ? 'Negocio: '.($cybers->firstWhere('id', (int) $f['cyber_id'])?->nombre ?? '#'.$f['cyber_id']) : null,
            'pais_nacimiento' => $f['pais_nacimiento'] !== '' ? 'Nació en '.$paises[$f['pais_nacimiento']] : null,
            'nacionalidad' => $f['nacionalidad'] !== '' ? 'Nacionalidad: '.Nacionalidades::lista()[$f['nacionalidad']][1] : null,
            'cuenta' => self::CUENTAS[$f['cuenta']] ?? null,
            'estado' => ['activo' => 'Activos', 'mantenimiento' => 'En mantenimiento'][$f['estado']] ?? null,
            'foto' => ['con' => 'Con foto', 'sin' => 'Sin foto'][$f['foto']] ?? null,
            'desde' => $f['desde'] !== '' ? 'Desde '.date('d/m/Y', strtotime($f['desde'])) : null,
            'hasta' => $f['hasta'] !== '' ? 'Hasta '.date('d/m/Y', strtotime($f['hasta'])) : null,
        ];

        return array_filter($a);
    }

    /** Parámetros de la URL sin los vacíos ni los valores por defecto. */
    public function parametros(array $menos = []): array
    {
        return array_filter(array_diff_key($this->f, array_flip(array_merge($menos, ['ids']))) + ($this->f['ids'] !== '' && !in_array('ids', $menos, true) ? ['ids' => $this->f['ids']] : []), fn ($v, $k) => $v !== '' && !($k === 'orden' && $v === 'recientes') && !($k === 'por_pagina' && $v === '20'), ARRAY_FILTER_USE_BOTH);
    }
}
