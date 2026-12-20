<?php

namespace App\Http\Controllers\Reciclaje;

use App\Http\Controllers\Controller;

use App\Models\Reciclaje\Boleta;
use App\Models\Reciclaje\InformeEstanon;
use App\Models\Reciclaje\Proveedor;
use Illuminate\Http\Request;

class ProveedorController extends Controller
{
    public function index(Request $request)
    {
        $request->validate([
            'q' => 'nullable|string|max:120',
            'estado' => 'nullable|in:activo,inactivo',
            'tipo' => 'nullable|in:metal,plastico,mixto',
        ]);

        $q = trim((string) $request->input('q', ''));
        $proveedores = Proveedor::query()
            ->when($q !== '', function ($query) use ($q) {
                $like = '%' . $q . '%';
                $query->where(function ($w) use ($like) {
                    $w->where('nombre', 'like', $like)
                        ->orWhere('cedula', 'like', $like)
                        ->orWhere('telefono', 'like', $like)
                        ->orWhere('email', 'like', $like)
                        ->orWhere('direccion', 'like', $like);
                });
            })
            ->when($request->estado === 'activo', fn ($query) => $query->where('activo', true))
            ->when($request->estado === 'inactivo', fn ($query) => $query->where('activo', false))
            ->when($request->filled('tipo'), fn ($query) => $query->where('tipo', $request->tipo))
            ->orderByDesc('activo')
            ->orderBy('nombre')
            ->paginate(20)
            ->withQueryString();

        $resumen = [
            'total' => Proveedor::count(),
            'activos' => Proveedor::where('activo', true)->count(),
            'inactivos' => Proveedor::where('activo', false)->count(),
            'mixtos' => Proveedor::where('tipo', 'mixto')->count(),
        ];

        return view('reciclaje.proveedores.index', compact('proveedores', 'resumen'));
    }

    public function create()
    {
        return view('reciclaje.proveedores.create', ['proveedor' => new Proveedor(['activo' => true])]);
    }

    public function store(Request $request)
    {
        $proveedor = Proveedor::create($this->validar($request));
        return redirect()->route('reciclaje.proveedores.show', $proveedor)->with('ok', 'Proveedor guardado correctamente.');
    }

    public function show(Proveedor $proveedor)
    {
        $boletasQuery = Boleta::query()->where(function ($q) use ($proveedor) {
            $q->where(function ($w) use ($proveedor) {
                $w->where('nombre_tipo', 'proveedor')->where('nombre_referencia_id', $proveedor->id);
            })->orWhere(function ($w) use ($proveedor) {
                $w->whereNull('nombre_referencia_id')->where('nombre', $proveedor->nombre);
            });
        });

        $boletas = (clone $boletasQuery)->orderByDesc('fecha')->limit(10)->get();
        $informes = InformeEstanon::where('proveedor_id', $proveedor->id)->orderByDesc('periodo')->limit(10)->get();
        $resumen = [
            'boletas' => (clone $boletasQuery)->count(),
            'recolecciones' => (clone $boletasQuery)->get()->filter(fn ($b) => $b->tieneEntrada())->count(),
            'informes' => InformeEstanon::where('proveedor_id', $proveedor->id)->count(),
        ];

        return view('reciclaje.proveedores.show', compact('proveedor', 'boletas', 'informes', 'resumen'));
    }

    public function edit(Proveedor $proveedor)
    {
        return view('reciclaje.proveedores.edit', compact('proveedor'));
    }

    public function update(Request $request, Proveedor $proveedor)
    {
        $proveedor->update($this->validar($request));
        return redirect()->route('reciclaje.proveedores.show', $proveedor)->with('ok', 'Proveedor actualizado.');
    }

    public function destroy(Proveedor $proveedor)
    {
        abort_unless(\App\Support\Reciclaje::esJefe(), 403, 'Solo el administrador puede eliminar.');

        $enUso = InformeEstanon::where('proveedor_id', $proveedor->id)->exists()
            || Boleta::query()->where(function ($q) use ($proveedor) {
                $q->where(function ($w) use ($proveedor) {
                    $w->where('nombre_tipo', 'proveedor')->where('nombre_referencia_id', $proveedor->id);
                })->orWhere('nombre', $proveedor->nombre);
            })->exists();

        if ($enUso) {
            return back()->with('error', 'No se puede eliminar porque el proveedor ya tiene boletas o informes. Puede marcarlo como inactivo.');
        }

        $proveedor->delete();
        return redirect()->route('reciclaje.proveedores.index')->with('ok', 'Proveedor eliminado.');
    }

    private function validar(Request $request): array
    {
        $data = $request->validate([
            'nombre' => 'required|string|max:255',
            'cedula' => 'nullable|string|max:50',
            'telefono' => 'nullable|string|max:50',
            'email' => 'nullable|email|max:255',
            'direccion' => 'nullable|string|max:255',
            'tipo' => 'nullable|in:metal,plastico,mixto',
            'notas' => 'nullable|string|max:2000',
            'activo' => 'nullable|boolean',
        ]);

        foreach (['nombre', 'cedula', 'telefono', 'email', 'direccion', 'tipo', 'notas'] as $campo) {
            if (array_key_exists($campo, $data) && is_string($data[$campo])) {
                $data[$campo] = trim($data[$campo]);
                if ($data[$campo] === '' && $campo !== 'nombre') $data[$campo] = null;
            }
        }
        $data['activo'] = $request->boolean('activo');
        return $data;
    }
}
