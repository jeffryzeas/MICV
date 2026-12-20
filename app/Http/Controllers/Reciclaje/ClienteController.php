<?php

namespace App\Http\Controllers\Reciclaje;

use App\Http\Controllers\Controller;

use App\Models\Reciclaje\Boleta;
use App\Models\Reciclaje\Certificado;
use App\Models\Reciclaje\Cliente;
use App\Models\Reciclaje\ClienteContacto;
use App\Models\Reciclaje\Despacho;
use App\Models\Reciclaje\OrdenTrabajo;
use Illuminate\Http\Request;

class ClienteController extends Controller
{
    public function index(Request $request)
    {
        $request->validate([
            'q' => 'nullable|string|max:120',
            'estado' => 'nullable|in:activo,inactivo',
        ]);

        $q = trim((string) $request->input('q', ''));
        $clientes = Cliente::query()
            ->when($q !== '', function ($query) use ($q) {
                $like = '%' . $q . '%';
                $query->where(function ($w) use ($like) {
                    $w->where('nombre', 'like', $like)
                        ->orWhere('contacto', 'like', $like)
                        ->orWhere('telefono', 'like', $like)
                        ->orWhere('email', 'like', $like)
                        ->orWhere('direccion', 'like', $like);
                });
            })
            ->when($request->estado === 'activo', fn ($query) => $query->where('activo', true))
            ->when($request->estado === 'inactivo', fn ($query) => $query->where('activo', false))
            ->orderByDesc('activo')
            ->orderBy('nombre')
            ->paginate(20)
            ->withQueryString();

        $resumen = [
            'total' => Cliente::count(),
            'activos' => Cliente::where('activo', true)->count(),
            'inactivos' => Cliente::where('activo', false)->count(),
            'conCorreo' => Cliente::whereNotNull('email')->where('email', '<>', '')->count(),
        ];

        return view('reciclaje.clientes.index', compact('clientes', 'resumen'));
    }

    public function create()
    {
        return view('reciclaje.clientes.create', ['cliente' => new Cliente(['activo' => true])]);
    }

    public function store(Request $request)
    {
        $cliente = Cliente::create($this->validar($request));
        $this->sincronizarContactos($request, $cliente);
        return redirect()->route('reciclaje.clientes.show', $cliente)->with('ok', 'Cliente guardado correctamente.');
    }

    public function show(Cliente $cliente)
    {
        $cliente->load('contactos');
        $ordenes = OrdenTrabajo::where(fn ($q) => $q->where('cliente_id',$cliente->id)->orWhere(fn($w)=>$w->whereNull('cliente_id')->where('cliente',$cliente->nombre)))->orderByDesc('fecha')->limit(8)->get();
        $despachos = Despacho::where(fn ($q) => $q->where('cliente_id',$cliente->id)->orWhere(fn($w)=>$w->whereNull('cliente_id')->where('cliente',$cliente->nombre)))->orderByDesc('fecha')->limit(8)->get();
        $boletas = Boleta::query()
            ->where(function ($q) use ($cliente) {
                $q->where(function ($w) use ($cliente) {
                    $w->where('nombre_tipo', 'cliente')->where('nombre_referencia_id', $cliente->id);
                })->orWhere(function ($w) use ($cliente) {
                    $w->whereNull('nombre_referencia_id')->where('nombre', $cliente->nombre);
                });
            })
            ->orderByDesc('fecha')->limit(8)->get();

        $resumen = [
            'ordenes' => OrdenTrabajo::where(fn ($q) => $q->where('cliente_id',$cliente->id)->orWhere(fn($w)=>$w->whereNull('cliente_id')->where('cliente',$cliente->nombre)))->count(),
            'despachos' => Despacho::where(fn ($q) => $q->where('cliente_id',$cliente->id)->orWhere(fn($w)=>$w->whereNull('cliente_id')->where('cliente',$cliente->nombre)))->count(),
            'boletas' => Boleta::query()->where(function ($q) use ($cliente) {
                $q->where(function ($w) use ($cliente) {
                    $w->where('nombre_tipo', 'cliente')->where('nombre_referencia_id', $cliente->id);
                })->orWhere(function ($w) use ($cliente) {
                    $w->whereNull('nombre_referencia_id')->where('nombre', $cliente->nombre);
                });
            })->count(),
        ];

        return view('reciclaje.clientes.show', compact('cliente', 'ordenes', 'despachos', 'boletas', 'resumen'));
    }

    public function edit(Cliente $cliente)
    {
        $cliente->load('contactos');
        return view('reciclaje.clientes.edit', compact('cliente'));
    }

    public function update(Request $request, Cliente $cliente)
    {
        $cliente->update($this->validar($request));
        $this->sincronizarContactos($request, $cliente);
        return redirect()->route('reciclaje.clientes.show', $cliente)->with('ok', 'Cliente actualizado.');
    }

    public function destroy(Cliente $cliente)
    {
        abort_unless(\App\Support\Reciclaje::esJefe(), 403, 'Solo el administrador puede eliminar.');

        $enUso = Despacho::where(fn ($q) => $q->where('cliente_id',$cliente->id)->orWhere('cliente',$cliente->nombre))->exists()
            || OrdenTrabajo::where(fn ($q) => $q->where('cliente_id',$cliente->id)->orWhere('cliente',$cliente->nombre))->exists()
            || Boleta::query()->where(function ($q) use ($cliente) {
                $q->where(function ($w) use ($cliente) {
                    $w->where('nombre_tipo', 'cliente')->where('nombre_referencia_id', $cliente->id);
                })->orWhere('nombre', $cliente->nombre);
            })->exists();

        if ($enUso) {
            return back()->with('error', 'No se puede eliminar porque el cliente ya tiene movimientos relacionados. Puede marcarlo como inactivo.');
        }

        $cliente->delete();
        return redirect()->route('reciclaje.clientes.index')->with('ok', 'Cliente eliminado.');
    }

    private function validar(Request $request): array
    {
        $data = $request->validate([
            'nombre' => 'required|string|max:255',
            'contacto' => 'nullable|string|max:255',
            'telefono' => 'nullable|string|max:50',
            'email' => 'nullable|email|max:255',
            'direccion' => 'nullable|string|max:255',
            'notas' => 'nullable|string|max:2000',
            'activo' => 'nullable|boolean',
            'contactos' => 'nullable|array|max:30',
            'contactos.*.id' => 'nullable|integer',
            'contactos.*.nombre' => 'nullable|string|max:255',
            'contactos.*.cargo' => 'nullable|string|max:120',
            'contactos.*.telefono' => 'nullable|string|max:50',
            'contactos.*.email' => 'nullable|email|max:255',
            'contactos.*.fecha_nacimiento' => 'nullable|date|before:today|after:1900-01-01',
            'contactos.*.puede_recibir' => 'nullable|boolean',
            'contactos.*.activo' => 'nullable|boolean',
        ]);

        foreach (['nombre', 'contacto', 'telefono', 'email', 'direccion', 'notas'] as $campo) {
            if (array_key_exists($campo, $data) && is_string($data[$campo])) {
                $data[$campo] = trim($data[$campo]);
                if ($data[$campo] === '' && $campo !== 'nombre') $data[$campo] = null;
            }
        }
        unset($data['contactos']);
        $data['activo'] = $request->boolean('activo');
        return $data;
    }

    private function sincronizarContactos(Request $request, Cliente $cliente): void
    {
        $principal = $cliente->contactos()->where('es_principal', true)->first();
        if ($cliente->contacto) {
            $datos = [
                'nombre' => $cliente->contacto,
                'cargo' => 'Contacto principal',
                'telefono' => $cliente->telefono,
                'email' => $cliente->email,
                'es_principal' => true,
                'puede_recibir' => true,
                'activo' => true,
            ];
            if ($principal) $principal->update($datos); else $cliente->contactos()->create($datos);
        } elseif ($principal) {
            $principal->update(['activo' => false, 'puede_recibir' => false]);
        }

        $idsConservados = [];
        foreach ($request->input('contactos', []) as $fila) {
            $nombre = trim((string) ($fila['nombre'] ?? ''));
            if ($nombre === '') continue;
            $id = isset($fila['id']) ? (int) $fila['id'] : null;
            $contacto = $id ? $cliente->contactos()->whereKey($id)->where('es_principal', false)->first() : null;
            $datos = [
                'nombre' => $nombre,
                'cargo' => trim((string) ($fila['cargo'] ?? '')) ?: null,
                'telefono' => trim((string) ($fila['telefono'] ?? '')) ?: null,
                'email' => trim((string) ($fila['email'] ?? '')) ?: null,
                'fecha_nacimiento' => ($fila['fecha_nacimiento'] ?? null) ?: null,
                'es_principal' => false,
                'puede_recibir' => !empty($fila['puede_recibir']),
                'activo' => !empty($fila['activo']),
            ];
            if ($contacto) { $contacto->update($datos); } else { $contacto = $cliente->contactos()->create($datos); }
            $idsConservados[] = $contacto->id;
        }

        $extrasQuitados = $cliente->contactos()->where('es_principal', false);
        if ($idsConservados) $extrasQuitados->whereNotIn('id', $idsConservados);
        $extrasQuitados->get()->each(function (ClienteContacto $contacto) {
            $enUso = Despacho::where('cliente_contacto_id', $contacto->id)->exists() || Certificado::where('recibido_cliente_contacto_id', $contacto->id)->exists();
            if ($enUso) $contacto->update(['activo' => false, 'puede_recibir' => false]); else $contacto->delete();
        });
    }
}

