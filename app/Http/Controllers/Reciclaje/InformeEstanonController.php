<?php

namespace App\Http\Controllers\Reciclaje;

use App\Http\Controllers\Controller;

use App\Models\Reciclaje\Boleta;
use App\Models\Reciclaje\InformeEstanon;
use App\Models\Reciclaje\InformeEstanonLinea;
use App\Models\Reciclaje\Personal;
use App\Models\Reciclaje\Proveedor;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class InformeEstanonController extends Controller
{
    public function index(Request $request)
    {
        $request->validate([
            'mes' => 'nullable|date_format:Y-m',
            'proveedor_id' => 'nullable|integer|exists:rec_proveedores,id,cyber_id,'.\App\Support\Reciclaje::negocioId(),
        ]);

        $mes = $request->input('mes', now()->format('Y-m'));
        $proveedores = Proveedor::query()
            ->orderByDesc('activo')
            ->orderBy('nombre')
            ->get(['id', 'nombre', 'cedula', 'activo']);

        $informes = InformeEstanon::query()
            ->when($request->filled('proveedor_id'), fn ($q) => $q->where('proveedor_id', $request->integer('proveedor_id')))
            ->orderByDesc('periodo')
            ->orderByDesc('numero')
            ->paginate(20)
            ->withQueryString();

        return view('reciclaje.informes_estanones.index', compact('mes', 'proveedores', 'informes'));
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'mes' => 'required|date_format:Y-m',
            'proveedor_id' => 'required|integer|exists:rec_proveedores,id,cyber_id,'.\App\Support\Reciclaje::negocioId(),
        ]);

        $periodo = Carbon::createFromFormat('Y-m', $data['mes'])->startOfMonth();
        $proveedor = Proveedor::findOrFail((int) $data['proveedor_id']);

        $informe = DB::transaction(function () use ($periodo, $proveedor) {
            $existente = InformeEstanon::query()
                ->whereDate('periodo', $periodo->toDateString())
                ->where('proveedor_id', $proveedor->id)
                ->lockForUpdate()
                ->first();

            if ($existente) {
                return $existente;
            }

            $ultimoNumero = (int) (InformeEstanon::query()->orderByDesc('numero')->lockForUpdate()->value('numero') ?? 0);
            $numero = $ultimoNumero + 1;
            $codigo = 'IE-' . $periodo->format('Ym') . '-' . str_pad((string) $numero, 4, '0', STR_PAD_LEFT);

            return InformeEstanon::create([
                'numero' => $numero,
                'codigo' => $codigo,
                'periodo' => $periodo->toDateString(),
                'fecha_informe' => now()->toDateString(),
                'proveedor_id' => $proveedor->id,
                'proveedor_nombre' => $proveedor->nombre,
            ]);
        });

        $this->sincronizarLineas($informe);

        return redirect()->route('reciclaje.informes-estanones.show', $informe)
            ->with('ok', 'Informe mensual preparado correctamente.');
    }

    public function show(InformeEstanon $informe)
    {
        $informe->load(['lineas' => fn ($q) => $q->orderBy('boleta_fecha')->orderBy('boleta_numero')->orderBy('detalle_indice')]);

        $personal = Personal::query()->orderByDesc('activo')->orderBy('nombre')->get(['id', 'nombre', 'puesto', 'puestos', 'activo']);
        $boletas = $informe->lineas->pluck('boleta_numero')->unique()->values();

        $resumen = [
            'lineas' => $informe->lineas->count(),
            'boletas' => $boletas->count(),
            'cantidad' => (int) $informe->lineas->sum('cantidad'),
            'peso' => (float) $informe->lineas->sum(fn ($l) => (float) ($l->peso ?? 0)),
        ];

        return view('reciclaje.informes_estanones.show', compact('informe', 'personal', 'boletas', 'resumen'));
    }

    public function sincronizar(InformeEstanon $informe)
    {
        $this->sincronizarLineas($informe);
        return redirect()->route('reciclaje.informes-estanones.show', $informe)
            ->with('ok', 'Datos actualizados desde las boletas del mes.');
    }

    public function updateFirmas(Request $request, InformeEstanon $informe)
    {
        $data = $request->validate([
            'aprobado_nombre' => 'nullable|string|max:255',
        ]);

        $informe->update([
            'aprobado_nombre' => $this->texto($data['aprobado_nombre'] ?? null),
        ]);

        return redirect()->route('reciclaje.informes-estanones.show', $informe)
            ->with('ok', 'Autorización actualizada.');
    }

    public function updateComentariosIndividuales(Request $request, InformeEstanon $informe)
    {
        $data = $request->validate([
            'comentarios' => 'nullable|array',
            'comentarios.*' => 'nullable|string|max:1000',
        ]);

        foreach (($data['comentarios'] ?? []) as $lineaId => $comentario) {
            $linea = $informe->lineas()->whereKey((int) $lineaId)->first();
            if (! $linea) {
                continue;
            }
            $linea->update(['comentario_manual' => $this->texto($comentario)]);
        }

        return redirect()->route('reciclaje.informes-estanones.show', $informe)
            ->with('ok', 'Comentarios individuales guardados.');
    }

    public function aplicarComentario(Request $request, InformeEstanon $informe)
    {
        $data = $request->validate([
            'alcance' => 'required|in:todo,boleta',
            'boleta_numero' => 'nullable|string|max:40',
            'comentario' => 'required|string|max:1000',
            'modo' => 'required|in:agregar,reemplazar',
        ]);

        $comentario = $this->texto($data['comentario']);
        if (! $comentario) {
            throw ValidationException::withMessages(['comentario' => 'Escriba el comentario que desea aplicar.']);
        }

        $query = $informe->lineas();
        if ($data['alcance'] === 'boleta') {
            if (! $request->filled('boleta_numero')) {
                throw ValidationException::withMessages(['boleta_numero' => 'Seleccione el número de boleta.']);
            }
            $query->where('boleta_numero', $data['boleta_numero']);
        }

        $lineas = $query->get();
        foreach ($lineas as $linea) {
            $nuevo = $comentario;
            if ($data['modo'] === 'agregar' && $this->texto($linea->comentario_manual)) {
                $nuevo = trim($linea->comentario_manual) . ' · ' . $comentario;
            }
            $linea->update(['comentario_manual' => $nuevo]);
        }

        return redirect()->route('reciclaje.informes-estanones.show', $informe)
            ->with('ok', $data['alcance'] === 'todo'
                ? 'Comentario aplicado a todas las líneas.'
                : 'Comentario aplicado a la boleta seleccionada.');
    }

    public function pdf(InformeEstanon $informe)
    {
        $informe->load(['lineas' => fn ($q) => $q->orderBy('boleta_fecha')->orderBy('boleta_numero')->orderBy('detalle_indice')]);

        $resumen = [
            'lineas' => $informe->lineas->count(),
            'boletas' => $informe->lineas->pluck('boleta_numero')->unique()->count(),
            'cantidad' => (int) $informe->lineas->sum('cantidad'),
            'peso' => (float) $informe->lineas->sum(fn ($l) => (float) ($l->peso ?? 0)),
        ];

        // La paginación es 100% manual. No se usan page-breaks en HTML.
        // Con 8 líneas por hoja hay espacio suficiente para cabecera, resumen,
        // comentarios, totales y la autorización de la última página.
        $paginas = $informe->lineas->chunk(8)->values();
        if ($paginas->isEmpty()) {
            $paginas = collect([collect()]);
        }
        $totalPaginas = $paginas->count();

        $perfil = \App\Models\Reciclaje\PerfilNegocio::actual();
        $azul = $perfil->color_primario ?: '#0B3C74';
        $oro = $perfil->color_secundario ?: '#c9971f';
        $pesoTexto = rtrim(rtrim(number_format((float) $resumen['peso'], 2, '.', ''), '0'), '.');

        // Logos incrustados (Chromium no carga archivos del disco).
        $logo = \App\Support\Reciclaje::imagenData($perfil->logo);
        $logoPyme = \App\Support\Reciclaje::imagenData($perfil->logo_pyme);

        // PDF con Chromium (antes mPDF): A4 horizontal, una hoja por página ya armada.
        $css = view('reciclaje.pdf.informe_estanones_estilos', compact('azul', 'oro'))->render();
        $cuerpo = '';
        foreach ($paginas as $paginaIndex => $lineasPagina) {
            $cuerpo .= '<div class="'.($paginaIndex + 1 < $totalPaginas ? 'rec-salto' : '').'">'.view('reciclaje.pdf.informe_estanones_pagina', compact(
                'informe', 'resumen', 'perfil', 'azul', 'oro', 'pesoTexto',
                'logo', 'logoPyme', 'paginaIndex', 'lineasPagina', 'totalPaginas'
            ))->render().'</div>';
        }
        $html = \App\Services\Reciclaje\Pdf::documento($cuerpo, str_contains($css, '<style') ? '' : $css, 'Informe de Estañones '.$informe->codigo);
        if (str_contains($css, '<style')) {
            $html = str_replace('</head>', $css.'</head>', $html);
        }

        $archivo = 'informe-estanones-' . $informe->codigo . '.pdf';
        return app(\App\Services\Reciclaje\Pdf::class)->respuesta($html, $archivo, ['formato' => 'a4', 'orientacion' => 'landscape', 'margen' => ['top' => '7mm', 'right' => '8mm', 'bottom' => '10mm', 'left' => '8mm'], 'pie' => ''], true);
    }

    private function sincronizarLineas(InformeEstanon $informe): void
    {
        $proveedor = Proveedor::find($informe->proveedor_id);
        if (! $proveedor) {
            throw ValidationException::withMessages(['proveedor' => 'El proveedor de este informe ya no existe.']);
        }

        $desde = $informe->periodo->copy()->startOfMonth()->toDateString();
        $hasta = $informe->periodo->copy()->endOfMonth()->toDateString();

        $boletas = Boleta::query()
            ->whereBetween('fecha', [$desde, $hasta])
            ->where(function ($q) use ($proveedor) {
                $q->where(function ($w) use ($proveedor) {
                    $w->where('nombre_tipo', 'proveedor')
                        ->where('nombre_referencia_id', $proveedor->id);
                })->orWhere(function ($w) use ($proveedor) {
                    $w->whereNull('nombre_referencia_id')
                        ->where('nombre', $proveedor->nombre);
                });
            })
            ->orderBy('fecha')
            ->orderBy('id')
            ->get();

        $clavesVigentes = [];
        foreach ($boletas as $boleta) {
            foreach (($boleta->detalles ?? []) as $indice => $detalle) {
                if (! $this->marcado($detalle['recoleccion'] ?? null)) {
                    continue;
                }

                $cantidad = (int) ($detalle['cant'] ?? 0);
                $tipo = $this->texto($detalle['item'] ?? null);
                if (! $tipo || $cantidad <= 0) {
                    continue;
                }

                $linea = InformeEstanonLinea::updateOrCreate(
                    [
                        'informe_estanon_id' => $informe->id,
                        'boleta_id' => $boleta->id,
                        'detalle_indice' => (int) $indice,
                    ],
                    [
                        'boleta_numero' => (string) $boleta->numero,
                        'boleta_fecha' => $boleta->fecha->toDateString(),
                        'tipo_envase' => $tipo,
                        'cantidad' => $cantidad,
                        'peso' => ($detalle['peso'] ?? null) !== null && $detalle['peso'] !== '' ? (float) $detalle['peso'] : null,
                        'comentario_origen' => $this->texto($detalle['otro'] ?? null),
                    ]
                );

                $clavesVigentes[] = $linea->id;
            }
        }

        $consultaBorrar = $informe->lineas();
        if ($clavesVigentes) {
            $consultaBorrar->whereNotIn('id', $clavesVigentes);
        }
        $consultaBorrar->delete();

        if ($informe->proveedor_nombre !== $proveedor->nombre) {
            $informe->update(['proveedor_nombre' => $proveedor->nombre]);
        }
    }

    private function marcado($valor): bool
    {
        if (is_bool($valor)) return $valor;
        if (is_numeric($valor)) return (int) $valor === 1;
        $valor = mb_strtolower(trim((string) $valor));
        return $valor !== '' && ! in_array($valor, ['0', 'no', 'false'], true);
    }

    private function texto($valor): ?string
    {
        if ($valor === null) return null;
        $valor = trim((string) $valor);
        return $valor === '' ? null : $valor;
    }
}
