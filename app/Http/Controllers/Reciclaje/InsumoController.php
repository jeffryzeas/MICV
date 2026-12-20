<?php

namespace App\Http\Controllers\Reciclaje;

use App\Http\Controllers\Controller;

use App\Models\Reciclaje\Insumo;
use App\Models\Reciclaje\InsumoMovimiento;
use App\Models\Reciclaje\Personal;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class InsumoController extends Controller
{
    public function index(Request $request)
    {
        $insumos = Insumo::query()
            ->when($request->categoria, fn ($q) => $q->where('categoria', $request->categoria))
            ->when($request->q, function ($q) use ($request) {
                $buscar = '%' . $request->q . '%';
                $q->where(fn ($w) => $w->where('nombre', 'like', $buscar)->orWhere('codigo', 'like', $buscar));
            })
            ->orderBy('categoria')->orderBy('nombre')->paginate(20)->withQueryString();
        return view('reciclaje.insumos.index', compact('insumos'));
    }

    public function create()
    {
        return view('reciclaje.insumos.create', ['insumo' => new Insumo(['categoria' => 'otro', 'unidad' => 'unidad'])]);
    }

    public function store(Request $request)
    {
        $data = $this->validar($request);
        $request->validate(['cantidad_inicial' => 'nullable|numeric|min:0']);
        $inicial = (float) ($request->input('cantidad_inicial', 0));

        $insumo = DB::transaction(function () use ($data, $inicial) {
            $insumo = Insumo::create($data);
            if ($inicial > 0) {
                $insumo->movimientos()->create(['fecha' => now(), 'tipo' => 'entrada', 'cantidad' => $inicial, 'nota' => 'Entrada inicial']);
            }
            return $insumo;
        });

        return redirect()->route('reciclaje.insumos.show', $insumo)->with('ok', 'Insumo registrado.');
    }

    public function show(Insumo $insumo, Request $request)
    {
        [$desde, $hasta] = $this->rangoHistorial($request);
        $request->validate(['tipo_historial' => 'nullable|in:todos,entrada,salida']);
        $tipoHistorial = $request->input('tipo_historial', 'todos');

        $base = $insumo->movimientos()->reorder()->whereBetween('fecha', [$desde, $hasta])
            ->when($tipoHistorial !== 'todos', fn ($q) => $q->where('tipo', $tipoHistorial));

        $entradasPeriodo = (float) (clone $base)->where('tipo', 'entrada')->sum('cantidad');
        $salidasPeriodo = (float) (clone $base)->where('tipo', 'salida')->sum('cantidad');
        $movimientos = $base->orderByDesc('fecha')->orderByDesc('id')->paginate(20)->withQueryString();

        $personal = Personal::where('activo', true)->orderBy('nombre')->get();
        return view('reciclaje.insumos.show', compact('insumo', 'personal', 'movimientos', 'desde', 'hasta', 'tipoHistorial', 'entradasPeriodo', 'salidasPeriodo'));
    }

    public function edit(Insumo $insumo)
    {
        return view('reciclaje.insumos.edit', compact('insumo'));
    }

    public function update(Request $request, Insumo $insumo)
    {
        $insumo->update($this->validar($request));
        return redirect()->route('reciclaje.insumos.show', $insumo)->with('ok', 'Insumo actualizado.');
    }

    public function destroy(Insumo $insumo)
    {
        abort_unless(\App\Support\Reciclaje::esJefe(), 403, 'Solo el administrador puede eliminar.');
        $insumo->delete();
        return redirect()->route('reciclaje.insumos.index')->with('ok', 'Insumo eliminado.');
    }

    public function movimiento(Request $request, Insumo $insumo)
    {
        $data = $request->validate([
            'fecha'       => 'required|date',
            'tipo'        => 'required|in:entrada,salida',
            'cantidad'    => 'required|numeric|gt:0',
            'responsable' => 'nullable|string|max:255',
            'nota'        => 'nullable|string|max:255',
        ]);

        DB::transaction(function () use ($insumo, $data) {
            $actual = Insumo::whereKey($insumo->id)->lockForUpdate()->firstOrFail();
            if ($data['tipo'] === 'salida') {
                $stock = $actual->stock();
                if ((float) $data['cantidad'] > $stock + 0.001) {
                    throw ValidationException::withMessages([
                        'cantidad' => 'No hay suficiente stock. Disponible: ' . $this->numero($stock) . ' ' . $actual->unidad . '.',
                    ]);
                }
            }
            $actual->movimientos()->create($data);
        });

        return back()->with('ok', 'Movimiento registrado.');
    }

    public function borrarMovimiento(Insumo $insumo, InsumoMovimiento $movimiento)
    {
        abort_unless(\App\Support\Reciclaje::esJefe(), 403, 'Solo el administrador puede eliminar.');
        abort_unless((int) $movimiento->insumo_id === (int) $insumo->id, 404);

        DB::transaction(function () use ($insumo, $movimiento) {
            $actual = Insumo::whereKey($insumo->id)->lockForUpdate()->firstOrFail();
            $mov = InsumoMovimiento::whereKey($movimiento->id)->lockForUpdate()->firstOrFail();

            if ($mov->tipo === 'entrada') {
                $stockResultante = $actual->stock() - (float) $mov->cantidad;
                if ($stockResultante < -0.001) {
                    throw ValidationException::withMessages([
                        'movimiento' => 'No se puede eliminar esta entrada porque dejaría el stock negativo. Stock actual: ' . $this->numero($actual->stock()) . ' ' . $actual->unidad . '.',
                    ]);
                }
            }
            $mov->delete();
        });

        return back()->with('ok', 'Movimiento eliminado.');
    }

    /** Informe PDF del historial filtrado (mPDF). */
    public function pdf(Insumo $insumo, Request $request)
    {
        [$desde, $hasta] = $this->rangoHistorial($request);
        $request->validate(['tipo_historial' => 'nullable|in:todos,entrada,salida']);
        $tipoHistorial = $request->input('tipo_historial', 'todos');

        $movimientos = $insumo->movimientos()->reorder()->whereBetween('fecha', [$desde, $hasta])
            ->when($tipoHistorial !== 'todos', fn ($q) => $q->where('tipo', $tipoHistorial))
            ->orderBy('fecha')->orderBy('id')->get();

        // PDF con Chromium (antes mPDF)
        $html = \App\Services\Reciclaje\Pdf::documento(view('reciclaje.pdf.informe_insumo', compact('insumo', 'movimientos', 'desde', 'hasta', 'tipoHistorial'))->render(), '', 'Informe');
        $nombre = 'historial-insumo-' . $insumo->id . '-' . $desde . '-a-' . $hasta . '.pdf';
        return app(\App\Services\Reciclaje\Pdf::class)->respuesta($html, $nombre, ['formato' => 'a4', 'orientacion' => 'portrait', 'margen' => ['top' => '14mm', 'right' => '12mm', 'bottom' => '14mm', 'left' => '12mm'], 'pie' => null]);
    }

    private function validar(Request $request): array
    {
        return $request->validate([
            'codigo'        => 'nullable|string|max:50',
            'nombre'        => 'required|string|max:255',
            'categoria'     => 'required|in:trapos,fibra,alambrina,esponja,otro',
            'unidad'        => 'required|string|max:20',
            'alerta_minima' => 'required|numeric|min:0',
        ]);
    }

    private function rangoHistorial(Request $request): array
    {
        $request->validate([
            'mes'   => 'nullable|date_format:Y-m',
            'desde' => 'nullable|date',
            'hasta' => 'nullable|date',
        ]);

        if ($request->filled('mes') && ! $request->filled('desde') && ! $request->filled('hasta')) {
            $mes = Carbon::createFromFormat('Y-m', $request->mes);
            return [$mes->copy()->startOfMonth()->toDateString(), $mes->copy()->endOfMonth()->toDateString()];
        }

        $desde = $request->filled('desde') ? Carbon::parse($request->desde)->toDateString() : now()->startOfMonth()->toDateString();
        $hasta = $request->filled('hasta') ? Carbon::parse($request->hasta)->toDateString() : now()->endOfMonth()->toDateString();
        if ($desde > $hasta) {
            throw ValidationException::withMessages(['hasta' => 'La fecha final debe ser igual o posterior a la fecha inicial.']);
        }
        return [$desde, $hasta];
    }

    private function numero(float $valor): string
    {
        return rtrim(rtrim(number_format($valor, 2, '.', ''), '0'), '.');
    }
}
