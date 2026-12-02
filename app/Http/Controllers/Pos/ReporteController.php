<?php

namespace App\Http\Controllers\Pos;

use App\Models\Pos\PosProducto;
use App\Models\Pos\PosVenta;
use App\Models\Pos\PosVentaItem;
use App\Models\Pos\PosVentaPago;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

/** Reportes: ventas, ganancia, métodos de pago, productos más vendidos, inventario. */
class ReporteController extends PosBase
{
    public function index(Request $request)
    {
        $c = $this->comunes($request);
        [$desde, $hasta] = $this->rango($request);
        $id = $c['cyberPos']->id;
        $ventas = PosVenta::where('cyber_id', $id)->where('estado', 'pagada')->whereBetween('created_at', [$desde, $hasta]);
        $ids = (clone $ventas)->pluck('id');

        $tot = (clone $ventas)->selectRaw('COUNT(*) n, COALESCE(SUM(total),0) total, COALESCE(SUM(impuesto),0) impuesto, COALESCE(SUM(descuento),0) descuento, COALESCE(SUM(costo_total),0) costo, COALESCE(SUM(cambio),0) cambio')->first();
        $porMetodo = PosVentaPago::whereIn('venta_id', $ids)->selectRaw('metodo, SUM(monto) total')->groupBy('metodo')->pluck('total', 'metodo')->map(fn ($v) => (float) $v)->all();
        if (isset($porMetodo['efectivo'])) {
            $porMetodo['efectivo'] -= (float) $tot->cambio;
        }

        // Agregación en la base: no carga cada venta del período en memoria.
        $diario=(clone $ventas)->selectRaw('SUBSTR(created_at,1,10) dia, COUNT(*) cantidad, SUM(total) total, SUM(impuesto) impuesto, SUM(costo_total) costo')->groupByRaw('SUBSTR(created_at,1,10)')->orderBy('dia')->get();
        $porDia=$diario->pluck('total','dia')->all();
        $dias = [];
        for ($d = $desde->copy(); $d <= $hasta && count($dias) < 62; $d->addDay()) {
            $dias[$d->format('Y-m-d')] = $porDia[$d->format('Y-m-d')] ?? 0;
        }

        $top = PosVentaItem::whereIn('venta_id', $ids)->selectRaw('descripcion, SUM(cantidad) cant, SUM(total) total, SUM(costo) costo, SUM(impuesto) impuesto, SUM(total-impuesto-costo) ganancia')
            ->groupBy('producto_id','descripcion')->orderByDesc('total')->limit(15)->get();
        $porUsuario = (clone $ventas)->selectRaw('user_id, COUNT(*) n, SUM(total) total')->groupBy('user_id')->with('usuario:id,name')->get();

        $base = (float) $tot->total - (float) $tot->impuesto;
        return view('pos.reportes', $c + [
            'desde' => $desde, 'hasta' => $hasta, 'tot' => $tot, 'porMetodo' => $porMetodo, 'dias' => $dias, 'top' => $top, 'porUsuario' => $porUsuario,
            'ganancia' => $base - (float) $tot->costo, 'base' => $base,
            'horas' => $this->horas($ventas), 'diario'=>$diario,
            'anuladas' => PosVenta::where('cyber_id', $id)->where('estado', 'anulada')->whereBetween('created_at', [$desde, $hasta])->count(),
            'bajos' => PosProducto::where('cyber_id', $id)->where('activo', true)->where('controla_stock', true)->whereColumn('stock', '<=', 'stock_minimo')->orderBy('stock')->limit(15)->get(),
        ]);
    }

    public function exportar(Request $request)
    {
        $request->validate(['formato'=>'required|in:pdf,excel']);
        return $request->input('formato')==='pdf' ? $this->pdf($request) : $this->excel($request);
    }

    public function pdf(Request $request)
    {
        $datos = $this->index($request)->getData();
        $datos['papel']='A4';
        $datos['orientacion'] = \App\Support\Exportacion::orientacion($request, 3);
        $datos["logo"] = \App\Support\Archivos::dataUri($datos["cyberPos"]->logo);
        $html = view("exports.ventas", $datos)->render();
        return response(app(\App\Services\Pos\DocumentoPdf::class)->generar($html,'a4',80,$datos['orientacion']), 200, ["Content-Type" => "application/pdf", "Content-Disposition" => 'attachment; filename="Reporte_ventas.pdf"', "Cache-Control" => "private, no-store"]);
    }

    public function inventarioPdf(Request $request,\App\Services\Pos\DocumentoPdf $pdf)
    {
        $d=$request->validate(['bajos'=>'nullable|boolean']);$c=$this->comunes($request);
        $q=PosProducto::where('cyber_id',$c['cyberPos']->id)->where('activo',true)->where('controla_stock',true)->when($request->boolean('bajos'),fn($q)=>$q->whereColumn('stock','<=','stock_minimo'));
        abort_if((clone $q)->count()>5000,422,'El inventario supera 5000 productos. Utilice el Excel o el filtro de existencias bajas.');
        $productos=$q->with('categoria')->orderBy('nombre')->get();$datos=$c+['productos'=>$productos,'bajos'=>$request->boolean('bajos'),'valorCosto'=>$productos->sum(fn($p)=>round((float)$p->stock*(float)$p->costo,2)),'valorVenta'=>$productos->sum(fn($p)=>round((float)$p->stock*(float)$p->precio,2)),'logo'=>\App\Support\Archivos::dataUri($c['cyberPos']->logo),'papel'=>'A4','orientacion'=>'landscape'];
        $bin=$pdf->generar(view('exports.pos-inventario',$datos)->render(),'a4',80,'landscape');
        return response($bin,200,['Content-Type'=>'application/pdf','Content-Disposition'=>'attachment; filename="Inventario_POS.pdf"','Cache-Control'=>'private, no-store']);
    }

    /** Excel con resumen, ventas, pagos, inventario y compras. */
    public function excel(Request $request)
    {
        $cfg=$this->config($request); [$desde,$hasta]=$this->rango($request);
        $consulta = PosVenta::where('cyber_id', $cfg->cyber_id)->whereBetween('created_at', [$desde, $hasta]);
        $ventas=(clone $consulta)->with('pagos','usuario','cliente')->orderBy('id')->get();
        $datos=[
            'orientacion'=>\App\Support\Exportacion::orientacion($request,8),
            'negocio'=>$cfg->nombre_comercial ?: $cfg->cyber->nombre, 'moneda'=>$cfg->moneda, 'simbolo'=>$cfg->simbolo,
            'periodo'=>$desde->format('d/m/Y').' al '.$hasta->format('d/m/Y'), 'generado'=>now()->format('d/m/Y H:i'),
            'horas'=>$this->horas($consulta->where('estado', 'pagada')),
            'ventas'=>$ventas->map(fn($v)=>[
                'numero'=>$v->numero,'fecha'=>$v->created_at->format('Y-m-d\TH:i:s'),'cliente'=>$v->nombreCliente(),'cajero'=>$v->usuario?->name??'',
                'subtotal'=>(float)$v->subtotal,'descuento'=>(float)$v->descuento,'impuesto'=>(float)$v->impuesto,'total'=>(float)$v->total,'costo'=>(float)$v->costo_total,'cambio'=>(float)$v->cambio,
                'estado'=>$v->estado,'motivo'=>$v->motivo_anulacion,'pagos'=>$v->pagos->map(fn($p)=>['clave'=>$p->metodo,'metodo'=>$cfg->nombreMetodo($p->metodo),'monto'=>(float)$p->monto,'referencia'=>$p->referencia])->all(),
            ])->all(),
            'inventario'=>PosProducto::where('cyber_id',$cfg->cyber_id)->where('controla_stock',true)->with('categoria')->orderBy('nombre')->get()->map(fn($p)=>[
                'codigo'=>$p->codigo,'nombre'=>$p->nombre,'categoria'=>$p->categoria?->nombre,'stock'=>(float)$p->stock,'unidad'=>$p->unidad,'minimo'=>(float)$p->stock_minimo,'costo'=>(float)$p->costo,'precio'=>(float)$p->precio,'activo'=>(bool)$p->activo,
            ])->all(),
            'compras'=>\App\Models\Pos\PosCompra::where('cyber_id',$cfg->cyber_id)->whereBetween('fecha',[$desde->toDateString(),$hasta->toDateString()])->with('proveedor','usuario')->orderBy('fecha')->get()->map(fn($c)=>[
                'id'=>$c->id,'fecha'=>$c->fecha->format('Y-m-d').'T00:00:00','factura'=>$c->numero_factura,'proveedor'=>$c->proveedor?->nombre,'usuario'=>$c->usuario?->name,'total'=>(float)$c->total,'estado'=>$c->estado,
            ])->all(),
        ];
        $dir=storage_path('app/tmp-excel'); if(!is_dir($dir)) mkdir($dir,0775,true);
        $salida=$dir.'/'.\Illuminate\Support\Str::random(24).'.xlsx';
        try {
            \App\Services\Nodo::correr(resource_path('reports/pos-excel.cjs'),[$salida],120,json_encode($datos,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR));
            $bin=file_get_contents($salida);
        } finally { @unlink($salida); }
        return response($bin,200,['Content-Type'=>'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet','Content-Disposition'=>'attachment; filename="Reporte_POS_'.$desde->format('Ymd').'_'.$hasta->format('Ymd').'.xlsx"','Cache-Control'=>'no-store']);
    }

    /** Detalle de ventas en CSV (abre en Excel). */
    public function csv(Request $request)
    {
        return $this->excel($request);
    }

    private function horas(\Illuminate\Database\Eloquent\Builder $ventas): array
    {
        return (clone $ventas)->selectRaw('SUBSTR(created_at, 12, 2) hora, COUNT(*) cantidad, SUM(total) total')
            ->groupByRaw('SUBSTR(created_at, 12, 2)')->orderByDesc('cantidad')->orderBy('hora')
            ->get()->map(fn ($fila) => [
                'franja' => sprintf('%02d:00–%02d:59', (int) $fila->hora, (int) $fila->hora),
                'cantidad' => (int) $fila->cantidad,
                'total' => round((float) $fila->total, 2),
            ])->all();
    }

    /** @return array{0: Carbon, 1: Carbon} */
    protected function rango(Request $request): array
    {
        $request->validate(['periodo' => 'nullable|in:hoy,ayer,semana,mes,mes_pasado,rango', 'desde' => 'nullable|date_format:Y-m-d', 'hasta' => 'nullable|date_format:Y-m-d']);
        $periodo = $request->input('periodo', 'mes');
        [$d, $h] = match ($periodo) {
            'hoy' => [today(), today()],
            'ayer' => [today()->subDay(), today()->subDay()],
            'semana' => [today()->startOfWeek(), today()],
            'mes_pasado' => [today()->subMonthNoOverflow()->startOfMonth(), today()->subMonthNoOverflow()->endOfMonth()],
            'rango' => [$request->date('desde') ?? today()->startOfMonth(), $request->date('hasta') ?? today()],
            default => [today()->startOfMonth(), today()],
        };
        if ($h < $d) {
            [$d, $h] = [$h, $d];
        }
        return [$d->copy()->startOfDay(), $h->copy()->endOfDay()];
    }
}
