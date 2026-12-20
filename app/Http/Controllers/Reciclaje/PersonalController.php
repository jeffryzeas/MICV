<?php

namespace App\Http\Controllers\Reciclaje;

use App\Http\Controllers\Controller;

use App\Models\Reciclaje\Boleta;
use App\Models\Reciclaje\Desecho;
use App\Models\Reciclaje\Despacho;
use App\Models\Reciclaje\InformeEstanon;
use App\Models\Reciclaje\InsumoMovimiento;
use App\Models\Reciclaje\OrdenTrabajo;
use App\Models\Reciclaje\Personal;
use App\Models\Reciclaje\PichingaMovimiento;
use App\Models\Reciclaje\PinturaEntrada;
use App\Models\Reciclaje\PinturaGasto;
use App\Models\Reciclaje\Solvente;
use App\Models\Reciclaje\SolventeConsumo;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class PersonalController extends Controller
{
    public function index(Request $request)
    {
        $request->validate([
            'q' => 'nullable|string|max:120',
            'estado' => 'nullable|in:activo,inactivo',
            'puesto' => ['nullable', Rule::in(array_keys(Personal::puestos()))],
        ]);

        $q = trim((string) $request->input('q', ''));

        $base = Personal::query()
            ->when($q !== '', function ($query) use ($q) {
                $like = '%' . $q . '%';
                $query->where(function ($w) use ($like) {
                    $w->where('nombre', 'like', $like)
                        ->orWhere('cedula', 'like', $like)
                        ->orWhere('telefono', 'like', $like)
                        ->orWhere('email', 'like', $like);
                });
            })
            ->when($request->estado === 'activo', fn ($query) => $query->where('activo', true))
            ->when($request->estado === 'inactivo', fn ($query) => $query->where('activo', false))
            ->when($request->filled('puesto'), fn ($query) => $query->conCargo($request->puesto));

        $personal = (clone $base)
            ->orderByDesc('activo')
            ->orderBy('nombre')
            ->paginate(20)
            ->withQueryString();

        $resumen = [
            'total' => Personal::count(),
            'activos' => Personal::where('activo', true)->count(),
            'inactivos' => Personal::where('activo', false)->count(),
            'sin_puesto' => Personal::query()->where(function ($q) { $q->whereNull('puestos')->orWhereJsonLength('puestos', 0); })->count(),
        ];

        $puestos = Personal::puestos();

        return view('reciclaje.personal.index', compact('personal', 'resumen', 'puestos'));
    }

    public function create()
    {
        return view('reciclaje.personal.create', ['persona' => new Personal(['activo' => true])]);
    }

    public function store(Request $request)
    {
        $persona = Personal::create($this->validar($request));

        return redirect()->route('reciclaje.personal.show', $persona)->with('ok', 'Personal guardado correctamente.');
    }

    public function show(Personal $persona)
    {
        $usos = $this->resumenUso($persona->nombre);
        $actividad = $this->actividadReciente($persona->nombre);
        $totalUsos = collect($usos)->sum();

        return view('reciclaje.personal.show', compact('persona', 'usos', 'actividad', 'totalUsos'));
    }

    public function edit(Personal $persona)
    {
        return view('reciclaje.personal.edit', compact('persona'));
    }

    public function update(Request $request, Personal $persona)
    {
        $nombreAnterior = $persona->nombre;
        $data = $this->validar($request, $persona);

        // No reescribimos documentos históricos si cambia el nombre. Esos
        // registros deben conservar exactamente quién figuraba en el momento.
        $persona->update($data);

        $mensaje = $nombreAnterior !== $persona->nombre
            ? 'Personal actualizado. Los documentos históricos conservan el nombre anterior con el que fueron registrados.'
            : 'Personal actualizado.';

        return redirect()->route('reciclaje.personal.show', $persona)->with('ok', $mensaje);
    }

    public function destroy(Personal $persona)
    {
        abort_unless(\App\Support\Reciclaje::esJefe(), 403, 'Solo el administrador puede eliminar.');

        $usos = $this->resumenUso($persona->nombre);
        $totalUsos = collect($usos)->sum();

        if ($totalUsos > 0) {
            if ($persona->activo) {
                $persona->update(['activo' => false]);
            }

            return redirect()->route('reciclaje.personal.show', $persona)->with(
                'ok',
                'La persona tiene historial en el sistema, por lo que no se eliminó. Se dejó como inactiva para conservar la trazabilidad.'
            );
        }

        $persona->delete();

        return redirect()->route('reciclaje.personal.index')->with('ok', 'Personal eliminado.');
    }

    private function validar(Request $request, ?Personal $persona = null): array
    {
        $data = $request->validate([
            'nombre'   => 'required|string|max:255',
            'cedula'   => [
                'nullable', 'string', 'max:50',
                Rule::unique('rec_personal', 'cedula')->where('cyber_id', \App\Support\Reciclaje::negocioId())->ignore($persona?->id),
            ],
            'puestos' => 'nullable|array',
            'puestos.*' => ['string', Rule::in(array_keys(Personal::puestos()))],
            'telefono' => 'nullable|string|max:50',
            'email'    => 'nullable|email|max:255',
            'fecha_nacimiento' => 'nullable|date|before:today|after:1900-01-01',
            'activo'   => 'nullable|boolean',
        ], [
            'cedula.unique' => 'Ya existe otra persona registrada con esa cédula.',
            'email.email' => 'El correo electrónico no tiene un formato válido.',
        ]);

        foreach (['nombre', 'cedula', 'telefono', 'email'] as $campo) {
            if (array_key_exists($campo, $data) && is_string($data[$campo])) {
                $data[$campo] = trim($data[$campo]);
                if ($data[$campo] === '' && $campo !== 'nombre') {
                    $data[$campo] = null;
                }
            }
        }

        $data['nombre'] = preg_replace('/\s+/u', ' ', $data['nombre']);
        if (!empty($data['email'])) {
            $data['email'] = Str::lower($data['email']);
        }
        $puestos = array_values(array_unique($request->input('puestos', [])));
        $data['puestos'] = $puestos ?: null;
        // Se conserva un puesto principal por compatibilidad con código histórico.
        $data['puesto'] = $puestos[0] ?? null;
        $data['activo'] = $request->boolean('activo');

        return $data;
    }

    /**
     * Cuenta dónde aparece una persona usando los campos históricos por nombre.
     * No modifica documentos anteriores y sirve también para proteger borrados.
     */
    private function resumenUso(string $nombre): array
    {
        return [
            'boletas' => Boleta::where(function ($q) use ($nombre) {
                $q->where('firma_reciclaje_nombre', $nombre)
                    ->orWhere('responsable', $nombre);
            })->count(),
            'informes' => InformeEstanon::where('aprobado_nombre', $nombre)->count(),
            'despachos' => Despacho::where(function ($q) use ($nombre) {
                $q->where('conductor', $nombre)
                    ->orWhere('firma_reciclaje', $nombre)
                    ->orWhere('firma_chofer', $nombre);
            })->count(),
            'ordenes' => OrdenTrabajo::where(function ($q) use ($nombre) {
                $q->where('responsable', $nombre)
                    ->orWhere('elaboro', $nombre)
                    ->orWhere('reviso', $nombre)
                    ->orWhere('aprobo', $nombre);
            })->count(),
            'solventes' => Solvente::where('responsable', $nombre)->count()
                + SolventeConsumo::where('persona', $nombre)->count(),
            'pintura' => PinturaGasto::where('responsable', $nombre)->count()
                + PinturaEntrada::where('responsable', $nombre)->count(),
            'insumos' => InsumoMovimiento::where('responsable', $nombre)->count(),
            'desechos' => Desecho::where('quien_saco', $nombre)->count(),
            'pichingas' => PichingaMovimiento::where('responsable', $nombre)->count(),
        ];
    }

    /** Últimos usos para la ficha de Personal. */
    private function actividadReciente(string $nombre)
    {
        $items = collect();

        Boleta::where(function ($q) use ($nombre) {
            $q->where('firma_reciclaje_nombre', $nombre)->orWhere('responsable', $nombre);
        })->latest('fecha')->limit(5)->get()->each(function ($r) use ($items) {
            $items->push([
                'fecha' => $r->fecha,
                'modulo' => 'Boletas',
                'detalle' => 'Boleta N.º ' . $r->numero,
                'url' => route('reciclaje.boletas.show', $r),
            ]);
        });

        InformeEstanon::where('aprobado_nombre', $nombre)->latest('fecha_informe')->limit(5)->get()->each(function ($r) use ($items) {
            $items->push([
                'fecha' => $r->fecha_informe,
                'modulo' => 'Informe Estañones',
                'detalle' => $r->codigo ?: ('Informe N.º ' . $r->numeroTexto()),
                'url' => route('reciclaje.informes-estanones.show', $r),
            ]);
        });

        Despacho::where(function ($q) use ($nombre) {
            $q->where('conductor', $nombre)
                ->orWhere('firma_reciclaje', $nombre)
                ->orWhere('firma_chofer', $nombre);
        })->latest('fecha')->limit(5)->get()->each(function ($r) use ($items) {
            $items->push([
                'fecha' => $r->fecha,
                'modulo' => 'Despachos',
                'detalle' => $r->numero ?: ('Despacho #' . $r->id),
                'url' => route('reciclaje.despachos.show', $r),
            ]);
        });

        OrdenTrabajo::where(function ($q) use ($nombre) {
            $q->where('responsable', $nombre)
                ->orWhere('elaboro', $nombre)
                ->orWhere('reviso', $nombre)
                ->orWhere('aprobo', $nombre);
        })->latest('fecha')->limit(5)->get()->each(function ($r) use ($items) {
            $items->push([
                'fecha' => $r->fecha,
                'modulo' => 'Órdenes',
                'detalle' => $r->numero ?: ('Orden #' . $r->id),
                'url' => route('reciclaje.ordenes.show', $r),
            ]);
        });

        Desecho::where('quien_saco', $nombre)->latest('fecha')->limit(5)->get()->each(function ($r) use ($items) {
            $items->push([
                'fecha' => $r->fecha,
                'modulo' => 'Desechos',
                'detalle' => $r->tipo_residuo ?: ('Registro #' . $r->id),
                'url' => route('reciclaje.desechos.index', ['q' => $r->id]),
            ]);
        });

        PichingaMovimiento::where('responsable', $nombre)->latest('fecha')->limit(5)->get()->each(function ($r) use ($items) {
            $items->push([
                'fecha' => $r->fecha,
                'modulo' => 'Pichingas',
                'detalle' => ucfirst($r->movimiento) . ' · ' . $r->tipo . ' · ' . $r->cantidad,
                'url' => route('reciclaje.pichingas.index', ['fecha' => optional($r->fecha)->format('Y-m-d')]),
            ]);
        });

        InsumoMovimiento::with('insumo')->where('responsable', $nombre)->latest('fecha')->limit(5)->get()->each(function ($r) use ($items) {
            $items->push([
                'fecha' => $r->fecha,
                'modulo' => 'Insumos',
                'detalle' => ucfirst($r->tipo) . ' · ' . ($r->insumo->nombre ?? 'Insumo') . ' · ' . $r->cantidad,
                'url' => $r->insumo_id ? route('reciclaje.insumos.show', $r->insumo_id) : null,
            ]);
        });

        PinturaGasto::with('pintura')->where('responsable', $nombre)->latest('fecha')->limit(5)->get()->each(function ($r) use ($items) {
            $items->push([
                'fecha' => $r->fecha,
                'modulo' => 'Pintura',
                'detalle' => 'Gasto · ' . ($r->pintura->nombre ?? 'Pintura') . ' · ' . $r->cubetas . ' cub.',
                'url' => $r->pintura_id ? route('reciclaje.pinturas.show', $r->pintura_id) : null,
            ]);
        });

        PinturaEntrada::with('pintura')->where('responsable', $nombre)->latest('fecha')->limit(5)->get()->each(function ($r) use ($items) {
            $items->push([
                'fecha' => $r->fecha,
                'modulo' => 'Pintura',
                'detalle' => 'Entrada · ' . ($r->pintura->nombre ?? 'Pintura') . ' · ' . $r->cubetas . ' cub.',
                'url' => $r->pintura_id ? route('reciclaje.pinturas.show', $r->pintura_id) : null,
            ]);
        });

        SolventeConsumo::with('solvente')->where('persona', $nombre)->latest('fecha')->limit(5)->get()->each(function ($r) use ($items) {
            $items->push([
                'fecha' => $r->fecha,
                'modulo' => 'Solventes',
                'detalle' => ($r->solvente->nombre ?? 'Solvente') . ' · ' . $r->galones . ' gal.',
                'url' => $r->solvente_id ? route('reciclaje.solventes.show', $r->solvente_id) : null,
            ]);
        });

        return $items
            ->sortByDesc(fn ($item) => optional($item['fecha'])->timestamp ?? 0)
            ->take(20)
            ->values();
    }
}
