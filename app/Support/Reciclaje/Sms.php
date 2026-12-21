<?php

namespace App\Support\Reciclaje;

use App\Models\Reciclaje\Pintura;
use App\Models\Reciclaje\PinturaGasto;
use App\Models\Reciclaje\Solvente;
use App\Models\Reciclaje\SolventeConsumo;
use App\Models\Reciclaje\PichingaMovimiento;
use Illuminate\Support\Carbon;

class Sms
{
    private static function n($v): string
    {
        return rtrim(rtrim(number_format((float) $v, 2, '.', ''), '0'), '.');
    }

    /** SMS maestro del día: pintura + thinner + estañones lavados (todos los lavadores). */
    public static function resumenDia(Carbon $fecha): string
    {
        $f = $fecha->format('Y-m-d');
        $l = [];

        // Pintura
        $dispPintura = Pintura::where('estado', 'activo')->get()->sum(fn ($p) => $p->disponible());
        $gastos = PinturaGasto::whereDate('fecha', $f)->get();
        $l[] = '🎨 *Pintura*';
        $l[] = '*Disponible: ' . self::n($dispPintura) . ' cubetas.*';
        if ($gastos->count()) {
            foreach ($gastos as $g) {
                $det = $g->estanones_pintados ? ' (' . $g->estanones_pintados . ' est pintados' . ($g->color ? ' ' . mb_strtoupper($g->color) : '') . ')' : '';
                $l[] = '• Gasto del día: ' . self::n($g->cubetas) . ' cubetas' . $det . '.';
            }
        } else {
            $l[] = '• Gasto del día: 0 cubetas.';
        }
        $l[] = '';

        // Thinner
        $thinner = SolventeConsumo::whereDate('fecha', $f)->whereHas('solvente', fn ($q) => $q->where('tipo', 'thinner'))->get();
        $l[] = '🛢️ *Consumo de Thinner*';
        if ($thinner->count()) {
            foreach ($thinner as $c) {
                $l[] = '• Gasto de ' . ($c->persona ?? '—') . ': ' . self::n($c->galones) . ' galones.';
            }
        } else {
            $l[] = '• Sin consumo de thinner hoy.';
        }
        $l[] = '';

        // Estañones lavados — SIEMPRE los lavadores REALES (los que registraron lavado),
        // NO los que solo agarraron solvente para uso vario/diario.
        $l[] = '📋 *Estañones Lavados*';
        $lavadores = SolventeConsumo::whereHas('solvente', fn ($q) => $q->where('proposito', 'lavar'))
            ->where('uso_vario', false)
            ->where(function ($w) {
                $w->whereNotNull('estanones_lavados')->orWhereNotNull('revisados')->orWhereNotNull('pendientes');
            })
            ->whereNotNull('persona')->distinct()->orderBy('persona')->pluck('persona');

        if ($lavadores->isEmpty()) {
            $l[] = '• (Aún no hay lavadores registrados)';
        }
        foreach ($lavadores as $lav) {
            $hoy = SolventeConsumo::whereDate('fecha', $f)->where('persona', $lav)
                ->where('uso_vario', false)
                ->whereHas('solvente', fn ($q) => $q->where('proposito', 'lavar'))->get();
            $ultPend = SolventeConsumo::where('persona', $lav)
                ->whereHas('solvente', fn ($q) => $q->where('proposito', 'lavar'))
                ->where('uso_vario', false)
                ->whereNotNull('pendientes')->orderByDesc('fecha')->orderByDesc('id')->value('pendientes');

            $l[] = '• *' . $lav . ':*';
            $l[] = ' * Lavados hoy: ' . (int) $hoy->sum('estanones_lavados') . ' est.';
            $l[] = ' * Revisados: ' . (int) $hoy->sum('revisados') . ' est buenos';
            $l[] = ' * Uso de solvente: ' . self::n($hoy->sum('galones')) . ' galones.';
            $l[] = ' * Pendientes de lavar: ' . (int) ($ultPend ?? 0) . ' est.';
        }

        return implode("\n", $l);
    }

    /** SMS de pichingas: actividad del día + inventario disponible, sin total general. */
    public static function pichingas(Carbon $fecha, ?string $responsable = null): string
    {
        $f = $fecha->format('Y-m-d');

        // Si no se eligió responsable pero todo el lavado del día corresponde a una sola
        // persona, se usa su nombre automáticamente en el encabezado.
        if (! $responsable) {
            $delDia = PichingaMovimiento::whereDate('fecha', $f)->where('movimiento', 'lavada')
                ->whereNotNull('responsable')->distinct()->pluck('responsable');
            if ($delDia->count() === 1) {
                $responsable = $delDia->first();
            }
        }

        $l = [];
        // Título fijo para que se sepa de qué es el mensaje; el responsable va debajo.
        $l[] = '🧴 *ENVASES PLÁSTICOS LAVADOS (PICHINGAS)*';
        if ($responsable) {
            $l[] = '👤 Lavó: *' . mb_strtoupper($responsable) . '*';
        }
        $l[] = '📅 ' . $fecha->format('d/m/Y');
        $l[] = '';
        $l[] = '🧼 *Lavado del día*';

        $hoy = PichingaMovimiento::whereDate('fecha', $f)->where('movimiento', 'lavada');
        if ($responsable) {
            $hoy->where('responsable', $responsable);
        }
        $hoy = $hoy->orderByDesc('cuenta')->orderBy('id')->get();

        if ($hoy->isEmpty()) {
            $l[] = 'Sin registros para esta fecha.';
        } else {
            foreach ($hoy->values() as $indice => $m) {
                if ($indice > 0) $l[] = '────────────';
                $l[] = '*' . (int) $m->cantidad . '*  ' . $m->tipo;
                if ($m->nota) $l[] = 'Nota: ' . $m->nota;
            }
        }

        $l[] = '';
        $l[] = '📦 *Inventario disponible*';

        // Solo existencias positivas. Los tipos en cero no se muestran en el SMS.
        $inv = PichingaMovimiento::where('cuenta', true)
            ->selectRaw("tipo, sum(case when movimiento = 'lavada' then cantidad else 0 end) - sum(case when movimiento = 'salida' then cantidad else 0 end) as total")
            ->groupBy('tipo')
            ->havingRaw("sum(case when movimiento = 'lavada' then cantidad else 0 end) - sum(case when movimiento = 'salida' then cantidad else 0 end) > 0")
            ->orderBy('tipo')
            ->get();

        if ($inv->isEmpty()) {
            $l[] = 'Sin existencias disponibles.';
        } else {
            foreach ($inv->values() as $indice => $i) {
                if ($indice > 0) $l[] = '────────────';
                $l[] = '*' . $i->tipo . ':* ' . (int) $i->total . ' unidades';
            }
        }

        return implode("\n", $l);
    }
}
