<?php

namespace App\Http\Controllers\Pos;

use App\Models\Cliente;
use App\Models\Pos\PosCuenta;
use App\Models\Pos\PosCuentaMovimiento;
use App\Services\Pos\Credito;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Cuentas por cobrar: clientes con crédito, estado de cuenta y abonos. */
class CuentaController extends PosBase
{
    public function index(Request $request)
    {
        $c = $this->comunes($request);
        $q = trim((string) $request->input('q', ''));
        $filtro = $request->input('filtro', 'deben');
        $base = PosCuenta::where('cyber_id', $c['cyberPos']->id);
        $cuentas = (clone $base)->with('cliente')
            ->when($filtro === 'deben', fn ($w) => $w->where('saldo', '>', 0))
            ->when($filtro === 'favor', fn ($w) => $w->where('saldo', '<', 0))
            ->when($q !== '', fn ($w) => $w->whereHas('cliente', fn ($x) => $x->where('primer_nombre', 'like', "%$q%")
                ->orWhere('primer_apellido', 'like', "%$q%")->orWhere('numero_documento', 'like', "%$q%")))
            ->orderByDesc('saldo')->paginate(25)->withQueryString();

        return view('pos.cuentas', $c + [
            'cuentas' => $cuentas, 'q' => $q, 'filtro' => $filtro,
            'porCobrar' => (float) (clone $base)->where('saldo', '>', 0)->sum('saldo'),
            'deudores' => (clone $base)->where('saldo', '>', 0)->count(),
            'aFavor' => (float) -(clone $base)->where('saldo', '<', 0)->sum('saldo'),
        ]);
    }

    public function show(Request $request, PosCuenta $cuenta)
    {
        $this->delCyber($request, $cuenta);
        $movimientos = $cuenta->movimientos()->with(['usuario:id,name', 'venta:id,numero', 'devolucion:id,numero'])->latest('id')->paginate(30);

        return view('pos.cuenta', $this->comunes($request) + ['cuenta' => $cuenta->load('cliente'), 'movimientos' => $movimientos]);
    }

    /** Abre la cuenta de crédito de un cliente (desde su ficha o desde la lista). */
    public function crear(Request $request)
    {
        $cfg = $this->config($request);
        $d = $request->validate(['cliente_id' => ['required', 'integer']]);
        abort_unless(Cliente::visiblesPara($request->user())->whereKey($d['cliente_id'])->exists(), 404);
        $cuenta = DB::transaction(fn () => Credito::cuenta($cfg, (int) $d['cliente_id']));

        return redirect()->route('pos.cuentas.show', $cuenta)->with('ok', 'Cuenta de crédito lista.');
    }

    public function actualizar(Request $request, PosCuenta $cuenta)
    {
        $this->delCyber($request, $cuenta);
        $d = $request->validate([
            'limite' => ['nullable', 'numeric', 'min:0', 'max:999999999'],
            'notas' => ['nullable', 'string', 'max:300'],
        ]);
        $cuenta->update(['limite' => $d['limite'] ?? null, 'notas' => $d['notas'] ?? null, 'activo' => $request->boolean('activo')]);

        return back()->with('ok', 'Cuenta actualizada.');
    }

    public function abonar(Request $request, PosCuenta $cuenta)
    {
        $this->delCyber($request, $cuenta);
        $d = $request->validate([
            'monto' => ['required', 'numeric', 'min:0.01'],
            'metodo' => ['required', 'string', 'max:30'],
            'referencia' => ['nullable', 'string', 'max:60'],
            'notas' => ['nullable', 'string', 'max:200'],
            'clave_operacion' => ['nullable', 'uuid'],
        ]);
        $mov = Credito::abonar($this->config($request), $cuenta, $d, $request->user());

        return redirect()->route('pos.cuentas.show', $cuenta)->with('ok', 'Abono ' . $mov->numero . ' registrado.')->with('recibo', $mov->id);
    }

    /** Recibo del abono para la impresora de tiquetes. */
    public function recibo(Request $request, PosCuentaMovimiento $movimiento)
    {
        $this->delCyber($request, $movimiento);
        abort_unless($movimiento->tipo === 'abono', 404);

        return response()->view('pos.cuenta-recibo', $this->comunes($request) + [
            'm' => $movimiento->load(['cuenta.cliente', 'usuario']),
            'modo' => $request->boolean('imprimir') ? 'imprimir' : 'pantalla',
        ])->header('Cache-Control', 'private, no-store');
    }

    /** Saldo y crédito disponible de un cliente, para la caja. */
    public function saldo(Request $request)
    {
        $cfg = $this->config($request);
        $cliente = (int) $request->input('cliente_id');
        $cuenta = PosCuenta::where('cyber_id', $cfg->cyber_id)->where('cliente_id', $cliente)->first();

        return response()->json([
            'credito' => (bool) $cfg->credito_activo,
            'cuenta' => $cuenta ? [
                'activo' => $cuenta->activo, 'saldo' => (float) $cuenta->saldo, 'saldo_txt' => $cfg->dinero(abs((float) $cuenta->saldo)),
                'disponible' => $cuenta->disponible(), 'disponible_txt' => $cuenta->disponible() === null ? 'Sin límite' : $cfg->dinero($cuenta->disponible()),
            ] : null,
            'limite_nuevo' => $cfg->credito_limite === null ? null : (float) $cfg->credito_limite,
        ])->header('Cache-Control', 'private, no-store');
    }
}
