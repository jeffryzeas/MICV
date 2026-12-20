<?php

namespace App\Http\Controllers\Reciclaje;

use App\Http\Controllers\Controller;

use App\Models\Reciclaje\Pintura;
use App\Models\Reciclaje\PinturaEntrada;
use App\Models\Reciclaje\PinturaGasto;
use App\Models\Reciclaje\Personal;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class PinturaController extends Controller
{
    public function index(Request $request)
    {
        $pinturas = Pintura::query()
            ->when($request->q, function ($q) use ($request) {
                $buscar = '%' . $request->q . '%';
                $q->where(fn ($w) => $w->where('nombre', 'like', $buscar)->orWhere('codigo', 'like', $buscar)->orWhere('color', 'like', $buscar));
            })
            ->orderByDesc('id')->paginate(15)->withQueryString();
        return view('reciclaje.pinturas.index', compact('pinturas'));
    }

    public function create()
    {
        $pintura = new Pintura(['cubetas_total' => 0, 'alerta_minima' => 1]);
        $existentes = Pintura::orderBy('nombre')->get();
        return view('reciclaje.pinturas.create', compact('pintura', 'existentes'));
    }

    public function store(Request $request)
    {
        $data = $this->validar($request);

        // La pintura se registra UNA sola vez. Si ya existe, las cubetas nuevas
        // se agregan como "Entrada" dentro de esa misma pintura.
        $duplicada = $this->buscarDuplicada($data);
        if ($duplicada) {
            return redirect()->route('reciclaje.pinturas.show', [$duplicada, 'tab' => 'entrada'])
                ->with('error', 'La pintura "' . $duplicada->nombre . '" ya existe. No se crea otra: registre las cubetas nuevas aquí, en la pestaña Entrada.');
        }

        // Pintura es un catálogo permanente de inventario: no se finaliza.
        $data['estado'] = 'activo';

        $pintura = DB::transaction(function () use ($data) {
            $pintura = Pintura::create($data);
            if ((float) $data['cubetas_total'] > 0) {
                $pintura->entradas()->create([
                    'fecha' => now()->toDateString(),
                    'cubetas' => $data['cubetas_total'],
                    'descripcion' => 'Inventario inicial',
                ]);
            }
            return $pintura;
        });

        return redirect()->route('reciclaje.pinturas.show', $pintura)->with('ok', 'Pintura registrada. La cantidad inicial quedó guardada en el historial.');
    }

    public function show(Pintura $pintura, Request $request)
    {
        [$desde, $hasta] = $this->rangoHistorial($request);
        $request->validate(['tipo_historial' => 'nullable|in:todos,entrada,gasto']);
        $tipoHistorial = $request->input('tipo_historial', 'todos');

        $baseEntradas = $pintura->entradas()->reorder()->whereBetween('fecha', [$desde, $hasta]);
        $baseGastos = $pintura->gastos()->reorder()->whereBetween('fecha', [$desde, $hasta]);

        $totalEntradasPeriodo = (float) (clone $baseEntradas)->sum('cubetas');
        $totalGastosPeriodo = (float) (clone $baseGastos)->sum('cubetas');
        $totalPintadosPeriodo = (int) (clone $baseGastos)->sum('estanones_pintados');

        $entradasHistorial = $tipoHistorial !== 'gasto'
            ? $baseEntradas->orderByDesc('fecha')->orderByDesc('id')->paginate(15, ['*'], 'pagina_entradas')->withQueryString()
            : null;
        $gastosHistorial = $tipoHistorial !== 'entrada'
            ? $baseGastos->orderByDesc('fecha')->orderByDesc('id')->paginate(15, ['*'], 'pagina_gastos')->withQueryString()
            : null;

        $personal = Personal::where('activo', true)->orderBy('nombre')->get();
        return view('reciclaje.pinturas.show', compact(
            'pintura', 'personal', 'desde', 'hasta', 'tipoHistorial',
            'entradasHistorial', 'gastosHistorial', 'totalEntradasPeriodo', 'totalGastosPeriodo', 'totalPintadosPeriodo'
        ));
    }

    public function edit(Pintura $pintura)
    {
        return view('reciclaje.pinturas.edit', compact('pintura'));
    }

    public function update(Request $request, Pintura $pintura)
    {
        $data = $this->validar($request);
        $duplicada = $this->buscarDuplicada($data, $pintura->id);
        if ($duplicada) {
            throw ValidationException::withMessages([
                'nombre' => 'Ya existe otra pintura con ese nombre o código (' . $duplicada->nombre . ').',
            ]);
        }
        // El total no se modifica desde Editar: toda variación de inventario debe dejar una entrada registrada.
        unset($data['cubetas_total']);
        $data['estado'] = 'activo';

        DB::transaction(function () use ($pintura, $data) {
            $actual = Pintura::whereKey($pintura->id)->lockForUpdate()->firstOrFail();
            $actual->update($data);
        });

        return redirect()->route('reciclaje.pinturas.show', $pintura)->with('ok', 'Pintura actualizada. El inventario solo cambia mediante entradas y gastos.');
    }

    public function destroy(Pintura $pintura)
    {
        // Una pintura registrada es permanente: no se elimina ni se finaliza.
        // Los errores se corrigen editando sus entradas o gastos en el historial.
        return redirect()->route('reciclaje.pinturas.show', $pintura)
            ->with('error', 'Una pintura registrada no se puede eliminar. Si hubo un error, corrija sus entradas o gastos en el Historial.');
    }

    public function agregarEntrada(Request $request, Pintura $pintura)
    {
        $data = $request->validate([
            'fecha'       => 'required|date',
            'cubetas'     => 'required|numeric|gt:0',
            'descripcion' => 'nullable|string|max:255',
            'responsable' => 'nullable|string|max:255',
        ]);

        DB::transaction(function () use ($pintura, $data) {
            $actual = Pintura::whereKey($pintura->id)->lockForUpdate()->firstOrFail();
            $actual->entradas()->create($data);
            $actual->cubetas_total = round((float) $actual->cubetas_total + (float) $data['cubetas'], 2);
            $actual->estado = 'activo';
            $actual->save();
        });

        return back()->with('ok', 'Entrada registrada.');
    }

    public function gasto(Request $request, Pintura $pintura)
    {
        $data = $this->validarGasto($request);

        DB::transaction(function () use ($pintura, $data) {
            $actual = Pintura::whereKey($pintura->id)->lockForUpdate()->firstOrFail();
            $disponible = $actual->disponible();
            if ((float) $data['cubetas'] > $disponible + 0.001) {
                throw ValidationException::withMessages([
                    'cubetas' => 'No hay suficientes cubetas. Disponible: ' . $this->numero($disponible) . ' cub.',
                ]);
            }
            $actual->gastos()->create($this->calcularGalones($data));
        });

        return back()->with('ok', 'Gasto registrado. Galones calculados automáticamente.');
    }

    /** Corregir un gasto desde el historial. */
    public function actualizarGasto(Request $request, Pintura $pintura, PinturaGasto $gasto)
    {
        abort_unless((int) $gasto->pintura_id === (int) $pintura->id, 404);
        $data = $this->validarGasto($request);

        DB::transaction(function () use ($pintura, $gasto, $data) {
            $actual = Pintura::whereKey($pintura->id)->lockForUpdate()->firstOrFail();
            $registro = PinturaGasto::whereKey($gasto->id)->lockForUpdate()->firstOrFail();
            $disponible = $actual->disponible() + (float) $registro->cubetas;
            if ((float) $data['cubetas'] > $disponible + 0.001) {
                throw ValidationException::withMessages([
                    'cubetas' => 'No hay suficientes cubetas para ese cambio. Máximo para este gasto: ' . $this->numero($disponible) . ' cub.',
                ]);
            }
            $registro->update($this->calcularGalones($data));
        });

        return redirect()->to($this->volver($request, $pintura))->with('ok', 'Gasto corregido.');
    }

    public function borrarGasto(Request $request, Pintura $pintura, PinturaGasto $gasto)
    {
        abort_unless(\App\Support\Reciclaje::esJefe(), 403, 'Solo el administrador puede eliminar.');
        abort_unless((int) $gasto->pintura_id === (int) $pintura->id, 404);
        $gasto->delete();
        return redirect()->to($this->volver($request, $pintura))->with('ok', 'Gasto eliminado. El disponible se recalculó.');
    }

    /** Corregir una entrada: el total acumulado se ajusta por la diferencia. */
    public function actualizarEntrada(Request $request, Pintura $pintura, PinturaEntrada $entrada)
    {
        abort_unless((int) $entrada->pintura_id === (int) $pintura->id, 404);
        $data = $request->validate([
            'fecha'       => 'required|date',
            'cubetas'     => 'required|numeric|gt:0',
            'descripcion' => 'nullable|string|max:255',
            'responsable' => 'nullable|string|max:255',
        ]);

        DB::transaction(function () use ($pintura, $entrada, $data) {
            $actual = Pintura::whereKey($pintura->id)->lockForUpdate()->firstOrFail();
            $registro = PinturaEntrada::whereKey($entrada->id)->lockForUpdate()->firstOrFail();

            $nuevoTotal = round((float) $actual->cubetas_total - (float) $registro->cubetas + (float) $data['cubetas'], 2);
            $gastado = $actual->gastado();
            if ($nuevoTotal + 0.001 < $gastado) {
                throw ValidationException::withMessages([
                    'cubetas' => 'Con ese cambio el inventario quedaría negativo: ya se gastaron ' . $this->numero($gastado) . ' cub. Corrija primero los gastos.',
                ]);
            }

            $registro->update($data);
            $actual->cubetas_total = $nuevoTotal;
            $actual->save();
        });

        return redirect()->to($this->volver($request, $pintura))->with('ok', 'Entrada corregida. El total acumulado se ajustó.');
    }

    public function borrarEntrada(Request $request, Pintura $pintura, PinturaEntrada $entrada)
    {
        abort_unless(\App\Support\Reciclaje::esJefe(), 403, 'Solo el administrador puede eliminar.');
        abort_unless((int) $entrada->pintura_id === (int) $pintura->id, 404);

        DB::transaction(function () use ($pintura, $entrada) {
            $actual = Pintura::whereKey($pintura->id)->lockForUpdate()->firstOrFail();
            $registro = PinturaEntrada::whereKey($entrada->id)->lockForUpdate()->firstOrFail();

            $nuevoTotal = round((float) $actual->cubetas_total - (float) $registro->cubetas, 2);
            $gastado = $actual->gastado();
            if ($nuevoTotal + 0.001 < $gastado) {
                throw ValidationException::withMessages([
                    'cubetas' => 'No se puede eliminar esta entrada: el inventario quedaría negativo (ya se gastaron ' . $this->numero($gastado) . ' cub).',
                ]);
            }

            $registro->delete();
            $actual->cubetas_total = max(0, $nuevoTotal);
            $actual->save();
        });

        return redirect()->to($this->volver($request, $pintura))->with('ok', 'Entrada eliminada. El total acumulado se ajustó.');
    }

    /** Informe PDF del historial filtrado (entradas, gastos o ambos). */
    public function pdf(Pintura $pintura, Request $request)
    {
        [$desde, $hasta] = $this->rangoHistorial($request);
        $request->validate(['tipo_historial' => 'nullable|in:todos,entrada,gasto']);
        $tipoHistorial = $request->input('tipo_historial', 'todos');

        $entradas = $tipoHistorial !== 'gasto'
            ? $pintura->entradas()->reorder()->whereBetween('fecha', [$desde, $hasta])->orderBy('fecha')->orderBy('id')->get()
            : collect();
        $gastos = $tipoHistorial !== 'entrada'
            ? $pintura->gastos()->reorder()->whereBetween('fecha', [$desde, $hasta])->orderBy('fecha')->orderBy('id')->get()
            : collect();

        // PDF con Chromium (antes mPDF)
        $html = \App\Services\Reciclaje\Pdf::documento(view('reciclaje.pdf.informe_pintura', compact('pintura', 'entradas', 'gastos', 'desde', 'hasta', 'tipoHistorial'))->render(), '', 'Informe');
        $nombre = 'historial-pintura-' . $pintura->id . '-' . $desde . '-a-' . $hasta . '.pdf';
        return app(\App\Services\Reciclaje\Pdf::class)->respuesta($html, $nombre, ['formato' => 'a4', 'orientacion' => 'portrait', 'margen' => ['top' => '14mm', 'right' => '12mm', 'bottom' => '14mm', 'left' => '12mm'], 'pie' => null]);
    }

    private function validar(Request $request): array
    {
        return $request->validate([
            'codigo'        => 'nullable|string|max:50',
            'nombre'        => 'required|string|max:255',
            'color'         => 'nullable|string|max:255',
            'cubetas_total' => 'required|numeric|min:0',
            'alerta_minima' => 'required|numeric|min:0',
        ]);
    }

    private function validarGasto(Request $request): array
    {
        return $request->validate([
            'fecha'              => 'required|date',
            'cubetas'            => 'required|numeric|gt:0',
            'estanones_pintados' => 'nullable|integer|min:0',
            'color'              => 'nullable|string|max:255',
            'responsable'        => 'nullable|string|max:255',
            'nota'               => 'nullable|string|max:255',
        ]);
    }

    private function calcularGalones(array $data): array
    {
        $data['galones_pintura'] = round((float) $data['cubetas'] * PinturaGasto::GAL_PINTURA_POR_CUBETA, 2);
        $data['galones_thinner'] = round((float) $data['cubetas'] * PinturaGasto::GAL_THINNER_POR_CUBETA, 2);
        return $data;
    }

    /** Busca una pintura ya registrada con el mismo nombre o el mismo código. */
    private function buscarDuplicada(array $data, ?int $excepto = null): ?Pintura
    {
        $nombre = mb_strtolower(trim((string) ($data['nombre'] ?? '')));
        $codigo = mb_strtolower(trim((string) ($data['codigo'] ?? '')));

        return Pintura::query()
            ->when($excepto, fn ($q) => $q->where('id', '<>', $excepto))
            ->where(function ($w) use ($nombre, $codigo) {
                $w->whereRaw('LOWER(TRIM(nombre)) = ?', [$nombre]);
                if ($codigo !== '') {
                    $w->orWhereRaw('LOWER(TRIM(codigo)) = ?', [$codigo]);
                }
            })
            ->first();
    }

    private function volver(Request $request, Pintura $pintura): string
    {
        $url = (string) $request->input('volver', '');
        return ($url !== '' && str_starts_with($url, url('/'))) ? $url : route('reciclaje.pinturas.show', [$pintura, 'tab' => 'historial']);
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
