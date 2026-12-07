<?php

namespace App\Services\Pos;

use App\Models\Pos\PosCaja;
use App\Models\Pos\PosCajaMovimiento;
use App\Models\Pos\PosConfig;
use App\Models\Pos\PosDevolucion;
use App\Models\Pos\PosDevolucionItem;
use App\Models\Pos\PosProducto;
use App\Models\Pos\PosVenta;
use App\Models\Pos\PosVentaItem;
use App\Models\User;
use App\Models\Actividad;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Devolución parcial o total de una venta, sin anularla.
 * Repone el inventario de lo que vuelve en buen estado y devuelve el dinero en efectivo,
 * como saldo a favor del cliente o por el mismo medio de pago.
 */
class Devoluciones
{
    /**
     * @param  array{items: array<int, array{venta_item_id: int, cantidad: float|string, repone?: bool}>, reembolso: string, metodo?: ?string, motivo: string, clave_operacion?: ?string}  $d
     */
    public static function registrar(PosVenta $venta, array $d, PosConfig $cfg, User $u): PosDevolucion
    {
        if (!$u->tienePermiso('pos.devoluciones') || (!$u->esAdmin() && (int) $u->cyber_id !== (int) $venta->cyber_id)) {
            throw ValidationException::withMessages(['items' => 'No tiene permiso para hacer devoluciones en este negocio.']);
        }

        return DB::transaction(function () use ($venta, $d, $cfg, $u) {
            if (!empty($d['clave_operacion'])) {
                $anterior = PosDevolucion::where('cyber_id', $venta->cyber_id)->where('clave_operacion', $d['clave_operacion'])->first();
                if ($anterior) {
                    return $anterior;
                }
            }
            $venta = PosVenta::whereKey($venta->id)->where('cyber_id', $cfg->cyber_id)->lockForUpdate()->firstOrFail();
            if ($venta->estado !== 'pagada') {
                throw ValidationException::withMessages(['items' => 'Solo se pueden devolver artículos de ventas pagadas.']);
            }
            $items = PosVentaItem::where('venta_id', $venta->id)->lockForUpdate()->get()->keyBy('id');
            $yaDevuelto = PosDevolucionItem::whereIn('venta_item_id', $items->keys())
                ->selectRaw('venta_item_id, SUM(total) total, SUM(impuesto) impuesto, SUM(costo) costo')->groupBy('venta_item_id')->get()->keyBy('venta_item_id');

            $lineas = [];
            foreach ($d['items'] ?? [] as $fila) {
                $cant = round((float) ($fila['cantidad'] ?? 0), 3);
                if ($cant <= 0) {
                    continue;
                }
                $it = $items->get((int) ($fila['venta_item_id'] ?? 0));
                if (!$it) {
                    throw ValidationException::withMessages(['items' => 'Un artículo no pertenece a esta venta.']);
                }
                $restante = round((float) $it->cantidad - (float) $it->devuelto, 3);
                if ($cant - $restante > 0.0005) {
                    throw ValidationException::withMessages(['items' => "De «{$it->descripcion}» solo se pueden devolver " . self::cantidad($restante) . '.']);
                }
                // Proporcional al total de la línea; la última unidad se lleva el resto para no perder centavos.
                $previo = $yaDevuelto->get($it->id);
                if (abs($cant - $restante) < 0.0005) {
                    $total = round((float) $it->total - (float) ($previo->total ?? 0), 2);
                    $impuesto = round((float) $it->impuesto - (float) ($previo->impuesto ?? 0), 2);
                    $costo = round((float) $it->costo - (float) ($previo->costo ?? 0), 2);
                } else {
                    $parte = $cant / (float) $it->cantidad;
                    $total = round((float) $it->total * $parte, 2);
                    $impuesto = round((float) $it->impuesto * $parte, 2);
                    $costo = round((float) $it->costo * $parte, 2);
                }
                $lineas[] = ['item' => $it, 'cantidad' => $cant, 'total' => $total, 'impuesto' => $impuesto, 'costo' => $costo,
                    'repone' => (bool) ($fila['repone'] ?? true)];
            }
            if (!$lineas) {
                throw ValidationException::withMessages(['items' => 'Indique la cantidad a devolver de al menos un artículo.']);
            }
            $total = round(array_sum(array_column($lineas, 'total')), 2);
            $impuesto = round(array_sum(array_column($lineas, 'impuesto')), 2);
            if ($total - $venta->devolvible() > 0.005) {
                throw ValidationException::withMessages(['items' => 'La devolución supera lo que queda por devolver de la venta.']);
            }

            $reembolso = $d['reembolso'] ?? 'efectivo';
            // Lo vendido a crédito vuelve como saldo: no se entrega efectivo por algo que el cliente aún no pagó.
            if ($reembolso !== 'saldo' && $venta->pagos()->where('metodo', 'credito')->exists()) {
                throw ValidationException::withMessages(['reembolso' => 'Esta venta fue a crédito: la devolución se acredita al saldo del cliente.']);
            }
            $caja = null;
            $cuenta = null;
            $metodo = null;
            if ($reembolso === 'efectivo') {
                $caja = PosCaja::where('cyber_id', $cfg->cyber_id)->where('estado', 'abierta')->lockForUpdate()->first();
                if (!$caja) {
                    throw ValidationException::withMessages(['reembolso' => 'Para devolver efectivo, abra la caja primero.']);
                }
            } elseif ($reembolso === 'saldo') {
                if (!$venta->cliente_id) {
                    throw ValidationException::withMessages(['reembolso' => 'Para dejar saldo a favor, la venta debe tener un cliente registrado.']);
                }
                $cuenta = Credito::cuenta($cfg, (int) $venta->cliente_id);
            } elseif ($reembolso === 'metodo') {
                $metodo = (string) ($d['metodo'] ?? '');
                $usados = $venta->pagos()->where('metodo', '!=', 'efectivo')->where('metodo', '!=', 'credito')->pluck('metodo')->all();
                if (!in_array($metodo, $usados, true)) {
                    throw ValidationException::withMessages(['reembolso' => 'Elija uno de los medios con que se pagó la venta.']);
                }
            } else {
                throw ValidationException::withMessages(['reembolso' => 'Elija cómo se devuelve el dinero.']);
            }

            [$n, $numero] = $cfg->tomarDocumento('nota');
            $dev = PosDevolucion::create([
                'cyber_id' => $cfg->cyber_id, 'venta_id' => $venta->id, 'caja_id' => $caja?->id, 'user_id' => $u->id, 'cliente_id' => $venta->cliente_id,
                'clave_operacion' => $d['clave_operacion'] ?? null, 'consecutivo' => $n, 'numero' => $numero,
                'subtotal' => round($total - $impuesto, 2), 'impuesto' => $impuesto, 'total' => $total,
                'costo_total' => round(array_sum(array_column($lineas, 'costo')), 2),
                'reembolso' => $reembolso, 'metodo' => $metodo, 'motivo' => trim($d['motivo']),
            ]);

            $productos = PosProducto::whereIn('id', collect($lineas)->pluck('item.producto_id')->filter())->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            foreach ($lineas as $l) {
                $it = $l['item'];
                $dev->items()->create([
                    'venta_item_id' => $it->id, 'producto_id' => $it->producto_id, 'descripcion' => $it->descripcion, 'cantidad' => $l['cantidad'],
                    'precio' => $it->precio, 'impuesto' => $l['impuesto'], 'total' => $l['total'], 'costo' => $l['costo'], 'repone' => $l['repone'],
                ]);
                $it->update(['devuelto' => round((float) $it->devuelto + $l['cantidad'], 3)]);
                $producto = $productos->get($it->producto_id);
                if ($l['repone'] && $producto) {
                    Inventario::mover($producto, $l['cantidad'], 'devolucion', 'Devolución ' . $numero . ' (venta ' . $venta->numero . ')', $u->id);
                }
            }
            $venta->update(['devuelto' => round((float) $venta->devuelto + $total, 2)]);

            if ($caja) {
                PosCajaMovimiento::create(['caja_id' => $caja->id, 'user_id' => $u->id, 'tipo' => 'devolucion', 'monto' => $total, 'motivo' => 'Devolución ' . $numero . ' · venta ' . $venta->numero]);
            }
            if ($cuenta) {
                Credito::mover($cuenta, 'nota_credito', -$total, ['venta_id' => $venta->id, 'devolucion_id' => $dev->id, 'user_id' => $u->id, 'numero' => $numero, 'notas' => 'Devolución de la venta ' . $venta->numero]);
            }
            \App\Services\LibroIngresosGastos::devolucion($dev);
            Actividad::registrar('pos_devolucion', $numero . ' · ' . $cfg->dinero($total) . ' · venta ' . $venta->numero);

            return $dev;
        });
    }

    private static function cantidad(float $n): string
    {
        return rtrim(rtrim(number_format($n, 3, '.', ''), '0'), '.');
    }
}
