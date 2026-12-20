<?php

namespace App\Http\Controllers\Reciclaje;

use App\Http\Controllers\Controller;

use App\Models\Reciclaje\Despacho;
use App\Models\Reciclaje\OrdenTrabajo;
use App\Models\Reciclaje\Certificado;
use App\Models\Reciclaje\Etiqueta;
use App\Models\Reciclaje\Cliente;
use App\Models\Reciclaje\Personal;
use App\Models\Reciclaje\Transporte;
use App\Models\Reciclaje\FirmaConfiguracion;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class DespachoController extends Controller
{
    public function index(\Illuminate\Http\Request $request)
    {
        $despachos = Despacho::with('ordenTrabajo')
            ->when($request->q, function ($qy) use ($request) {
                $t = '%' . $request->q . '%';
                $qy->where(fn ($w) => $w->where('numero', 'like', $t)->orWhere('codigo', 'like', $t)->orWhere('cliente', 'like', $t)->orWhere('factura', 'like', $t));
            })
            ->when($request->estado, fn ($qy) => $qy->where('estado', $request->estado))
            ->orderByDesc('id')->paginate(15)->withQueryString();
        return view('reciclaje.despachos.index', compact('despachos'));
    }

    public function create()
    {
        $despacho = new Despacho([
            'fecha'        => now(),
            'numero_viaje' => Despacho::siguienteViaje(),
        ]);

        return view('reciclaje.despachos.create', [
            'despacho' => $despacho,
            'clientes' => Cliente::with(['receptores' => fn ($q) => $q->where('activo', true)])
                ->where('activo', true)->orderBy('nombre')->get(),
            'transportes' => Transporte::where('activo', true)->orderBy('transportista')->get(),
        ]);
    }

    /**
     * El Despacho inicia el expediente. Genera OT + Certificado + Etiqueta.
     * La CANTIDAD no se pide aquí: se define al LLENAR (y de ahí pasa al certificado).
     */
    public function store(Request $request)
    {
        $data = $request->validate([
            'numero_viaje' => 'required|integer|min:1',
            'fecha' => 'required|date',
            'factura' => 'required|string|max:120',
            'orden_compra' => 'required|string|max:120',
            'cliente_id' => 'required|integer|exists:rec_clientes,id,cyber_id,'.\App\Support\Reciclaje::negocioId(),
            'cliente_contacto_id' => 'required|integer|exists:rec_cliente_contactos,id,cyber_id,'.\App\Support\Reciclaje::negocioId(),
            'transporte_id' => 'required|integer|exists:rec_transportes,id,cyber_id,'.\App\Support\Reciclaje::negocioId(),
            'tipo_envase' => 'required|in:metalico,plastico,ibc',
            'capacidad' => 'nullable|string|max:120',
        ]);

        $cliente = Cliente::findOrFail($data['cliente_id']);
        $recibe = $cliente->receptores()->whereKey($data['cliente_contacto_id'])->first();
        if (! $recibe) {
            return back()->withErrors(['cliente_contacto_id' => 'La persona que recibe debe estar activa y registrada dentro del cliente seleccionado.'])->withInput();
        }
        $transporte = Transporte::where('activo', true)->find($data['transporte_id']);
        if (! $transporte) {
            return back()->withErrors(['transporte_id' => 'Seleccione un transporte activo.'])->withInput();
        }

        $despacho = DB::transaction(function () use ($data, $cliente, $recibe, $transporte) {
            $viaje = (int) $data['numero_viaje'];
            $fecha = \Illuminate\Support\Carbon::parse($data['fecha']);
            $nCert = Certificado::siguienteSecuencia((int) $fecha->format('Y'));
            $cod = Certificado::construirCodigos($fecha, $viaje, $nCert);
            $nDesp = Despacho::siguienteSecuencia((int) $fecha->format('Y'));
            $codD = Despacho::construirCodigos($fecha, $viaje, $nDesp);

            $orden = OrdenTrabajo::create([
                'numero' => $cod['ot'], 'codigo' => $cod['ot_codigo'], 'secuencia' => $nCert,
                'fecha' => $fecha, 'cliente_id' => $cliente->id, 'cliente' => $cliente->nombre,
                'contacto' => $cliente->contacto, 'orden_compra' => $data['orden_compra'],
                'numero_viaje' => $viaje, 'codigo_lote' => $cod['lote'],
                'tipo_envase' => $data['tipo_envase'], 'capacidad' => $data['capacidad'] ?? null,
                'cantidad' => null, 'prioridad' => 'alta', 'estado' => 'pendiente',
                'responsable' => FirmaConfiguracion::nombre('orden', 'responsable'),
                'supervisor' => FirmaConfiguracion::nombre('orden', 'supervisor'),
                'elaboro' => FirmaConfiguracion::nombre('orden', 'elaboro'),
                'reviso' => FirmaConfiguracion::nombre('orden', 'reviso'),
                'aprobo' => FirmaConfiguracion::nombre('orden', 'aprobo'),
            ]);

            Certificado::create([
                'codigo' => $cod['codigo'], 'consecutivo' => $cod['consecutivo'], 'secuencia' => $nCert,
                'orden_trabajo_id' => $orden->id, 'cliente_id' => $cliente->id, 'cliente' => $cliente->nombre,
                'lote' => $cod['lote'], 'fecha_entrega' => $fecha,
                'tipo_envase' => OrdenTrabajo::tipoEnvaseTexto($orden->tipo_envase),
                'capacidad' => $orden->capacidad ?: '200 L', 'cantidad' => null,
                'declaracion' => 'Se certifica que el lote fue reacondicionado conforme a los procedimientos internos y cumple los requisitos de calidad.',
                // El Certificado lleva espacios de firma, no nombres impresos/configurados.
                'inspector' => null,
                'gerente' => null,
                'recibido_cliente_contacto_id' => $recibe->id,
                'recibido_cliente' => $recibe->nombre,
                'estado' => 'pendiente',
            ]);

            Etiqueta::create([
                'orden_trabajo_id' => $orden->id, 'fecha_entrega' => $fecha,
                // Antes fijo para una sola empresa: ahora el encargado y el nombre de cada recicladora.
                'proveedor' => \App\Support\Reciclaje::encargado(), 'empresa' => mb_strtoupper((string) \App\Models\Reciclaje\PerfilNegocio::actual()->nombre),
                'codigo_ot' => $cod['ot'], 'numero_lote' => $cod['lote'], 'calibre' => null,
            ]);

            return Despacho::create([
                'codigo' => $codD['codigo'], 'numero' => $codD['registro'], 'secuencia' => $nDesp,
                'numero_viaje' => $viaje, 'orden_trabajo_id' => $orden->id, 'fecha' => $fecha,
                'factura' => $data['factura'], 'orden_compra' => $data['orden_compra'],
                'cliente_id' => $cliente->id, 'cliente' => $cliente->nombre, 'contacto' => $cliente->contacto,
                'telefono' => $cliente->telefono, 'direccion_entrega' => $cliente->direccion,
                'cliente_contacto_id' => $recibe->id,
                'transporte_id' => $transporte->id, 'transportista' => $transporte->transportista,
                'conductor' => $transporte->conductor, 'placa' => $transporte->placa,
                'firma_reciclaje' => FirmaConfiguracion::nombre('despacho', 'firma_reciclaje'),
                'firma_chofer' => $transporte->conductor, 'firma_cliente' => $recibe->nombre,
                'estado' => 'parcial',
            ]);
        });

        return redirect()->route('reciclaje.despachos.show', $despacho)
            ->with('ok', 'Despacho creado. Se generaron la Orden de Trabajo, el Certificado y la Etiqueta.');
    }

    public function show(Despacho $despacho)
    {
        $despacho->load('ordenTrabajo.certificados', 'ordenTrabajo.etiquetas');
        return view('reciclaje.despachos.show', compact('despacho'));
    }

    /** LLENAR: solo la hoja 2 (verificación, cantidad, firmas, estado). Hoja 1 en vista. */
    public function llenar(Despacho $despacho)
    {
        $despacho->load('ordenTrabajo');
        return view('reciclaje.despachos.llenar', [
            'despacho' => $despacho,
            'firmantesReciclaje' => Personal::query()->where('activo', true)->conCargo('gerente')->orderBy('nombre')->get(),
        ]);
    }

    /** EDITAR: acceso total a todos los campos. */
    public function edit(Despacho $despacho)
    {
        $despacho->load('ordenTrabajo');
        $clientes = Cliente::with('receptores')->orderByDesc('activo')->orderBy('nombre')->get();
        $transportes = Transporte::query()
            ->where(function ($q) use ($despacho) {
                $q->where('activo', true);
                if ($despacho->transporte_id) {
                    $q->orWhere('id', $despacho->transporte_id);
                }
            })
            ->orderBy('transportista')->get();

        return view('reciclaje.despachos.edit', [
            'despacho' => $despacho, 'clientes' => $clientes, 'transportes' => $transportes,
            'firmantesReciclaje' => Personal::query()->where('activo', true)->conCargo('gerente')->orderBy('nombre')->get(),
        ]);
    }

    public function update(Request $request, Despacho $despacho)
    {
        $data = $request->validate([
            'numero_viaje' => 'nullable|integer|min:1', 'fecha' => 'nullable|date', 'hora_salida' => 'nullable',
            'factura' => 'nullable|string|max:120', 'orden_compra' => 'nullable|string|max:120',
            'cliente_id' => 'sometimes|required|integer|exists:rec_clientes,id,cyber_id,'.\App\Support\Reciclaje::negocioId(),
            'cliente_contacto_id' => 'sometimes|required|integer|exists:rec_cliente_contactos,id,cyber_id,'.\App\Support\Reciclaje::negocioId(),
            'transporte_id' => 'sometimes|required|integer|exists:rec_transportes,id,cyber_id,'.\App\Support\Reciclaje::negocioId(),
            'cantidad' => 'nullable|integer|min:0',
            'cantidad_comentario' => 'nullable|string|max:255',
            'firma_reciclaje' => 'nullable|string|max:255',
            'doc_certificado' => 'nullable|boolean',
            'estado' => 'required|in:parcial,completo',
        ]);

        if (array_key_exists('firma_reciclaje', $data) && $data['firma_reciclaje'] && $data['firma_reciclaje'] !== $despacho->firma_reciclaje) {
            $valido = Personal::query()->where('activo', true)->where('nombre', $data['firma_reciclaje'])->conCargo('gerente')->exists();
            if (!$valido) throw ValidationException::withMessages(['firma_reciclaje' => 'Seleccione personal activo con cargo Gerente General.']);
        }

        $cantidadPresente = $request->has('cantidad');
        $comentarioCantidadPresente = $request->has('cantidad_comentario');
        $cantidad = $data['cantidad'] ?? null;
        $cantidadComentario = $data['cantidad_comentario'] ?? null;
        unset($data['cantidad'], $data['cantidad_comentario']);
        $cantidadFinal = $cantidadPresente ? $cantidad : optional($despacho->ordenTrabajo)->cantidad;
        if ($data['estado'] === 'completo' && ($cantidadFinal === null || $cantidadFinal === '')) {
            return back()->withErrors(['cantidad' => 'Para marcar el despacho como TERMINADO, primero ingrese la cantidad entregada.'])->withInput();
        }

        if (!empty($data['cliente_id'])) {
            $cliente = Cliente::findOrFail($data['cliente_id']);
            $contactoId = $data['cliente_contacto_id'] ?? $despacho->cliente_contacto_id;
            $recibe = $cliente->receptores()->whereKey($contactoId)->first();
            if (!$recibe) return back()->withErrors(['cliente_contacto_id' => 'Seleccione una persona autorizada del cliente.'])->withInput();
            $data += [
                'cliente' => $cliente->nombre, 'contacto' => $cliente->contacto, 'telefono' => $cliente->telefono,
                'direccion_entrega' => $cliente->direccion, 'cliente_contacto_id' => $recibe->id, 'firma_cliente' => $recibe->nombre,
            ];
        } elseif (!empty($data['cliente_contacto_id'])) {
            $clienteId = $despacho->cliente_id;
            $recibe = $clienteId ? Cliente::find($clienteId)?->receptores()->whereKey($data['cliente_contacto_id'])->first() : null;
            if (!$recibe) return back()->withErrors(['cliente_contacto_id' => 'La persona seleccionada no pertenece al cliente del despacho.'])->withInput();
            $data['firma_cliente'] = $recibe->nombre;
        }

        if (!empty($data['transporte_id'])) {
            $transporte = Transporte::findOrFail($data['transporte_id']);
            $data['transportista'] = $transporte->transportista; $data['conductor'] = $transporte->conductor;
            $data['placa'] = $transporte->placa; $data['firma_chofer'] = $transporte->conductor;
        }

        $data['verificacion'] = $request->input('verificacion', $despacho->verificacion ?? []);
        // Tres estados reales: null = pendiente/sin marcar, true = Sí, false = No.
        // Si el usuario no toca esta opción, se conserva el valor anterior.
        $data['doc_certificado'] = $request->has('doc_certificado')
            ? $request->boolean('doc_certificado')
            : $despacho->doc_certificado;

        DB::transaction(function () use ($despacho, $data, $cantidad, $cantidadComentario, $cantidadPresente, $comentarioCantidadPresente, $request) {
            $despacho->update($data);
            $orden = $despacho->ordenTrabajo;
            if (!$orden) return;

            if ($request->filled('numero_viaje') || $request->filled('fecha')) {
                $orden->numero_viaje = $despacho->numero_viaje ?? $orden->numero_viaje;
                $orden->fecha = $despacho->fecha ?? $orden->fecha; $orden->save();
                $orden->actualizarCodigos(); $despacho->actualizarRegistro();
            }

            if ($request->filled('cliente_id')) {
                $orden->update(['cliente_id' => $despacho->cliente_id, 'cliente' => $despacho->cliente, 'contacto' => $despacho->contacto]);
                $orden->certificados()->update([
                    'cliente_id' => $despacho->cliente_id, 'cliente' => $despacho->cliente,
                    'recibido_cliente_contacto_id' => $despacho->cliente_contacto_id, 'recibido_cliente' => $despacho->firma_cliente,
                ]);
            } elseif ($request->filled('cliente_contacto_id')) {
                $orden->certificados()->update(['recibido_cliente_contacto_id' => $despacho->cliente_contacto_id, 'recibido_cliente' => $despacho->firma_cliente]);
            }

            if ($cantidadPresente || $comentarioCantidadPresente) {
                $orden->update([
                    'cantidad' => $cantidadPresente ? $cantidad : $orden->cantidad,
                    'cantidad_comentario' => $comentarioCantidadPresente ? $cantidadComentario : $orden->cantidad_comentario,
                ]);
                $orden->refresh();
                $orden->certificados()->update([
                    'cantidad' => $orden->cantidad,
                    'cantidad_comentario' => $orden->cantidad_comentario,
                ]);
            }
            if ($despacho->estado === 'completo') {
                // El Despacho puede terminar independientemente. La Orden de Trabajo
                // solo cambia a finalizada desde su botón explícito "Finalizar proceso".
                $orden->certificados()->update(['estado' => 'emitido']);
            }
        });

        return redirect()->route('reciclaje.despachos.show', $despacho)->with('ok', 'Despacho actualizado.');
    }


    public function destroy(Despacho $despacho)
    {
        abort_unless(\App\Support\Reciclaje::esJefe(), 403, 'Solo el administrador puede eliminar.');
        $despacho->delete();
        return redirect()->route('reciclaje.despachos.index')->with('ok', 'Despacho eliminado.');
    }

    /** Exporta los despachos a CSV (se abre en Excel). Respeta la búsqueda. */
    public function exportar(Request $request)
    {
        $despachos = Despacho::with('ordenTrabajo')
            ->when($request->q, function ($qy) use ($request) {
                $t = '%' . $request->q . '%';
                $qy->where(fn ($w) => $w->where('numero', 'like', $t)->orWhere('codigo', 'like', $t)->orWhere('cliente', 'like', $t)->orWhere('factura', 'like', $t));
            })
            ->when($request->estado, fn ($qy) => $qy->where('estado', $request->estado))
            ->orderByDesc('id')->get();

        // Excel profesional (antes CSV)
        $c = fn ($nombre, $ancho, $tipo = 'texto', $extra = []) => ['nombre' => $nombre, 'ancho' => $ancho, 'tipo' => $tipo] + $extra;
        $filas = $despachos->map(fn ($d) => [
            $d->numero, $d->codigo, $d->numero_viaje, optional($d->fecha)->toDateString(), $d->cliente, $d->factura, $d->orden_compra,
            $d->ordenTrabajo->numero ?? '', $d->ordenTrabajo->codigo_lote ?? '', $d->transportista, $d->conductor, $d->placa,
            $d->ordenTrabajo->cantidad ?? null, $d->ordenTrabajo->cantidad_comentario ?? '', $d->estado === 'completo' ? 'Terminado' : 'En ruta',
        ])->all();

        return app(\App\Services\Reciclaje\Excel::class)->descargar('Registros de despacho', null, [[
            'nombre' => 'Despachos', 'nota' => ($request->q ? 'Búsqueda «'.$request->q.'» · ' : '').($request->estado ? 'Estado: '.$request->estado : 'Todos los estados'), 'totales' => true,
            'columnas' => [$c('Registro', 16), $c('Código', 12), $c('Viaje', 8, 'entero'), $c('Fecha', 12, 'fecha'), $c('Cliente', 30, 'texto', ['ajustar' => true]), $c('Factura', 12),
                $c('Orden de compra', 14), $c('Orden de trabajo', 18), $c('Lote', 24), $c('Transportista', 22), $c('Conductor', 20), $c('Placa', 11),
                $c('Cantidad', 11, 'entero', ['total' => true]), $c('Comentario cantidad', 24, 'texto', ['ajustar' => true]), $c('Estado', 12)],
            'filas' => $filas,
        ]], 'despachos-'.date('Ymd').'.xlsx');
    }
}
