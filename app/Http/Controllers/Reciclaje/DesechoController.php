<?php

namespace App\Http\Controllers\Reciclaje;

use App\Http\Controllers\Controller;

use App\Models\Reciclaje\Desecho;
use App\Models\Reciclaje\Personal;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;

class DesechoController extends Controller
{
    public function index(Request $request)
    {
        [$desde, $hasta, $mesFiltro] = $this->rangoHistorial($request);
        $request->validate([
            'q'            => 'nullable|string|max:120',
            'tipo_residuo' => 'nullable|string|max:255',
        ]);

        $query = $this->consultaFiltrada($request, $desde, $hasta);

        // Los totales deben representar TODO el filtro, no solo la página visible.
        $pesoTotal = (float) (clone $query)->sum('peso');
        $totalRegistros = (clone $query)->count();

        $desechos = $query->orderByDesc('fecha')->orderByDesc('id')
            ->paginate(20)->withQueryString();

        // Filtro histórico por tipos ya utilizados, sin crear catálogos ni migraciones.
        $tiposResiduo = Desecho::query()
            ->whereNotNull('tipo_residuo')->where('tipo_residuo', '<>', '')
            ->distinct()->orderBy('tipo_residuo')->pluck('tipo_residuo');

        return view('reciclaje.desechos.index', compact(
            'desechos', 'pesoTotal', 'totalRegistros', 'desde', 'hasta', 'mesFiltro', 'tiposResiduo'
        ));
    }

    public function create()
    {
        return view('reciclaje.desechos.create', [
            'desecho'  => new Desecho(['fecha' => now()]),
            'personal' => Personal::where('activo', true)->orderBy('nombre')->get(),
        ]);
    }

    public function store(Request $request)
    {
        Desecho::create($this->validar($request));
        return redirect()->route('reciclaje.desechos.index')->with('ok', 'Desecho registrado.');
    }

    public function edit(Desecho $desecho)
    {
        $personal = Personal::where('activo', true)->orderBy('nombre')->get();

        return view('reciclaje.desechos.edit', compact('desecho', 'personal'));
    }

    public function update(Request $request, Desecho $desecho)
    {
        $desecho->update($this->validar($request));
        return redirect()->route('reciclaje.desechos.index')->with('ok', 'Desecho actualizado.');
    }

    public function destroy(Desecho $desecho)
    {
        abort_unless(\App\Support\Reciclaje::esJefe(), 403, 'Solo el administrador puede eliminar.');
        $desecho->delete();
        return redirect()->route('reciclaje.desechos.index')->with('ok', 'Desecho eliminado.');
    }

    /** Informe PDF del historial filtrado de desechos (mPDF). */
    public function pdf(Request $request)
    {
        [$desde, $hasta] = $this->rangoHistorial($request);
        $request->validate([
            'q'            => 'nullable|string|max:120',
            'tipo_residuo' => 'nullable|string|max:255',
        ]);

        $desechos = $this->consultaFiltrada($request, $desde, $hasta)
            ->orderBy('fecha')->orderBy('id')->get();

        $pesoTotal = (float) $desechos->sum('peso');
        $totalRegistros = $desechos->count();
        $busqueda = trim((string) $request->input('q', ''));
        $tipoResiduo = trim((string) $request->input('tipo_residuo', ''));

        // PDF con Chromium (antes mPDF)
        $html = \App\Services\Reciclaje\Pdf::documento(view('reciclaje.pdf.informe_desechos', compact(
            'desechos', 'pesoTotal', 'totalRegistros', 'desde', 'hasta', 'busqueda', 'tipoResiduo'
        ))->render(), '', 'Informe de desechos ' . $desde . ' a ' . $hasta);

        $nombre = 'historial-desechos-' . $desde . '-a-' . $hasta . '.pdf';
        return app(\App\Services\Reciclaje\Pdf::class)->respuesta($html, $nombre, ['formato' => 'a4', 'orientacion' => 'portrait', 'margen' => ['top' => '14mm', 'right' => '11mm', 'bottom' => '14mm', 'left' => '11mm'], 'pie' => null]);
    }

    private function validar(Request $request): array
    {
        $datos = $request->validate([
            'fecha'        => 'required|date',
            'peso'         => 'nullable|numeric|min:0.01|max:99999999.99',
            'origen'       => 'nullable|string|max:255',
            'tipo_estanon' => 'nullable|string|max:255',
            'tipo_residuo' => 'required|string|max:255',
            'quien_saco'   => 'nullable|string|max:255',
            'nota'         => 'nullable|string|max:255',
        ], [
            'peso.min' => 'El peso debe ser de al menos 0.01 kg cuando se indique.',
            'tipo_residuo.required' => 'Debe indicar el tipo de residuo.',
        ]);

        // Evita guardar textos con espacios accidentales al inicio/final.
        foreach (['origen', 'tipo_estanon', 'tipo_residuo', 'quien_saco', 'nota'] as $campo) {
            if (array_key_exists($campo, $datos) && is_string($datos[$campo])) {
                $datos[$campo] = trim($datos[$campo]);
                if ($datos[$campo] === '' && $campo !== 'tipo_residuo') {
                    $datos[$campo] = null;
                }
            }
        }

        return $datos;
    }

    /**
     * Acepta el filtro antiguo por mes y agrega rango de fechas.
     * Si no se envía ningún filtro de fecha, se muestra el mes actual para
     * evitar cargar un historial completo de miles de registros.
     */
    private function rangoHistorial(Request $request): array
    {
        $request->validate([
            'mes'   => 'nullable|date_format:Y-m',
            'desde' => 'nullable|date',
            'hasta' => 'nullable|date',
        ]);

        if ($request->filled('desde') || $request->filled('hasta')) {
            $desde = $request->filled('desde')
                ? Carbon::parse($request->desde)->toDateString()
                : Carbon::parse($request->hasta)->startOfMonth()->toDateString();
            $hasta = $request->filled('hasta')
                ? Carbon::parse($request->hasta)->toDateString()
                : Carbon::parse($request->desde)->endOfMonth()->toDateString();
            $mesFiltro = '';
        } else {
            $mesFiltro = $request->filled('mes') ? $request->mes : now()->format('Y-m');
            $mes = Carbon::createFromFormat('Y-m', $mesFiltro);
            $desde = $mes->copy()->startOfMonth()->toDateString();
            $hasta = $mes->copy()->endOfMonth()->toDateString();
        }

        if ($desde > $hasta) {
            throw ValidationException::withMessages([
                'hasta' => 'La fecha final debe ser igual o posterior a la fecha inicial.',
            ]);
        }

        return [$desde, $hasta, $mesFiltro];
    }

    private function consultaFiltrada(Request $request, string $desde, string $hasta)
    {
        $busqueda = trim((string) $request->input('q', ''));
        $tipoResiduo = trim((string) $request->input('tipo_residuo', ''));

        return Desecho::query()
            ->whereBetween('fecha', [$desde, $hasta])
            ->when($busqueda !== '', function ($q) use ($busqueda) {
                $q->where(function ($w) use ($busqueda) {
                    $w->where('origen', 'like', '%' . $busqueda . '%')
                        ->orWhere('tipo_estanon', 'like', '%' . $busqueda . '%')
                        ->orWhere('tipo_residuo', 'like', '%' . $busqueda . '%')
                        ->orWhere('quien_saco', 'like', '%' . $busqueda . '%')
                        ->orWhere('nota', 'like', '%' . $busqueda . '%');
                });
            })
            ->when($tipoResiduo !== '', fn ($q) => $q->where('tipo_residuo', $tipoResiduo));
    }
}
