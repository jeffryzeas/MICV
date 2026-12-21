<?php

namespace App\Http\Controllers\Pos;

use App\Models\Actividad;
use App\Models\Pos\PosVenta;
use App\Services\Correo;
use App\Services\CvPdf;
use App\Services\Pos\Ventas;
use Illuminate\Http\Request;

class VentaController extends PosBase
{
    public function index(Request $request)
    {
        $c = $this->comunes($request);
        $request->validate(['q'=>'nullable|string|max:100','desde'=>'nullable|date_format:Y-m-d','hasta'=>'nullable|date_format:Y-m-d']);
        if(preg_match('/^PV([0-9]{10,19})$/D',strtoupper(trim((string)$request->input('q'))),$m)){
            $encontrada=PosVenta::where('cyber_id',$c['cyberPos']->id)->where('id',ltrim($m[1],'0')?:'0')->first();
            if($encontrada)return redirect()->route('pos.ventas.show',$encontrada);
        }
        [$q, $desde, $hasta] = $this->consulta($request, $c['cyberPos']->id);
        $totales = (clone $q)->where('estado', 'pagada')->selectRaw('COUNT(*) n, COALESCE(SUM(total),0) total, COALESCE(SUM(impuesto),0) impuesto')->first();
        return view('pos.ventas', $c + [
            'ventas' => $q->with('usuario', 'cliente', 'pagos')->latest('id')->paginate(30)->withQueryString(),
            'totales' => $totales, 'desde' => $desde, 'hasta' => $hasta,
        ]);
    }

    /** Lista de ventas con los mismos filtros, en Excel o PDF. */
    public function exportar(Request $request)
    {
        $c = $this->comunes($request);
        $formato = $request->validate(['formato' => 'required|in:excel,pdf', 'q' => 'nullable|string|max:100', 'desde' => 'nullable|date_format:Y-m-d', 'hasta' => 'nullable|date_format:Y-m-d'])['formato'];
        [$q, $desde, $hasta] = $this->consulta($request, $c['cyberPos']->id);
        $cfg = $c['cfg'];
        $ventas = $q->with('usuario', 'cliente', 'pagos')->oldest('id')->limit(5000)->get();
        $periodo = 'Del '.$desde->format('d/m/Y').' al '.$hasta->format('d/m/Y');
        $nombre = 'Ventas-'.$desde->format('Ymd').'-'.$hasta->format('Ymd');
        $pagadas = $ventas->where('estado', 'pagada');
        if ($formato === 'pdf') {
            return \App\Services\Exportar\Exportar::pdf($c['cyberPos'], 'pos.ventas-pdf', compact('ventas', 'cfg', 'periodo', 'pagadas'), $nombre, 'Ventas · '.$periodo);
        }
        $imp = $cfg->usaImpuesto() || (float) $pagadas->sum('impuesto') > 0;
        $cols = [['nombre' => 'Número', 'ancho' => 14], ['nombre' => 'Fecha', 'ancho' => 18], ['nombre' => 'Cliente', 'ancho' => 30], ['nombre' => 'Atendió', 'ancho' => 18],
            ['nombre' => 'Pago', 'ancho' => 18], ['nombre' => 'Estado', 'ancho' => 11]];
        if ($imp) $cols[] = ['nombre' => $cfg->impuesto_nombre, 'tipo' => 'decimal', 'total' => true, 'ancho' => 14];
        $cols[] = ['nombre' => 'Total', 'tipo' => 'decimal', 'total' => true, 'ancho' => 16];

        return \App\Services\Exportar\Exportar::excel($c['cyberPos'], 'Ventas', $periodo, [[
            'nombre' => 'Ventas', 'nota' => 'Los totales suman solo las ventas pagadas; las anuladas se listan en cero.',
            'columnas' => $cols,
            'filas' => $ventas->map(fn ($v) => array_values(array_filter([
                $v->numero, $v->created_at->format('d/m/Y H:i'), $v->nombreCliente(), $v->usuario?->name,
                $v->pagos->map(fn ($p) => $cfg->nombreMetodo($p->metodo))->unique()->implode(' + '), $v->estado === 'anulada' ? 'Anulada' : 'Pagada',
                $imp ? ($v->estado === 'pagada' ? (float) $v->impuesto : 0) : '__x', $v->estado === 'pagada' ? (float) $v->total : 0,
            ], fn ($x) => $x !== '__x')))->all(),
            'totales' => true,
        ]], $nombre);
    }

    private function consulta(Request $request, int $cyberId): array
    {
        $desde = $request->date('desde') ?? today();
        $hasta = $request->date('hasta') ?? today();
        $q = PosVenta::where('cyber_id', $cyberId)
            ->whereBetween('created_at', [$desde->copy()->startOfDay(), $hasta->copy()->endOfDay()])
            ->when($request->filled('estado'), fn ($q) => $q->where('estado', $request->input('estado')))
            ->when($request->filled('metodo'), fn ($q) => $q->whereHas('pagos', fn ($p) => $p->where('metodo', $request->input('metodo'))))
            ->when($request->filled('q'), function ($q) use ($request) {
                $t = trim($request->input('q'));
                $q->where(fn ($w) => $w->where('numero', 'like', "%$t%")->orWhere('cliente_nombre', 'like', "%$t%")
                    ->orWhereHas('cliente', fn ($cl) => $cl->where('primer_nombre', 'like', "%$t%")->orWhere('primer_apellido', 'like', "%$t%")));
            });

        return [$q, $desde, $hasta];
    }

    public function show(Request $request, PosVenta $venta)
    {
        $this->delCyber($request, $venta);
        return view('pos.venta', $this->comunes($request) + ['v' => $venta->load('items', 'pagos', 'usuario', 'cliente', 'anulo', 'caja', 'devoluciones')]);
    }

    /** Comprobante en HTML para la impresora de tiquetes (80 o 58 mm). ?imprimir=1 abre el diálogo de impresión. */
    public function tiquete(Request $request, PosVenta $venta)
    {
        $this->delCyber($request, $venta);
        return response($this->html($request,$venta,$request->boolean('imprimir')?'imprimir':'pantalla'))->header('Cache-Control','private, no-store');
    }

    /** Comprobante como imagen (para enviar por WhatsApp). */
    public function imagen(Request $request, PosVenta $venta)
    {
        $this->delCyber($request, $venta);
        $png = CvPdf::png($this->html($request, $venta, 'imagen'), '.tiq', 3);
        $modo = $request->boolean('descargar') ? 'attachment' : 'inline';
        return response($png, 200, ['Content-Type' => 'image/png', 'Content-Disposition' => $modo . '; filename="Comprobante_' . $venta->numero . '.png"', 'Cache-Control' => 'no-store']);
    }

    public function correo(Request $request, PosVenta $venta)
    {
        $this->delCyber($request, $venta);
        $d = $request->validate(['correo' => ['required', 'email', 'max:150']]);
        if (!Correo::configurado()) {
            return response()->json(['ok' => false, 'mensaje' => 'El correo del sistema todavía no está configurado.'], 422);
        }
        $cfg = $this->config($request);
        try {
            $png = CvPdf::png($this->html($request, $venta, 'imagen'), '.tiq', 3);
            Correo::enviar($d['correo'], 'Comprobante ' . $venta->numero . ' — ' . ($cfg->nombre_comercial ?: $venta->cyber->nombre), 'correos.aviso', [
                'nombre' => $venta->cliente?->primer_nombre ?: 'cliente',
                'parrafos' => [
                    'Gracias por su compra en ' . ($cfg->nombre_comercial ?: $venta->cyber->nombre) . '.',
                    'Comprobante ' . $venta->numero . ' del ' . $venta->created_at->format('d/m/Y H:i') . ' por ' . $cfg->dinero($venta->total) . '. Va adjunto como imagen.',
                ],
            ], null, [[$png, 'Comprobante_' . $venta->numero . '.png', 'image/png']]);
        } catch (\Throwable $e) {
            report($e);
            return response()->json(['ok' => false, 'mensaje' => $e->getMessage()], 500);
        }
        Actividad::registrar('pos_correo', $venta->numero);
        return response()->json(['ok' => true, 'mensaje' => 'Comprobante enviado a ' . $d['correo'] . '.']);
    }

    public function anular(Request $request, PosVenta $venta)
    {
        $this->delCyber($request, $venta);
        $d = $request->validate(['motivo' => ['required', 'string', 'min:3', 'max:200']], [], ['motivo' => 'motivo']);
        if ($venta->estado === 'anulada') {
            return back()->withErrors(['motivo' => 'Esta venta ya estaba anulada.']);
        }
        // Con la caja ya cerrada el arqueo quedó hecho: solo el administrador puede anular.
        if ($venta->caja && $venta->caja->estado === 'cerrada' && !$request->user()->esAdmin()) {
            return back()->withErrors(['motivo' => 'La caja de esta venta ya se cerró. Solo el administrador puede anularla.']);
        }
        Ventas::anular($venta, $request->user(), $d['motivo']);
        return back()->with('mensaje', 'Venta anulada. El inventario se devolvió.');
    }

    public function factura(Request $request,PosVenta $venta)
    {
        $this->delCyber($request,$venta);
        return response(app(\App\Services\Pos\Comprobantes::class)->html($venta,$this->config($request),$request->boolean('imprimir')?'imprimir':'pantalla','a4'))->header('Cache-Control','private, no-store');
    }
    public function pdf(Request $request,PosVenta $venta,\App\Services\Pos\DocumentoPdf $pdf)
    {
        $this->delCyber($request,$venta);$d=$request->validate(['formato'=>'nullable|in:voucher,a4']);$formato=$d['formato']??'voucher';$cfg=$this->config($request);
        $html=app(\App\Services\Pos\Comprobantes::class)->html($venta,$cfg,'pdf',$formato);$bin=$pdf->generar($html,$formato,(int)$cfg->ancho_tiquete);
        $nombre=($formato==='a4'?'Factura_A4_':'Voucher_').\App\Services\Pos\Comprobantes::referencia($venta).'.pdf';
        return response($bin,200,['Content-Type'=>'application/pdf','Content-Disposition'=>'attachment; filename="'.$nombre.'"','Cache-Control'=>'private, no-store']);
    }
    protected function html(Request $request,PosVenta $venta,string $modo):string
    {
        return app(\App\Services\Pos\Comprobantes::class)->html($venta,$this->config($request),$modo);
    }
}
