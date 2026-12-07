<?php

namespace App\Http\Controllers\Pos;

use App\Models\Pos\PosDevolucion;
use App\Models\Pos\PosVenta;
use App\Services\Pos\Devoluciones;
use Illuminate\Http\Request;

class DevolucionController extends PosBase
{
    public function index(Request $request)
    {
        $c = $this->comunes($request);
        $q = trim((string) $request->input('q', ''));
        $devoluciones = PosDevolucion::where('cyber_id', $c['cyberPos']->id)
            ->with(['venta:id,numero,cliente_nombre,cliente_id', 'venta.cliente', 'usuario:id,name'])
            ->when($q !== '', fn ($w) => $w->where(fn ($x) => $x->where('numero', 'like', "%$q%")
                ->orWhereHas('venta', fn ($v) => $v->where('numero', 'like', "%$q%"))))
            ->latest('id')->paginate(25)->withQueryString();

        return view('pos.devoluciones', $c + compact('devoluciones', 'q'));
    }

    public function crear(Request $request, PosVenta $venta)
    {
        $this->delCyber($request, $venta);
        $venta->load(['items', 'pagos', 'cliente', 'devoluciones']);
        abort_if($venta->estado !== 'pagada', 404);

        return view('pos.devolucion-form', $this->comunes($request) + ['v' => $venta]);
    }

    public function guardar(Request $request, PosVenta $venta)
    {
        $this->delCyber($request, $venta);
        $d = $request->validate([
            'items' => ['required', 'array'],
            'items.*.venta_item_id' => ['required', 'integer'],
            'items.*.cantidad' => ['nullable', 'numeric', 'min:0'],
            'items.*.repone' => ['nullable', 'boolean'],
            'reembolso' => ['required', 'in:efectivo,saldo,metodo'],
            'metodo' => ['nullable', 'string', 'max:30'],
            'motivo' => ['required', 'string', 'min:3', 'max:200'],
            'clave_operacion' => ['nullable', 'uuid'],
        ], [], ['motivo' => 'motivo de la devolución']);
        foreach ($d['items'] as $i => $fila) {
            $d['items'][$i]['repone'] = $request->boolean("items.$i.repone");
        }
        $dev = Devoluciones::registrar($venta, $d, $this->config($request), $request->user());

        return redirect()->route('pos.devoluciones.show', $dev)->with('ok', 'Devolución ' . $dev->numero . ' registrada.');
    }

    public function show(Request $request, PosDevolucion $devolucion)
    {
        $this->delCyber($request, $devolucion);

        return view('pos.devolucion', $this->comunes($request) + ['d' => $devolucion->load(['items', 'venta.cliente', 'usuario'])]);
    }

    /** Nota de crédito para la impresora de tiquetes. ?imprimir=1 abre el diálogo de impresión. */
    public function tiquete(Request $request, PosDevolucion $devolucion)
    {
        $this->delCyber($request, $devolucion);

        return response()->view('pos.devolucion-tiquete', $this->comunes($request) + [
            'd' => $devolucion->load(['items', 'venta.cliente', 'venta.cyber', 'usuario']),
            'modo' => $request->boolean('imprimir') ? 'imprimir' : 'pantalla',
        ])->header('Cache-Control', 'private, no-store');
    }
}
