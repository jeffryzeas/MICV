<?php

namespace App\Http\Controllers\Reciclaje;

use App\Http\Controllers\Controller;

use App\Models\Reciclaje\Etiqueta;
use App\Models\Reciclaje\OrdenTrabajo;
use Illuminate\Http\Request;

class EtiquetaController extends Controller
{
    public function index()
    {
        $etiquetas = Etiqueta::with('ordenTrabajo')->orderByDesc('id')->paginate(15);
        return view('reciclaje.etiquetas.index', compact('etiquetas'));
    }

    public function create()
    {
        $etiqueta = new Etiqueta(['fecha_entrega' => now()]);
        $ordenes  = OrdenTrabajo::orderByDesc('id')->get();
        return view('reciclaje.etiquetas.create', compact('etiqueta', 'ordenes'));
    }

    public function store(Request $request)
    {
        $data = $this->validar($request);
        $data['calibre'] = Etiqueta::formatoCalibre($request->input('calibre_mm'));
        Etiqueta::create($data);
        return redirect()->route('reciclaje.etiquetas.index')->with('ok', 'Etiqueta generada.');
    }

    public function show(Etiqueta $etiqueta)
    {
        $etiqueta->load('ordenTrabajo');
        return view('reciclaje.etiquetas.show', compact('etiqueta'));
    }

    public function edit(Etiqueta $etiqueta)
    {
        $etiqueta->load('ordenTrabajo');
        return view('reciclaje.etiquetas.edit', compact('etiqueta'));
    }

    public function update(Request $request, Etiqueta $etiqueta)
    {
        $data = $request->validate([
            'calibre_mm' => 'required|numeric|min:0.1|max:999',
        ]);

        // Etiqueta protegida: desde este módulo únicamente se permite modificar el calibre.
        $etiqueta->update([
            'calibre' => Etiqueta::formatoCalibre($data['calibre_mm']),
        ]);

        return redirect()->route('reciclaje.etiquetas.show', $etiqueta)->with('ok', 'Calibre actualizado correctamente.');
    }

    public function destroy(Etiqueta $etiqueta)
    {
        abort_unless(\App\Support\Reciclaje::esJefe(), 403, 'Solo el administrador puede eliminar.');
        $etiqueta->delete();
        return redirect()->route('reciclaje.etiquetas.index')->with('ok', 'Etiqueta eliminada.');
    }

    private function validar(Request $request): array
    {
        return $request->validate([
            'orden_trabajo_id' => 'nullable|exists:rec_ordenes_trabajo,id,cyber_id,'.\App\Support\Reciclaje::negocioId(),
            'fecha_entrega'    => 'nullable|date',
            'proveedor'        => 'nullable|string',
            'empresa'          => 'nullable|string',
            'codigo_ot'        => 'nullable|string',
            'calibre_mm'       => 'nullable|numeric',
            'numero_lote'      => 'nullable|string',
        ]);
    }
}
