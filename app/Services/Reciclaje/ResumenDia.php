<?php

namespace App\Services\Reciclaje;

use App\Models\Reciclaje\Boleta;
use App\Models\Reciclaje\Carga;
use App\Models\Reciclaje\ClienteContacto;
use App\Models\Reciclaje\Desecho;
use App\Models\Reciclaje\Despacho;
use App\Models\Reciclaje\Insumo;
use App\Models\Reciclaje\InsumoMovimiento;
use App\Models\Reciclaje\OrdenTrabajo;
use App\Models\Reciclaje\PerfilNegocio;
use App\Models\Reciclaje\Personal;
use App\Models\Reciclaje\PichingaMovimiento;
use App\Models\Reciclaje\PichingaTipo;
use App\Models\Reciclaje\Pintura;
use App\Models\Reciclaje\PinturaEntrada;
use App\Models\Reciclaje\PinturaGasto;
use App\Models\Reciclaje\Solvente;
use App\Models\Reciclaje\SolventeConsumo;
use App\Support\Reciclaje;
use Illuminate\Support\Carbon;

/**
 * Lo que pasó en la recicladora en un día: boletas, despachos, pichingas (lavadas, salidas, tipos nuevos),
 * solventes (consumos, nuevos, terminados), pintura, insumos, desechos, alertas y cumpleaños.
 * Sirve para el PDF del día, el mensaje al jefe y el texto para copiar.
 */
class ResumenDia
{
    private static function n($v): string
    {
        return rtrim(rtrim(number_format((float) $v, 2, '.', ','), '0'), '.');
    }

    public function datos(Carbon $fecha): array
    {
        $f = $fecha->toDateString();
        $mods = Reciclaje::habilitados(Reciclaje::negocio());
        $tiene = fn (string $m) => in_array('rec_'.$m, $mods, true);
        $si = fn ($v) => is_bool($v) ? $v : (is_numeric($v) ? (int) $v === 1 : !in_array(mb_strtolower(trim((string) $v)), ['', '0', 'no', 'false'], true));
        $d = ['fecha' => $fecha, 'negocio' => (string) PerfilNegocio::actual()->nombre, 'secciones' => []];

        if ($tiene('boletas')) {
            $bs = Boleta::whereDate('fecha', $f)->orderBy('numero')->get();
            $rec = $ent = 0;
            $peso = 0.0;
            $lista = [];
            foreach ($bs as $b) {
                $r = $e = 0;
                foreach ((array) ($b->detalles ?? []) as $x) {
                    $c = (int) ($x['cant'] ?? 0);
                    $r += $si($x['recoleccion'] ?? null) ? $c : 0;
                    $e += $si($x['entrega'] ?? null) ? $c : 0;
                    $peso += (float) (is_numeric($x['peso'] ?? null) ? $x['peso'] : 0);
                }
                $rec += $r;
                $ent += $e;
                $lista[] = ['numero' => $b->numero, 'nombre' => $b->nombre, 'recolectados' => $r, 'entregados' => $e];
            }
            $d['boletas'] = ['total' => $bs->count(), 'recolectados' => $rec, 'entregados' => $ent, 'peso' => $peso, 'lista' => $lista];
        }
        if ($tiene('despachos')) {
            $ds = Despacho::whereDate('fecha', $f)->orderBy('numero')->get();
            $d['despachos'] = ['total' => $ds->count(), 'terminados' => $ds->where('estado', 'completo')->count(),
                'lista' => $ds->map(fn ($x) => ['numero' => $x->numero, 'cliente' => $x->cliente, 'estado' => $x->estado === 'completo' ? 'Terminado' : 'En ruta'])->all()];
        }
        if ($tiene('ordenes')) {
            $d['ordenes'] = ['nuevas' => OrdenTrabajo::whereDate('created_at', $f)->count(),
                'finalizadas' => OrdenTrabajo::where('estado', 'finalizada')->whereDate('updated_at', $f)->count()];
        }
        if ($tiene('cargas')) {
            $d['cargas'] = ['nuevas' => Carga::whereDate('created_at', $f)->count(), 'finalizadas' => Carga::whereDate('finalizado_at', $f)->count()];
        }
        if ($tiene('pichingas')) {
            $mov = PichingaMovimiento::whereDate('fecha', $f)->get();
            $porTipo = [];
            foreach ($mov as $m) {
                $porTipo[$m->tipo] ??= ['lavadas' => 0, 'salidas' => 0];
                $porTipo[$m->tipo][$m->movimiento === 'salida' ? 'salidas' : 'lavadas'] += (int) $m->cantidad;
            }
            ksort($porTipo);
            $d['pichingas'] = [
                'lavadas' => (int) $mov->where('movimiento', 'lavada')->sum('cantidad'),
                'salidas' => (int) $mov->where('movimiento', 'salida')->sum('cantidad'),
                'por_tipo' => $porTipo,
                'tipos_nuevos' => PichingaTipo::whereDate('created_at', $f)->orderBy('nombre')->pluck('nombre')->all(),
            ];
        }
        if ($tiene('solventes')) {
            $cs = SolventeConsumo::with('solvente')->whereDate('fecha', $f)->orderBy('id')->get();
            $d['solventes'] = [
                'galones' => (float) $cs->sum('galones'),
                'thinner' => (float) $cs->filter(fn ($c) => $c->solvente?->tipo === 'thinner')->sum('galones'),
                'varsol' => (float) $cs->filter(fn ($c) => $c->solvente?->tipo === 'varsol')->sum('galones'),
                'lavados' => (int) $cs->sum('estanones_lavados'),
                'consumos' => $cs->map(fn ($c) => ['persona' => $c->persona ?: '—', 'solvente' => $c->solvente?->nombre ?? '—', 'galones' => (float) $c->galones,
                    'lavados' => (int) $c->estanones_lavados, 'uso' => $c->uso_vario ? 'Uso varios' : 'Lavado'])->all(),
                'nuevos' => Solvente::whereDate('created_at', $f)->orderBy('nombre')->pluck('nombre')->all(),
                'terminados' => Solvente::whereDate('fecha_finalizado', $f)->orderBy('nombre')->pluck('nombre')->all(),
            ];
        }
        if ($tiene('pinturas')) {
            $gs = PinturaGasto::whereDate('fecha', $f)->get();
            $d['pintura'] = ['cubetas' => (float) $gs->sum('cubetas'), 'estanones' => (int) $gs->sum('estanones_pintados'),
                'entradas' => (float) PinturaEntrada::whereDate('fecha', $f)->sum('cubetas'),
                'disponible' => (float) Pintura::where('estado', 'activo')->get()->sum(fn ($p) => $p->disponible())];
        }
        if ($tiene('insumos')) {
            $d['insumos'] = InsumoMovimiento::with('insumo')->whereDate('fecha', $f)->orderBy('id')->get()
                ->map(fn ($m) => ['nombre' => $m->insumo?->nombre ?? '—', 'tipo' => $m->tipo, 'cantidad' => (float) $m->cantidad, 'unidad' => $m->insumo?->unidad ?? ''])->all();
        }
        if ($tiene('desechos')) {
            $des = Desecho::whereDate('fecha', $f)->get();
            $d['desechos'] = ['registros' => $des->count(), 'peso' => (float) $des->sum('peso')];
        }
        // Alertas de inventario
        $alertas = [];
        if ($tiene('insumos')) {
            foreach (Insumo::all() as $i) {
                if ($i->porAgotarse()) {
                    $alertas[] = 'Insumo '.$i->nombre.': quedan '.self::n($i->stock()).' '.$i->unidad;
                }
            }
        }
        if ($tiene('pinturas')) {
            foreach (Pintura::where('estado', 'activo')->get() as $p) {
                if ($p->porAgotarse()) {
                    $alertas[] = 'Pintura '.$p->nombre.': quedan '.self::n($p->disponible()).' cubetas';
                }
            }
        }
        if ($tiene('solventes')) {
            foreach (Solvente::where('estado', 'activo')->get() as $s) {
                if ($s->disponible() <= 5) {
                    $alertas[] = 'Solvente '.$s->nombre.': quedan '.self::n($s->disponible()).' gal';
                }
            }
        }
        $d['alertas'] = $alertas;
        $d['cumpleanos'] = $tiene('cumpleanos') && PerfilNegocio::actual()->cumple_avisar_jefe !== false ? collect($this->cumpleanosDe($fecha))->pluck('nombre')->all() : [];
        $d['hay_movimiento'] = ($d['boletas']['total'] ?? 0) + ($d['despachos']['total'] ?? 0) + ($d['pichingas']['lavadas'] ?? 0) + ($d['pichingas']['salidas'] ?? 0)
            + count($d['solventes']['consumos'] ?? []) + ($d['pintura']['cubetas'] ?? 0) + count($d['insumos'] ?? []) + ($d['desechos']['registros'] ?? 0)
            + ($d['ordenes']['nuevas'] ?? 0) + ($d['cargas']['nuevas'] ?? 0) + count($d['pichingas']['tipos_nuevos'] ?? []) + count($d['solventes']['nuevos'] ?? []) > 0;

        return $d;
    }

    /** Una línea para el mensaje de WhatsApp (sin saltos: así lo pide Meta). */
    public function destacados(array $d): string
    {
        $p = [];
        if (isset($d['boletas']) && $d['boletas']['total']) {
            $p[] = $d['boletas']['total'].' boleta(s)'.($d['boletas']['recolectados'] ? ', '.$d['boletas']['recolectados'].' envases recolectados' : '').($d['boletas']['entregados'] ? ', '.$d['boletas']['entregados'].' entregados' : '');
        }
        if (isset($d['despachos']) && $d['despachos']['total']) {
            $p[] = $d['despachos']['total'].' despacho(s)'.($d['despachos']['terminados'] ? ' ('.$d['despachos']['terminados'].' terminados)' : '');
        }
        if (isset($d['pichingas'])) {
            if ($d['pichingas']['lavadas']) {
                $p[] = $d['pichingas']['lavadas'].' pichingas lavadas';
            }
            if ($d['pichingas']['salidas']) {
                $p[] = $d['pichingas']['salidas'].' pichingas salieron';
            }
            if ($d['pichingas']['tipos_nuevos']) {
                $p[] = 'tipo nuevo de pichinga: '.implode(', ', $d['pichingas']['tipos_nuevos']);
            }
        }
        if (isset($d['solventes'])) {
            if ($d['solventes']['galones']) {
                $p[] = self::n($d['solventes']['galones']).' gal de solvente'.($d['solventes']['lavados'] ? ' ('.$d['solventes']['lavados'].' estañones lavados)' : '');
            }
            if ($d['solventes']['nuevos']) {
                $p[] = 'solvente nuevo: '.implode(', ', $d['solventes']['nuevos']);
            }
            if ($d['solventes']['terminados']) {
                $p[] = 'solvente terminado: '.implode(', ', $d['solventes']['terminados']);
            }
        }
        if (isset($d['pintura']) && $d['pintura']['cubetas']) {
            $p[] = self::n($d['pintura']['cubetas']).' cubetas de pintura'.($d['pintura']['estanones'] ? ' ('.$d['pintura']['estanones'].' estañones pintados)' : '');
        }
        if (!empty($d['insumos'])) {
            $p[] = count($d['insumos']).' movimiento(s) de insumos';
        }
        if (isset($d['desechos']) && $d['desechos']['registros']) {
            $p[] = $d['desechos']['registros'].' desecho(s), '.self::n($d['desechos']['peso']).' kg';
        }
        if ($d['alertas']) {
            $p[] = count($d['alertas']).' alerta(s) de inventario';
        }
        if ($d['cumpleanos']) {
            $p[] = 'hoy cumple años: '.implode(', ', $d['cumpleanos']);
        }
        $t = $p ? implode(' · ', $p) : 'sin movimientos registrados';

        return mb_strimwidth($t, 0, 700, '…');
    }

    /** Texto completo para copiar o enviar por SMS. */
    public function texto(array $d): string
    {
        $l = ['📋 *Resumen del día · '.$d['negocio'].'*', '📅 '.$d['fecha']->locale('es')->isoFormat('dddd D [de] MMMM [de] YYYY'), ''];
        foreach (array_filter(explode(' · ', $this->destacados($d))) as $x) {
            $l[] = '• '.mb_strtoupper(mb_substr($x, 0, 1)).mb_substr($x, 1);
        }
        if (!empty($d['pichingas']['por_tipo'])) {
            $l[] = '';
            $l[] = '🧼 *Pichingas*';
            foreach ($d['pichingas']['por_tipo'] as $tipo => $x) {
                $l[] = '• '.$tipo.': '.$x['lavadas'].' lavadas'.($x['salidas'] ? ', '.$x['salidas'].' salidas' : '');
            }
        }
        if (!empty($d['solventes']['consumos'])) {
            $l[] = '';
            $l[] = '🛢️ *Solventes*';
            foreach ($d['solventes']['consumos'] as $c) {
                $l[] = '• '.$c['persona'].' · '.$c['solvente'].': '.self::n($c['galones']).' gal'.($c['lavados'] ? ', '.$c['lavados'].' est. lavados' : '');
            }
        }
        if ($d['alertas']) {
            $l[] = '';
            $l[] = '⚠️ *Por agotarse*';
            foreach ($d['alertas'] as $a) {
                $l[] = '• '.$a;
            }
        }

        return implode("\n", $l);
    }

    /** PDF del día (Chromium). */
    public function pdf(Carbon $fecha): string
    {
        $d = $this->datos($fecha);
        $html = Pdf::documento(view('reciclaje.pdf.resumen_dia', ['d' => $d, 'n' => fn ($v) => self::n($v)])->render(), '', 'Resumen del día');

        return app(Pdf::class)->generar($html, ['formato' => 'letter', 'margen' => ['top' => '10mm', 'right' => '11mm', 'bottom' => '14mm', 'left' => '11mm'], 'pie' => 'Resumen del día']);
    }

    /** Personal y contactos de clientes que cumplen años en esa fecha. */
    public function cumpleanosDe(Carbon $fecha): array
    {
        return collect($this->cumpleaneros())->filter(fn ($p) => $p['fecha']->format('m-d') === $fecha->format('m-d')
            || ($fecha->format('m-d') === '02-28' && !$fecha->isLeapYear() && $p['fecha']->format('m-d') === '02-29'))->values()->all();
    }

    /** Todas las personas con fecha de nacimiento: [tipo, id, nombre, telefono, fecha, detalle]. */
    public function cumpleaneros(): array
    {
        $out = [];
        foreach (Personal::whereNotNull('fecha_nacimiento')->where('activo', true)->get() as $p) {
            $out[] = ['tipo' => 'personal', 'id' => $p->id, 'nombre' => $p->nombre, 'telefono' => $p->telefono, 'fecha' => $p->fecha_nacimiento,
                'detalle' => implode(', ', array_map(fn ($k) => Personal::puestos()[$k] ?? $k, (array) ($p->puestos ?: [$p->puesto]))) ?: 'Personal'];
        }
        foreach (ClienteContacto::with('cliente')->whereNotNull('fecha_nacimiento')->where('activo', true)->get() as $c) {
            $out[] = ['tipo' => 'contacto', 'id' => $c->id, 'nombre' => $c->nombre, 'telefono' => $c->telefono, 'fecha' => $c->fecha_nacimiento,
                'detalle' => trim(($c->cargo ? $c->cargo.' · ' : '').($c->cliente?->nombre ?? 'Cliente'))];
        }

        return $out;
    }
}
