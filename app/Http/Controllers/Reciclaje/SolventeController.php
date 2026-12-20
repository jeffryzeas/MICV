<?php

namespace App\Http\Controllers\Reciclaje;

use App\Http\Controllers\Controller;

use App\Models\Reciclaje\Solvente;
use App\Models\Reciclaje\SolventeConsumo;
use App\Models\Reciclaje\Personal;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class SolventeController extends Controller
{
    public function index(Request $request)
    {
        $request->validate([
            'estado'      => 'nullable|in:activo,finalizado,todos',
            'tipo'        => 'nullable|in:thinner,varsol',
            'fecha_desde' => 'nullable|date',
            'fecha_hasta' => 'nullable|date',
        ]);

        $estado = $request->input('estado') ?: 'activo';
        $desde = $request->input('fecha_desde');
        $hasta = $request->input('fecha_hasta');
        $this->validarOrdenFechas($desde, $hasta, 'fecha_desde', 'fecha_hasta');

        $solventes = Solvente::query()
            ->when($request->tipo, fn ($q) => $q->where('tipo', $request->tipo))
            ->when($estado !== 'todos', fn ($q) => $q->where('estado', $estado))
            ->when($request->q, function ($q) use ($request) {
                $buscar = '%' . $request->q . '%';
                $q->where(fn ($w) => $w->where('nombre', 'like', $buscar)->orWhere('codigo', 'like', $buscar));
            })
            ->when($desde || $hasta, function ($q) use ($estado, $desde, $hasta) {
                if ($estado === 'finalizado') {
                    $this->aplicarRangoFecha($q, 'fecha_finalizado', $desde, $hasta);
                    return;
                }
                if ($estado === 'activo') {
                    $this->aplicarRangoFecha($q, 'fecha_inicio', $desde, $hasta);
                    return;
                }

                $q->where(function ($w) use ($desde, $hasta) {
                    $w->where(function ($a) use ($desde, $hasta) {
                        $a->where('estado', 'activo');
                        $this->aplicarRangoFecha($a, 'fecha_inicio', $desde, $hasta);
                    })->orWhere(function ($f) use ($desde, $hasta) {
                        $f->where('estado', 'finalizado');
                        $this->aplicarRangoFecha($f, 'fecha_finalizado', $desde, $hasta);
                    });
                });
            })
            ->orderByDesc('id')
            ->paginate(15)
            ->withQueryString();

        return view('reciclaje.solventes.index', compact('solventes', 'estado', 'desde', 'hasta'));
    }

    public function create()
    {
        $solvente = new Solvente(['tipo' => 'thinner', 'proposito' => 'lavar', 'galones_total' => 55, 'fecha_inicio' => now()]);
        return view('reciclaje.solventes.create', [
            'solvente' => $solvente,
            'personal' => Personal::where('activo', true)->orderBy('nombre')->get(),
        ]);
    }

    public function store(Request $request)
    {
        $data = $this->validar($request);
        $data['rinde_por_cubeta'] = $data['rinde_por_cubeta'] ?? Solvente::rindeDefault($data['tipo']);
        $data['estado'] = 'activo';

        $solvente = DB::transaction(function () use ($data) {
            $solvente = Solvente::create($data);
            $solvente->update(['codigo' => Solvente::codigoAutomatico($solvente->id)]);
            return $solvente;
        });

        return redirect()->route('reciclaje.solventes.show', $solvente)->with('ok', 'Estañón registrado con código automático ' . $solvente->codigo . '.');
    }

    public function show(Solvente $solvente, Request $request)
    {
        [$desde, $hasta] = $this->rangoHistorial($request);

        $base = $solvente->consumos()->reorder()->whereBetween('fecha', [$desde, $hasta]);
        $totalPeriodo = (float) (clone $base)->sum('galones');
        $consumos = $base->orderByDesc('fecha')->orderByDesc('id')
            ->paginate(20)->withQueryString();

        $personal = Personal::where('activo', true)->orderBy('nombre')->get();
        return view('reciclaje.solventes.show', compact('solvente', 'personal', 'consumos', 'desde', 'hasta', 'totalPeriodo'));
    }

    public function edit(Solvente $solvente)
    {
        return view('reciclaje.solventes.edit', [
            'solvente' => $solvente,
            'personal' => Personal::where('activo', true)->orderBy('nombre')->get(),
        ]);
    }

    public function update(Request $request, Solvente $solvente)
    {
        $data = $this->validar($request);

        DB::transaction(function () use ($solvente, $data) {
            $actual = Solvente::whereKey($solvente->id)->lockForUpdate()->firstOrFail();
            $consumido = (float) $actual->consumos()->sum('galones');
            if ((float) $data['galones_total'] + 0.001 < $consumido) {
                throw ValidationException::withMessages([
                    'galones_total' => 'El total no puede ser menor que lo ya consumido (' . $this->numero($consumido) . ' gal).',
                ]);
            }
            $actual->update($data);
        });

        return redirect()->route('reciclaje.solventes.show', $solvente)->with('ok', 'Solvente actualizado.');
    }

    public function destroy(Solvente $solvente)
    {
        abort_unless(\App\Support\Reciclaje::esJefe(), 403, 'Solo el administrador puede eliminar.');
        $solvente->delete();
        return redirect()->route('reciclaje.solventes.index')->with('ok', 'Solvente eliminado.');
    }

    /**
     * Registrar un consumo (retiro) diario sin permitir stock negativo.
     * Se permite 0 galones para registrar estañones lavados con solvente sobrante.
     */
    public function consumo(Request $request, Solvente $solvente)
    {
        $data = $this->validarConsumo($request);

        DB::transaction(function () use ($solvente, $data) {
            $actual = Solvente::whereKey($solvente->id)->lockForUpdate()->firstOrFail();

            if ($actual->estado !== 'activo') {
                throw ValidationException::withMessages([
                    'galones' => 'Este solvente está finalizado. Reábralo antes de registrar un retiro.',
                ]);
            }

            $disponible = $actual->disponible();
            if ((float) $data['galones'] > $disponible + 0.001) {
                throw ValidationException::withMessages([
                    'galones' => 'No hay suficiente solvente. Disponible: ' . $this->numero($disponible) . ' gal.',
                ]);
            }

            $actual->consumos()->create($this->prepararConsumo($actual, $data));
        });

        $mensaje = (float) $data['galones'] == 0.0
            ? 'Lavado con solvente sobrante registrado (0 galones).'
            : 'Retiro registrado.';
        return back()->with('ok', $mensaje);
    }

    /** Corregir un retiro desde el historial. */
    public function actualizarConsumo(Request $request, Solvente $solvente, SolventeConsumo $consumo)
    {
        abort_unless((int) $consumo->solvente_id === (int) $solvente->id, 404);
        $data = $this->validarConsumo($request);

        DB::transaction(function () use ($solvente, $consumo, $data) {
            $actual = Solvente::whereKey($solvente->id)->lockForUpdate()->firstOrFail();
            $registro = SolventeConsumo::whereKey($consumo->id)->lockForUpdate()->firstOrFail();

            // Lo disponible si este retiro no existiera.
            $disponible = $actual->disponible() + (float) $registro->galones;
            if ((float) $data['galones'] > $disponible + 0.001) {
                throw ValidationException::withMessages([
                    'galones' => 'No hay suficiente solvente para ese cambio. Máximo para este retiro: ' . $this->numero($disponible) . ' gal.',
                ]);
            }

            $registro->update($this->prepararConsumo($actual, $data));
        });

        return redirect()->to($this->volver($request, route('reciclaje.solventes.show', [$solvente, 'tab' => 'historial'])))
            ->with('ok', 'Retiro corregido.');
    }

    public function borrarConsumo(Request $request, Solvente $solvente, SolventeConsumo $consumo)
    {
        abort_unless(\App\Support\Reciclaje::esJefe(), 403, 'Solo el administrador puede eliminar.');
        abort_unless((int) $consumo->solvente_id === (int) $solvente->id, 404);
        $consumo->delete();
        return redirect()->to($this->volver($request, route('reciclaje.solventes.show', [$solvente, 'tab' => 'historial'])))
            ->with('ok', 'Retiro eliminado. El disponible se recalculó.');
    }

    private function validarConsumo(Request $request): array
    {
        $data = $request->validate([
            'fecha'             => 'required|date',
            'persona'           => 'nullable|string|max:255',
            'galones'           => 'required|numeric|min:0',
            'estanones_lavados' => 'nullable|integer|min:0',
            'revisados'         => 'nullable|integer|min:0',
            'pendientes'        => 'nullable|integer|min:0',
            'nota'              => 'nullable|string|max:255',
        ], [
            'galones.min' => 'Los galones no pueden ser negativos.',
        ]);
        $data['uso_vario'] = $request->boolean('uso_vario');
        return $data;
    }

    /** Limpia los campos según el propósito y valida el caso de 0 galones. */
    private function prepararConsumo(Solvente $solvente, array $data): array
    {
        if ($solvente->proposito !== 'lavar' || $data['uso_vario']) {
            $data['estanones_lavados'] = null;
            $data['revisados'] = null;
            $data['pendientes'] = null;
        }

        // Con 0 galones el registro solo tiene sentido si deja constancia de estañones
        // trabajados (lavados con solvente sobrante).
        if ((float) $data['galones'] == 0.0) {
            $trabajados = (int) ($data['estanones_lavados'] ?? 0) + (int) ($data['revisados'] ?? 0) + (int) ($data['pendientes'] ?? 0);
            if ($trabajados === 0) {
                throw ValidationException::withMessages([
                    'galones' => $solvente->proposito === 'lavar'
                        ? 'Con 0 galones debe indicar los estañones lavados, revisados o pendientes (lavado con solvente sobrante). No marque "Uso vario".'
                        : 'Un retiro de 0 galones solo se permite en solventes para lavar, indicando los estañones lavados con sobrante.',
                ]);
            }
        }

        return $data;
    }

    /** Regresa a la página desde donde se editó (solo URLs del mismo sistema). */
    private function volver(Request $request, string $porDefecto): string
    {
        $url = (string) $request->input('volver', '');
        return ($url !== '' && str_starts_with($url, url('/'))) ? $url : $porDefecto;
    }

    public function finalizar(Request $request, Solvente $solvente)
    {
        $request->validate(['saldo_tipo' => 'nullable|in:faltante,sobrante']);

        $mensaje = DB::transaction(function () use ($solvente, $request) {
            $actual = Solvente::whereKey($solvente->id)->lockForUpdate()->firstOrFail();
            if ($actual->estado === 'finalizado') {
                $actual->update(['estado' => 'activo', 'fecha_finalizado' => null, 'saldo_tipo' => null]);
                return 'Estañón reabierto.';
            }

            $saldo = $actual->disponible();
            $tipo = $saldo > 0.001 ? ($request->input('saldo_tipo') ?: 'faltante') : null;
            $actual->update(['estado' => 'finalizado', 'fecha_finalizado' => now(), 'saldo_tipo' => $tipo]);

            return $tipo
                ? 'Estañón finalizado con saldo ' . $tipo . ' de ' . $this->numero($saldo) . ' gal.'
                : 'Estañón finalizado sin saldo.';
        });

        return back()->with('ok', $mensaje);
    }

    /** Informe PDF del historial filtrado (mPDF). */
    public function pdf(Solvente $solvente, Request $request)
    {
        [$desde, $hasta] = $this->rangoHistorial($request);
        $consumos = $solvente->consumos()->reorder()->whereBetween('fecha', [$desde, $hasta])
            ->orderBy('fecha')->orderBy('id')->get();

        // PDF con Chromium (antes mPDF)
        $html = \App\Services\Reciclaje\Pdf::documento(view('reciclaje.pdf.informe_solvente', compact('solvente', 'consumos', 'desde', 'hasta'))->render(), '', 'Informe');
        $nombre = 'historial-solvente-' . $solvente->id . '-' . $desde . '-a-' . $hasta . '.pdf';
        return app(\App\Services\Reciclaje\Pdf::class)->respuesta($html, $nombre, ['formato' => 'a4', 'orientacion' => 'portrait', 'margen' => ['top' => '14mm', 'right' => '12mm', 'bottom' => '14mm', 'left' => '12mm'], 'pie' => null]);
    }

    private function validar(Request $request): array
    {
        return $request->validate([
            'tipo'             => 'required|in:thinner,varsol',
            'nombre'           => 'required|string|max:255',
            'responsable'      => 'nullable|string|max:255',
            'proposito'        => 'required|in:lavar,pintar',
            'galones_total'    => 'required|numeric|min:0',
            'rinde_por_cubeta' => 'nullable|numeric|min:0',
            'fecha_inicio'     => 'nullable|date',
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
        $this->validarOrdenFechas($desde, $hasta, 'desde', 'hasta');
        return [$desde, $hasta];
    }

    private function validarOrdenFechas(?string $desde, ?string $hasta, string $campoDesde, string $campoHasta): void
    {
        if ($desde && $hasta && $desde > $hasta) {
            throw ValidationException::withMessages([
                $campoHasta => 'La fecha final debe ser igual o posterior a la fecha inicial.',
            ]);
        }
    }

    private function aplicarRangoFecha($query, string $campo, ?string $desde, ?string $hasta): void
    {
        if ($desde) {
            $query->whereDate($campo, '>=', $desde);
        }
        if ($hasta) {
            $query->whereDate($campo, '<=', $hasta);
        }
    }

    private function numero(float $valor): string
    {
        return rtrim(rtrim(number_format($valor, 2, '.', ''), '0'), '.');
    }
}
