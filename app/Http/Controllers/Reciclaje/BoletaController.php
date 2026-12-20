<?php

namespace App\Http\Controllers\Reciclaje;

use App\Http\Controllers\Controller;

use App\Models\Reciclaje\Boleta;
use App\Models\Reciclaje\Cliente;
use App\Models\Reciclaje\Personal;
use App\Models\Reciclaje\Proveedor;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class BoletaController extends Controller
{
    public function index(Request $request)
    {
        [$desde, $hasta, $mesFiltro] = $this->rango($request);
        $request->validate(['q' => 'nullable|string|max:120']);

        $query = $this->consultaFiltrada($request, $desde, $hasta);
        $totalBoletas = (clone $query)->count();
        $boletas = $query->orderByDesc('fecha')->orderByDesc('id')->paginate(20)->withQueryString();

        return view('reciclaje.boletas.index', compact('boletas', 'desde', 'hasta', 'mesFiltro', 'totalBoletas'));
    }

    /** Reporte histórico: una boleta mixta puede contar como entrada y como salida. */
    public function reporte(Request $request)
    {
        [$desde, $hasta, $mesFiltro] = $this->rango($request);
        $request->validate([
            'proveedor' => 'nullable|string|max:255',
            'q' => 'nullable|string|max:120',
        ]);

        $base = $this->consultaFiltrada($request, $desde, $hasta);
        $todos = (clone $base)->orderBy('fecha')->orderBy('id')->get();
        [$resumen, $porProveedor] = $this->resumenBoletas($todos);

        $boletas = (clone $base)->orderByDesc('fecha')->orderByDesc('id')->paginate(25)->withQueryString();
        $proveedores = Proveedor::query()->orderBy('nombre')->pluck('nombre');

        return view('reciclaje.boletas.reporte', compact(
            'boletas', 'porProveedor', 'proveedores', 'resumen', 'desde', 'hasta', 'mesFiltro'
        ));
    }

    /** Excel de las boletas filtradas: resumen, detalle por envase y totales por cliente/proveedor y por tipo de envase. */
    public function excel(Request $request, \App\Services\Reciclaje\Excel $excel)
    {
        [$desde, $hasta] = $this->rango($request);
        $request->validate(['proveedor' => 'nullable|string|max:255', 'q' => 'nullable|string|max:120']);
        $boletas = $this->consultaFiltrada($request, $desde, $hasta)->orderBy('fecha')->orderBy('id')->get();

        $si = fn ($v) => is_bool($v) ? $v : (is_numeric($v) ? (int) $v === 1 : !in_array(mb_strtolower(trim((string) $v)), ['', '0', 'no', 'false'], true));
        $num = fn ($v) => is_numeric($v) ? (float) $v : null;
        $tipoNombre = fn (Boleta $b) => match ($b->nombre_tipo) { 'cliente' => 'Cliente', 'proveedor' => 'Proveedor', default => '' };
        $hojaBoletas = $detalle = [];
        $porNombre = $porTipo = [];
        foreach ($boletas as $b) {
            $rec = $ent = 0;
            $peso = 0.0;
            foreach ((array) ($b->detalles ?? []) as $d) {
                $cant = (int) ($d['cant'] ?? 0);
                $r = $si($d['recoleccion'] ?? null);
                $e = $si($d['entrega'] ?? null);
                $p = (float) ($num($d['peso'] ?? null) ?? 0);
                if (!$cant && !$p && !$r && !$e) {
                    continue; // fila vacía de la boleta impresa
                }
                $rec += $r ? $cant : 0;
                $ent += $e ? $cant : 0;
                $peso += $p;
                $mov = $r && $e ? 'Recolección y entrega' : ($r ? 'Recolección' : ($e ? 'Entrega' : '—'));
                $detalle[] = [$b->numero, optional($b->fecha)->toDateString(), $b->nombre, (string) ($d['item'] ?? ''), $cant ?: null, $mov, $p ?: null, trim((string) ($d['otro'] ?? ''))];
                $t = (string) ($d['item'] ?? 'Sin tipo');
                $porTipo[$t] ??= [$t, 0, 0, 0.0];
                $porTipo[$t][1] += $r ? $cant : 0;
                $porTipo[$t][2] += $e ? $cant : 0;
                $porTipo[$t][3] += $p;
            }
            $hojaBoletas[] = [$b->numero, optional($b->fecha)->toDateString(), $b->nombre, $tipoNombre($b), $b->direccion, $b->responsable,
                $b->tieneEntrada() ? 'Sí' : '—', $b->tieneSalida() ? 'Sí' : '—', $rec ?: null, $ent ?: null, $peso ?: null,
                trim($b->firma_reciclaje_nombre.' '.($b->firma_reciclaje_cedula ? '('.$b->firma_reciclaje_cedula.')' : '')),
                trim($b->firma_cliente_nombre.' '.($b->firma_cliente_cedula ? '('.$b->firma_cliente_cedula.')' : '')), $b->observaciones];
            $k = $b->nombre ?: '—';
            $porNombre[$k] ??= [$k, $tipoNombre($b), 0, 0, 0, 0, 0, 0.0];
            $porNombre[$k][2]++;
            $porNombre[$k][3] += $b->tieneEntrada() ? 1 : 0;
            $porNombre[$k][4] += $b->tieneSalida() ? 1 : 0;
            $porNombre[$k][5] += $rec;
            $porNombre[$k][6] += $ent;
            $porNombre[$k][7] += $peso;
        }
        usort($porNombre, fn ($a, $b) => $b[2] <=> $a[2]);
        usort($porTipo, fn ($a, $b) => ($b[1] + $b[2]) <=> ($a[1] + $a[2]));
        $c = fn ($nombre, $ancho, $tipo = 'texto', $extra = []) => ['nombre' => $nombre, 'ancho' => $ancho, 'tipo' => $tipo] + $extra;
        $periodo = \Illuminate\Support\Carbon::parse($desde)->format('d/m/Y').' al '.\Illuminate\Support\Carbon::parse($hasta)->format('d/m/Y')
            .($request->filled('proveedor') ? ' · '.$request->proveedor : '').($request->filled('q') ? ' · búsqueda «'.$request->q.'»' : '');

        return $excel->descargar('Boletas de requisición', $periodo, [
            ['nombre' => 'Boletas', 'nota' => 'Una fila por boleta. Recolección = entrada · Entrega = salida.', 'totales' => true, 'resaltar' => [6, 7],
                'columnas' => [$c('N.º', 10, 'texto', ['centrar' => true]), $c('Fecha', 12, 'fecha'), $c('Nombre', 30, 'texto', ['ajustar' => true]), $c('Tipo', 11), $c('Dirección', 26, 'texto', ['ajustar' => true]),
                    $c('Responsable', 20), $c('Recolección', 12, 'texto', ['centrar' => true]), $c('Entrega', 10, 'texto', ['centrar' => true]), $c('Envases recolectados', 14, 'entero', ['total' => true]),
                    $c('Envases entregados', 14, 'entero', ['total' => true]), $c('Peso (kg)', 13, 'peso', ['total' => true]), $c('Firma reciclaje', 24), $c('Firma cliente / proveedor', 24), $c('Observaciones', 34, 'texto', ['ajustar' => true])],
                'filas' => $hojaBoletas],
            ['nombre' => 'Detalle de envases', 'nota' => 'Una fila por envase anotado en cada boleta.', 'totales' => true,
                'columnas' => [$c('Boleta', 10, 'texto', ['centrar' => true]), $c('Fecha', 12, 'fecha'), $c('Nombre', 30, 'texto', ['ajustar' => true]), $c('Tipo de envase', 36, 'texto', ['ajustar' => true]),
                    $c('Cantidad', 11, 'entero', ['total' => true]), $c('Movimiento', 20), $c('Peso (kg)', 13, 'peso', ['total' => true]), $c('Comentario', 30, 'texto', ['ajustar' => true])],
                'filas' => $detalle],
            ['nombre' => 'Por cliente o proveedor', 'nota' => 'Totales del período por nombre.', 'totales' => true,
                'columnas' => [$c('Nombre', 34, 'texto', ['ajustar' => true]), $c('Tipo', 11), $c('Boletas', 10, 'entero', ['total' => true]), $c('Con recolección', 13, 'entero', ['total' => true]),
                    $c('Con entrega', 12, 'entero', ['total' => true]), $c('Envases recolectados', 14, 'entero', ['total' => true]), $c('Envases entregados', 14, 'entero', ['total' => true]), $c('Peso (kg)', 13, 'peso', ['total' => true])],
                'filas' => array_values($porNombre)],
            ['nombre' => 'Por tipo de envase', 'nota' => 'Cuántos envases de cada tipo se recolectaron y se entregaron.', 'totales' => true,
                'columnas' => [$c('Tipo de envase', 40, 'texto', ['ajustar' => true]), $c('Recolectados', 13, 'entero', ['total' => true]), $c('Entregados', 13, 'entero', ['total' => true]), $c('Peso (kg)', 13, 'peso', ['total' => true])],
                'filas' => array_values($porTipo)],
        ], 'boletas-'.$desde.'-a-'.$hasta.'.xlsx');
    }

    /** PDF vertical del reporte filtrado de boletas. */
    public function reportePdf(Request $request)
    {
        [$desde, $hasta] = $this->rango($request);
        $request->validate([
            'proveedor' => 'nullable|string|max:255',
            'q' => 'nullable|string|max:120',
        ]);

        $base = $this->consultaFiltrada($request, $desde, $hasta);
        $boletas = (clone $base)->orderBy('fecha')->orderBy('id')->get();
        [$resumen, $porProveedor] = $this->resumenBoletas($boletas);

        // PDF con Chromium (antes mPDF)
        $html = \App\Services\Reciclaje\Pdf::documento(view('reciclaje.pdf.informe_boletas', compact(
            'boletas', 'porProveedor', 'resumen', 'desde', 'hasta'
        ))->render(), '', 'Reporte de boletas ' . $desde . ' a ' . $hasta);

        $nombre = 'reporte-boletas-' . $desde . '-a-' . $hasta . '.pdf';
        return app(\App\Services\Reciclaje\Pdf::class)->respuesta($html, $nombre, ['formato' => 'a4', 'orientacion' => 'portrait', 'margen' => ['top' => '12mm', 'right' => '11mm', 'bottom' => '12mm', 'left' => '11mm'], 'pie' => null]);
    }

    public function create()
    {
        $boleta = new Boleta(['numero' => Boleta::siguienteNumero(), 'fecha' => now()]);
        return view('reciclaje.boletas.create', array_merge(compact('boleta'), $this->catalogosBoleta($boleta)));
    }

    public function store(Request $request)
    {
        [$data, $detalles] = $this->prepararDatos($request);
        $data['detalles'] = $detalles;
        Boleta::create($data);

        return redirect()->route('reciclaje.boletas.index')->with('ok', 'Boleta registrada correctamente.');
    }

    public function show(Boleta $boleta)
    {
        return view('reciclaje.boletas.show', compact('boleta'));
    }

    /** Vista invisible de captura con loading; la descarga ocurre sin abandonar la pantalla actual. */
    /** Boleta individual: el mismo diseño de la pantalla, en PDF con Chromium (antes captura de pantalla). */
    public function pdf(Boleta $boleta)
    {
        $html = \App\Services\Reciclaje\Pdf::documento(
            '<div style="width:816px;padding:20px;box-sizing:border-box">'.view('reciclaje.boletas._documento', ['boleta' => $boleta, 'modoPdf' => true])->render().'</div>',
            '@page{size:8.5in 11in;margin:0}', 'Boleta '.$boleta->numero);

        return app(\App\Services\Reciclaje\Pdf::class)->respuesta($html, 'boleta-'.$boleta->numero.'.pdf', ['css_page' => true]);
    }

    public function edit(Boleta $boleta)
    {
        return view('reciclaje.boletas.edit', array_merge(compact('boleta'), $this->catalogosBoleta($boleta)));
    }

    public function update(Request $request, Boleta $boleta)
    {
        [$data, $detalles] = $this->prepararDatos($request, $boleta);
        $data['detalles'] = $detalles;
        $boleta->update($data);

        return redirect()->route('reciclaje.boletas.show', $boleta)->with('ok', 'Boleta actualizada.');
    }

    public function destroy(Boleta $boleta)
    {
        abort_unless(\App\Support\Reciclaje::esJefe(), 403, 'Solo el administrador puede eliminar.');
        $boleta->delete();
        return redirect()->route('reciclaje.boletas.index')->with('ok', 'Boleta eliminada.');
    }

    private function prepararDatos(Request $request, ?Boleta $boleta = null): array
    {
        $id = $boleta?->id;
        $request->validate([
            'numero' => ['required', 'string', 'max:20', Rule::unique('rec_boletas', 'numero')->where('cyber_id', \App\Support\Reciclaje::negocioId())->ignore($id)],
            'fecha' => 'required|date',
            'nombre_tipo' => 'required|in:cliente,proveedor',
            'nombre_id' => 'required|integer',
            'direccion' => 'nullable|string|max:255',
            'responsable' => 'nullable|string|max:255',
            'observaciones' => 'nullable|string|max:1000',
            'firma_reciclaje_personal_id' => 'required|integer|exists:rec_personal,id,cyber_id,'.\App\Support\Reciclaje::negocioId(),
            'firma_cliente_tipo' => 'required|in:cliente,proveedor,otro',
            'firma_cliente_id' => 'nullable|integer',
            'firma_cliente_otro_nombre' => 'nullable|string|max:255',
            'firma_cliente_otro_cedula' => 'nullable|string|max:80',
            'item' => 'nullable|array|max:80',
            'item.*' => ['nullable', 'string', 'max:150', Rule::in(Boleta::tiposEnvase())],
            'cant' => 'nullable|array|max:80',
            'cant.*' => 'nullable|integer|min:1|max:999999',
            'entrega' => 'nullable|array|max:80',
            'entrega.*' => 'nullable|boolean',
            'recoleccion' => 'nullable|array|max:80',
            'recoleccion.*' => 'nullable|boolean',
            'peso' => 'nullable|array|max:80',
            'peso.*' => 'nullable|numeric|min:0.01|max:99999999.99',
            'otro' => 'nullable|array|max:80',
            'otro.*' => 'nullable|string|max:150',
        ]);

        [$nombreBoleta, $direccionBoleta] = $this->resolverNombreBoleta($request);
        $persona = Personal::findOrFail((int) $request->firma_reciclaje_personal_id);
        [$firmaClienteNombre, $firmaClienteCedula] = $this->resolverFirmaCliente($request);

        $detalles = $this->armarDetalles($request);
        $this->validarQueTengaDetalle($detalles);

        $hayEntrada = collect($detalles)->contains(fn ($d) => (bool) ($d['recoleccion'] ?? false));
        $haySalida = collect($detalles)->contains(fn ($d) => (bool) ($d['entrega'] ?? false));

        $data = [
            'numero' => trim((string) $request->numero),
            'nombre' => $nombreBoleta,
            'nombre_tipo' => $request->input('nombre_tipo'),
            'nombre_referencia_id' => (int) $request->input('nombre_id'),
            'direccion' => $this->textoDetalle($request->direccion) ?? $direccionBoleta,
            'fecha' => $request->fecha,
            'responsable' => $this->textoDetalle($request->responsable),
            // Campo heredado de la BD. Ya no se usa para la lógica ni reportes.
            'movimiento' => $hayEntrada ? 'entrada' : 'salida',
            'firma_reciclaje_nombre' => $persona->nombre,
            'firma_reciclaje_cedula' => $persona->cedula,
            'firma_cliente_nombre' => $firmaClienteNombre,
            'firma_cliente_cedula' => $firmaClienteCedula,
            'observaciones' => $this->textoDetalle($request->observaciones),
        ];

        if (! $hayEntrada && ! $haySalida) {
            throw ValidationException::withMessages([
                'entrega' => 'Debe marcar Entrega o Recolección en al menos una fila.',
            ]);
        }

        return [$data, $detalles];
    }

    private function resolverNombreBoleta(Request $request): array
    {
        $tipo = $request->input('nombre_tipo');
        $id = (int) $request->input('nombre_id');

        if ($tipo === 'proveedor') {
            $registro = Proveedor::find($id);
            if (! $registro) {
                throw ValidationException::withMessages(['nombre_id' => 'Seleccione un proveedor válido para el nombre de la boleta.']);
            }
            return [$registro->nombre, $registro->direccion];
        }

        $registro = Cliente::find($id);
        if (! $registro) {
            throw ValidationException::withMessages(['nombre_id' => 'Seleccione un cliente válido para el nombre de la boleta.']);
        }

        return [$registro->nombre, $registro->direccion];
    }

    private function resolverFirmaCliente(Request $request): array
    {
        $tipo = $request->firma_cliente_tipo;
        if ($tipo === 'otro') {
            $nombre = $this->textoDetalle($request->firma_cliente_otro_nombre);
            if (! $nombre) {
                throw ValidationException::withMessages(['firma_cliente_otro_nombre' => 'Escriba el nombre de la persona cuando selecciona Otro.']);
            }
            return [$nombre, $this->textoDetalle($request->firma_cliente_otro_cedula)];
        }

        if (! $request->filled('firma_cliente_id')) {
            throw ValidationException::withMessages(['firma_cliente_id' => 'Seleccione el cliente o proveedor que firma.']);
        }

        if ($tipo === 'proveedor') {
            $registro = Proveedor::find($request->firma_cliente_id);
            if (! $registro) throw ValidationException::withMessages(['firma_cliente_id' => 'El proveedor seleccionado no existe.']);
            return [$registro->nombre, $registro->cedula];
        }

        $registro = Cliente::find($request->firma_cliente_id);
        if (! $registro) throw ValidationException::withMessages(['firma_cliente_id' => 'El cliente seleccionado no existe.']);
        return [$registro->contacto ?: $registro->nombre, null];
    }

    /** Guarda filas base y filas extra. Entrega/Recolección son booleanos. */
    private function armarDetalles(Request $request): array
    {
        $items = $request->input('item', []);
        $detalles = [];
        $errores = [];

        foreach ($items as $i => $tipo) {
            $tipo = $this->textoDetalle($tipo);
            if (! $tipo) continue;

            $cant = $request->input("cant.$i");
            $entrega = $request->boolean("entrega.$i");
            $recoleccion = $request->boolean("recoleccion.$i");
            $peso = $request->input("peso.$i");
            $otro = $this->textoDetalle($request->input("otro.$i"));

            $hayDatos = !($cant === null || $cant === '') || $entrega || $recoleccion
                || !($peso === null || $peso === '') || $otro !== null;
            if (! $hayDatos) continue;

            if (! $entrega && ! $recoleccion) {
                $errores["entrega.$i"] = 'En la fila ' . ((int) $i + 1) . ' marque Entrega, Recolección o ambas.';
            }
            if ($cant === null || $cant === '') {
                $errores["cant.$i"] = 'Indique la cantidad de la fila ' . ((int) $i + 1) . '.';
            }

            $detalles[] = [
                'item' => $tipo,
                'cant' => ($cant === null || $cant === '') ? null : (int) $cant,
                'entrega' => $entrega,
                'recoleccion' => $recoleccion,
                'peso' => ($peso === null || $peso === '') ? null : (float) $peso,
                'otro' => $otro,
            ];
        }

        if ($errores) throw ValidationException::withMessages($errores);
        return $detalles;
    }

    private function validarQueTengaDetalle(array $detalles): void
    {
        if ($detalles === []) {
            throw ValidationException::withMessages(['cant' => 'La boleta debe contener al menos una fila con cantidad y operación marcada.']);
        }
    }

    private function textoDetalle($valor): ?string
    {
        if ($valor === null) return null;
        $valor = trim((string) $valor);
        return $valor === '' ? null : $valor;
    }

    private function catalogosBoleta(Boleta $boleta): array
    {
        $proveedores = Proveedor::query()->orderByDesc('activo')->orderBy('nombre')->get(['id','nombre','cedula','direccion','activo']);
        $personal = Personal::query()->orderByDesc('activo')->orderBy('nombre')->get(['id','nombre','cedula','activo']);
        $clientes = Cliente::query()->orderByDesc('activo')->orderBy('nombre')->get(['id','nombre','contacto','activo']);

        $proveedorSeleccionado = null;
        $clienteSeleccionado = null;
        if ($boleta->exists && $boleta->nombre_tipo === 'proveedor' && $boleta->nombre_referencia_id) {
            $proveedorSeleccionado = $boleta->nombre_referencia_id;
        } elseif ($boleta->exists && $boleta->nombre_tipo === 'cliente' && $boleta->nombre_referencia_id) {
            $clienteSeleccionado = $boleta->nombre_referencia_id;
        } else {
            $proveedorSeleccionado = $proveedores->firstWhere('nombre', $boleta->nombre)?->id;
            $clienteSeleccionado = $clientes->firstWhere('nombre', $boleta->nombre)?->id;
            if (! $clienteSeleccionado) {
                $clienteSeleccionado = $clientes->first(fn ($c) => ($c->contacto ?: $c->nombre) === $boleta->nombre)?->id;
            }
        }
        $nombreTipo = $proveedorSeleccionado ? 'proveedor' : 'cliente';
        $nombreIdSeleccionado = $proveedorSeleccionado ?: $clienteSeleccionado;

        $personalSeleccionado = $personal->first(function ($p) use ($boleta) {
            return $p->nombre === $boleta->firma_reciclaje_nombre
                && (!$boleta->firma_reciclaje_cedula || $p->cedula === $boleta->firma_reciclaje_cedula);
        })?->id;

        $firmaClienteTipo = 'otro';
        $firmaClienteId = null;
        if ($boleta->exists && $boleta->firma_cliente_nombre) {
            $prov = $proveedores->first(function ($p) use ($boleta) {
                return $p->nombre === $boleta->firma_cliente_nombre
                    && (!$boleta->firma_cliente_cedula || $p->cedula === $boleta->firma_cliente_cedula);
            });
            if ($prov) {
                $firmaClienteTipo = 'proveedor';
                $firmaClienteId = $prov->id;
            } else {
                $cli = $clientes->first(fn ($c) => ($c->contacto ?: $c->nombre) === $boleta->firma_cliente_nombre);
                if ($cli) {
                    $firmaClienteTipo = 'cliente';
                    $firmaClienteId = $cli->id;
                }
            }
        } elseif (! $boleta->exists) {
            $firmaClienteTipo = 'proveedor';
        }

        return compact(
            'proveedores', 'personal', 'clientes', 'proveedorSeleccionado', 'clienteSeleccionado',
            'nombreTipo', 'nombreIdSeleccionado', 'personalSeleccionado', 'firmaClienteTipo', 'firmaClienteId'
        );
    }

    private function resumenBoletas($boletas): array
    {
        $resumen = [
            'total' => $boletas->count(),
            'entradas' => $boletas->filter(fn (Boleta $b) => $b->tieneEntrada())->count(),
            'salidas' => $boletas->filter(fn (Boleta $b) => $b->tieneSalida())->count(),
            'mixtas' => $boletas->filter(fn (Boleta $b) => $b->tieneEntrada() && $b->tieneSalida())->count(),
        ];

        $porProveedor = $boletas->groupBy(fn ($b) => $b->nombre ?: '—')->map(function ($grupo, $nombre) {
            return (object) [
                'nombre' => $nombre,
                'total' => $grupo->count(),
                'entradas' => $grupo->filter(fn (Boleta $b) => $b->tieneEntrada())->count(),
                'salidas' => $grupo->filter(fn (Boleta $b) => $b->tieneSalida())->count(),
            ];
        })->sortByDesc('total')->values();

        return [$resumen, $porProveedor];
    }

    /** Mes actual por defecto; acepta el filtro antiguo por mes y rango manual. */
    private function rango(Request $request): array
    {
        $request->validate([
            'mes' => 'nullable|date_format:Y-m',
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
            throw ValidationException::withMessages(['hasta' => 'La fecha final debe ser igual o posterior a la fecha inicial.']);
        }
        return [$desde, $hasta, $mesFiltro];
    }

    private function consultaFiltrada(Request $request, string $desde, string $hasta)
    {
        $busqueda = trim((string) $request->input('q', ''));
        return Boleta::query()
            ->whereBetween('fecha', [$desde, $hasta])
            ->when($busqueda !== '', function ($qy) use ($busqueda) {
                $t = '%' . $busqueda . '%';
                $qy->where(function ($w) use ($t) {
                    $w->where('numero', 'like', $t)
                        ->orWhere('nombre', 'like', $t)
                        ->orWhere('direccion', 'like', $t)
                        ->orWhere('responsable', 'like', $t)
                        ->orWhere('observaciones', 'like', $t);
                });
            })
            ->when($request->filled('proveedor'), fn ($qy) => $qy->where('nombre', $request->proveedor));
    }

}

