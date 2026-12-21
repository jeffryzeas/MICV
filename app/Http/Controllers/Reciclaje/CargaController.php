<?php

namespace App\Http\Controllers\Reciclaje;

use App\Http\Controllers\Controller;

use App\Models\Reciclaje\Carga;
use App\Models\Reciclaje\CargaBloque;
use App\Models\Reciclaje\CargaBloqueItem;
use App\Models\Reciclaje\CargaProducto;
use App\Models\Reciclaje\PerfilNegocio;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class CargaController extends Controller
{
    public function index(Request $request)
    {
        $estado = $request->input('estado', 'abierta');
        if (!in_array($estado, ['abierta', 'finalizada', 'todas'], true)) {
            $estado = 'abierta';
        }

        $q = trim((string) $request->input('q', ''));
        $cargas = Carga::query()
            ->when($estado !== 'todas', fn ($query) => $query->where('estado', $estado))
            ->when($q !== '', function ($query) use ($q) {
                $query->where(function ($sub) use ($q) {
                    $sub->where('titulo', 'like', "%{$q}%")
                        ->orWhere('codigo', 'like', "%{$q}%")
                        ->orWhere('referencia', 'like', "%{$q}%");
                });
            })
            ->withCount('bloques')
            ->orderByDesc('fecha')
            ->orderByDesc('id')
            ->paginate(20)
            ->withQueryString();

        $resumen = [
            'abiertas' => Carga::where('estado', 'abierta')->count(),
            'finalizadas' => Carga::where('estado', 'finalizada')->count(),
            'mes' => Carga::whereMonth('fecha', now()->month)->whereYear('fecha', now()->year)->count(),
        ];

        return view('reciclaje.cargas.index', compact('cargas', 'estado', 'q', 'resumen'));
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'titulo' => 'required|string|max:180',
            'fecha' => 'required|date',
            'referencia' => 'nullable|string|max:180',
            'observaciones' => 'nullable|string|max:2000',
        ]);

        $carga = DB::transaction(function () use ($data) {
            $carga = Carga::create([
                ...$data,
                'estado' => 'abierta',
                'creado_por' => auth()->id(),
            ]);

            $carga->update([
                'codigo' => 'CG-' . $carga->fecha->format('Ymd') . '-' . str_pad((string) $carga->id, 4, '0', STR_PAD_LEFT),
            ]);

            return $carga;
        });

        return redirect()->route('reciclaje.cargas.show', $carga)->with('ok', 'Carga creada. Ahora agregá los productos y registrá los bloques de estiba.');
    }

    public function show(Carga $carga)
    {
        $carga->load([
            'productos',
            'bloques.creador',
            'bloques.items.producto',
            'bloques.items.creador',
            'creador',
            'finalizador',
            'restaurador',
        ]);

        $totales = $carga->resumenProductos();
        $sms = $carga->smsProductos();
        $totalUnidades = $carga->totalUnidades();

        return view('reciclaje.cargas.show', compact('carga', 'totales', 'sms', 'totalUnidades'));
    }

    public function update(Request $request, Carga $carga)
    {
        $this->asegurarEditable($carga);

        $data = $request->validate([
            'titulo' => 'required|string|max:180',
            'fecha' => 'required|date',
            'referencia' => 'nullable|string|max:180',
            'observaciones' => 'nullable|string|max:2000',
        ]);

        $carga->update($data);
        return back()->with('ok', 'Datos generales actualizados.');
    }

    public function destroy(Carga $carga)
    {
        abort_unless(\App\Support\Reciclaje::esJefe(), 403, 'Solo el administrador puede eliminar.');
        $codigo = $carga->codigo;
        $titulo = $carga->titulo;
        $carga->delete();

        return redirect()->route('reciclaje.cargas.index')->with('ok', 'Carga ' . ($codigo ?: $titulo) . ' eliminada completamente.');
    }

    public function agregarProducto(Request $request, Carga $carga)
    {
        $this->asegurarEditable($carga);

        $data = $request->validate([
            'nombre' => [
                'required', 'string', 'max:180',
                Rule::unique('rec_carga_productos', 'nombre')->where('cyber_id', \App\Support\Reciclaje::negocioId())->where(fn ($q) => $q->where('carga_id', $carga->id)),
            ],
            'descripcion' => 'nullable|string|max:255',
        ]);

        $data['nombre'] = trim($data['nombre']);
        if ($data['nombre'] === '') {
            throw ValidationException::withMessages(['nombre' => 'Escribí el nombre del producto.']);
        }

        $carga->productos()->create($data);
        return back()->with('ok', 'Producto agregado únicamente a esta carga.');
    }

    public function actualizarProducto(Request $request, Carga $carga, CargaProducto $producto)
    {
        $this->asegurarEditable($carga);
        $this->perteneceProducto($carga, $producto);

        $data = $request->validate([
            'nombre' => [
                'required', 'string', 'max:180',
                Rule::unique('rec_carga_productos', 'nombre')->where('cyber_id', \App\Support\Reciclaje::negocioId())
                    ->ignore($producto->id)
                    ->where(fn ($q) => $q->where('carga_id', $carga->id)),
            ],
            'descripcion' => 'nullable|string|max:255',
        ]);

        DB::transaction(function () use ($producto, $data) {
            $producto->update($data);
            $producto->items()->update(['producto_nombre' => $data['nombre']]);
        });

        return back()->with('ok', 'Producto actualizado en el catálogo y en los registros de esta carga.');
    }

    public function borrarProducto(Carga $carga, CargaProducto $producto)
    {
        $this->asegurarEditable($carga);
        $this->perteneceProducto($carga, $producto);

        $usado = $producto->items()->exists();
        $producto->delete();

        return back()->with('ok', $usado
            ? 'Producto eliminado del catálogo. Sus líneas ya registradas se conservaron para auditoría y para los totales de la carga.'
            : 'Producto eliminado de esta carga.');
    }

    public function agregarBloque(Request $request, Carga $carga)
    {
        $this->asegurarEditable($carga);
        $request->validate(['observacion' => 'nullable|string|max:255']);

        DB::transaction(function () use ($request, $carga) {
            $actual = Carga::whereKey($carga->id)->lockForUpdate()->firstOrFail();
            $numero = ((int) $actual->bloques()->max('numero')) + 1;
            $actual->bloques()->create([
                'numero' => $numero,
                'observacion' => $request->input('observacion'),
                'creado_por' => auth()->id(),
            ]);
        });

        return back()->with('ok', 'Bloque de estiba agregado.');
    }

    public function actualizarBloque(Request $request, Carga $carga, CargaBloque $bloque)
    {
        $this->asegurarEditable($carga);
        $this->perteneceBloque($carga, $bloque);
        $data = $request->validate(['observacion' => 'nullable|string|max:255']);
        $bloque->update($data);
        return back()->with('ok', 'Bloque actualizado.');
    }

    public function borrarBloque(Carga $carga, CargaBloque $bloque)
    {
        $this->asegurarEditable($carga);
        $this->perteneceBloque($carga, $bloque);
        $bloque->delete();
        return back()->with('ok', 'Bloque eliminado. La auditoría conserva el evento de eliminación.');
    }

    public function agregarItem(Request $request, Carga $carga, CargaBloque $bloque)
    {
        $this->asegurarEditable($carga);
        $this->perteneceBloque($carga, $bloque);

        $data = $request->validate([
            'carga_producto_id' => ['required', 'integer', Rule::exists('rec_carga_productos', 'id')->where(fn ($q) => $q->where('carga_id', $carga->id))],
            'cantidad' => 'required|integer|min:1|max:1000000',
            'comentario' => 'nullable|string|max:255',
        ]);

        // Un mismo producto puede registrarse varias veces dentro del mismo bloque.
        // Guardamos también el nombre como snapshot para que la auditoría sobreviva
        // incluso si luego se elimina el producto del catálogo de este viaje.
        $producto = $carga->productos()->findOrFail($data['carga_producto_id']);
        $bloque->items()->create([
            ...$data,
            'producto_nombre' => $producto->nombre,
            'creado_por' => auth()->id(),
        ]);

        return back()->with('ok', 'Producto registrado en ' . $bloque->titulo . '.');
    }

    /**
     * Registro rápido: un solo formulario arriba donde se elige el bloque (o «Nuevo bloque»), el producto y la cantidad.
     * Deja anotado el último registro para poder deshacerlo con un toque si hubo un error.
     */
    public function registrar(Request $request, Carga $carga)
    {
        $this->asegurarEditable($carga);
        $data = $request->validate([
            'bloque' => ['required', 'regex:/^(nuevo|\d+)$/'],
            'carga_producto_id' => ['required', 'integer', Rule::exists('rec_carga_productos', 'id')->where(fn ($q) => $q->where('carga_id', $carga->id))],
            'cantidad' => 'required|integer|min:1|max:1000000',
            'comentario' => 'nullable|string|max:255',
        ], [
            'carga_producto_id.required' => 'Toque el producto que está cargando.',
            'cantidad.required' => 'Escriba la cantidad.',
            'cantidad.min' => 'La cantidad debe ser mayor que cero.',
        ]);

        $item = DB::transaction(function () use ($data, $carga) {
            if ($data['bloque'] === 'nuevo') {
                $actual = Carga::whereKey($carga->id)->lockForUpdate()->firstOrFail();
                $bloque = $actual->bloques()->create(['numero' => ((int) $actual->bloques()->max('numero')) + 1, 'creado_por' => auth()->id()]);
            } else {
                $bloque = $carga->bloques()->whereKey((int) $data['bloque'])->firstOrFail();
            }
            $producto = $carga->productos()->findOrFail($data['carga_producto_id']);

            return $bloque->items()->create([
                'carga_producto_id' => $producto->id, 'producto_nombre' => $producto->nombre,
                'cantidad' => $data['cantidad'], 'comentario' => $data['comentario'] ?? null, 'creado_por' => auth()->id(),
            ]);
        });
        $item->load('bloque');

        // Sin ventana de «Listo» (estorba si se registra rápido): la barra verde con «Deshacer» lo confirma.
        return back()->with('carga_ultimo', $item->id)->with('carga_bloque', $item->bloque_id)->with('carga_producto', $item->carga_producto_id);
    }

    public function actualizarItem(Request $request, Carga $carga, CargaBloque $bloque, CargaBloqueItem $item)
    {
        $this->asegurarEditable($carga);
        $this->perteneceBloque($carga, $bloque);
        $this->perteneceItem($bloque, $item);

        $data = $request->validate([
            'cantidad' => 'required|integer|min:1|max:1000000',
            'comentario' => 'nullable|string|max:255',
        ]);

        $item->update($data);
        return back()->with('ok', 'Cantidad actualizada.');
    }

    public function borrarItem(Carga $carga, CargaBloque $bloque, CargaBloqueItem $item)
    {
        $this->asegurarEditable($carga);
        $this->perteneceBloque($carga, $bloque);
        $this->perteneceItem($bloque, $item);
        $item->delete();
        return back()->with('ok', 'Producto retirado del bloque.');
    }

    public function finalizar(Carga $carga)
    {
        if ($carga->estaFinalizada()) {
            return back()->with('ok', 'La carga ya estaba finalizada.');
        }

        if (!$carga->bloques()->whereHas('items')->exists()) {
            return back()->with('error', 'No se puede finalizar una carga vacía. Registrá al menos un producto en un bloque.');
        }

        $carga->update([
            'estado' => 'finalizada',
            'finalizado_at' => now(),
            'finalizado_por' => auth()->id(),
        ]);

        return redirect(route('reciclaje.cargas.show', $carga) . '#sms-final')->with('ok', 'Carga finalizada. El SMS con los productos cargados quedó listo.');
    }

    public function restaurar(Carga $carga)
    {
        if (!$carga->estaFinalizada()) {
            return back()->with('ok', 'La carga ya está abierta.');
        }

        // Cualquier usuario con permiso del módulo puede restaurar una carga.
        // La acción queda registrada en auditoría mediante la actualización del modelo.
        $carga->update([
            'estado' => 'abierta',
            'restaurado_at' => now(),
            'restaurado_por' => auth()->id(),
        ]);

        return back()->with('ok', 'Carga restaurada. Volvió a modo edición.');
    }

    public function pdf(Request $request, Carga $carga)
    {
        $modo = $request->input('modo', 'general');
        if ($modo === 'auditoria') {
            $modo = 'general'; // compatibilidad con enlaces anteriores
        }
        if (!in_array($modo, ['general', 'resumen'], true)) {
            $modo = 'general';
        }

        $carga->load([
            'productos',
            'bloques.creador',
            'bloques.items.producto',
            'bloques.items.creador',
            'creador',
            'finalizador',
            'restaurador',
        ]);

        $totales = $carga->resumenProductos();
        $perfil = PerfilNegocio::actual();

        // PDF con Chromium, diseño igual al del Despacho (pie con «Página X de Y» en cada hoja).
        $html = view('reciclaje.pdf.carga', compact('carga', 'totales', 'perfil', 'modo'))->render();
        $nombre = 'Carga-' . preg_replace('/[^A-Za-z0-9_-]/', '-', (string) $carga->codigo) . '-' . $modo . '.pdf';

        return app(\App\Services\Reciclaje\Pdf::class)->respuesta($html, $nombre,
            \App\Services\Reciclaje\Pdf::pro('Documento controlado · Carga de viajes', (string) $carga->codigo));
    }

    private function asegurarEditable(Carga $carga): void
    {
        if ($carga->estaFinalizada()) {
            throw ValidationException::withMessages([
                'carga' => 'Esta carga está finalizada. Restaurala antes de hacer cambios.',
            ]);
        }
    }

    private function perteneceProducto(Carga $carga, CargaProducto $producto): void
    {
        abort_unless((int) $producto->carga_id === (int) $carga->id, 404);
    }

    private function perteneceBloque(Carga $carga, CargaBloque $bloque): void
    {
        abort_unless((int) $bloque->carga_id === (int) $carga->id, 404);
    }

    private function perteneceItem(CargaBloque $bloque, CargaBloqueItem $item): void
    {
        abort_unless((int) $item->bloque_id === (int) $bloque->id, 404);
    }
}
