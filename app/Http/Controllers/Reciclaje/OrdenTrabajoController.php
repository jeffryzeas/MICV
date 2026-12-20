<?php

namespace App\Http\Controllers\Reciclaje;

use App\Http\Controllers\Controller;

use App\Models\Reciclaje\OrdenTrabajo;
use App\Models\Reciclaje\Personal;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

class OrdenTrabajoController extends Controller
{
    public function index(Request $request)
    {
        $tieneCodigo = Schema::hasColumn('rec_ordenes_trabajo', 'codigo');
        $ordenes = OrdenTrabajo::query()
            ->when($request->q, function ($qy) use ($request, $tieneCodigo) {
                $t = '%' . $request->q . '%';
                $qy->where(function ($w) use ($t, $tieneCodigo) {
                    $w->where('numero', 'like', $t)
                        ->when($tieneCodigo, fn ($q) => $q->orWhere('codigo', 'like', $t))
                        ->orWhere('cliente', 'like', $t)
                        ->orWhere('codigo_lote', 'like', $t);
                });
            })
            ->when($request->estado, fn ($qy) => $qy->where('estado', $request->estado))
            ->orderByDesc('id')->paginate(15)->withQueryString();
        return view('reciclaje.ordenes.index', compact('ordenes'));
    }

    // La OT NO se crea manualmente: siempre nace de un Despacho.

    public function show(OrdenTrabajo $orden)
    {
        $orden->load('despachos', 'certificados', 'etiquetas');
        return view('reciclaje.ordenes.show', compact('orden'));
    }

    public function edit(OrdenTrabajo $orden)
    {
        return view('reciclaje.ordenes.edit', [
            'orden' => $orden,
            'responsables' => Personal::query()->where('activo', true)->conCargo('responsable_proceso')->orderBy('nombre')->get(),
            'supervisores' => Personal::query()->where('activo', true)->conCargo('supervisor')->orderBy('nombre')->get(),
            'operadores' => Personal::query()->where('activo', true)->conCargo('operador')->orderBy('nombre')->get(),
            'inspectores' => Personal::query()->where('activo', true)->conCargo('inspector')->orderBy('nombre')->get(),
        ]);
    }

    public function update(Request $request, OrdenTrabajo $orden)
    {
        $data = $this->validar($request);
        $this->validarCargo($data['responsable'] ?? null, 'responsable_proceso', $orden->responsable, 'responsable');
        $this->validarCargo($data['supervisor'] ?? null, 'supervisor', $orden->supervisor, 'supervisor');
        $this->validarCargo($data['elaboro'] ?? null, 'operador', $orden->elaboro, 'elaboro');
        $this->validarCargo($data['reviso'] ?? null, 'inspector', $orden->reviso, 'reviso');
        $this->validarCargo($data['aprobo'] ?? null, 'supervisor', $orden->aprobo, 'aprobo');
        $data['cliente'] = $orden->cliente;
        $data['contacto'] = $orden->contacto;
        $data = array_merge($data, $this->extras($request));
        unset($data['codigo_lote'], $data['estado']); // código y estado no se escriben a mano

        $fechaAnterior = optional($orden->fecha)->format('Y-m-d');
        $viajeAnterior = $orden->numero_viaje;
        $orden->update($data);

        // La cantidad entregada es la misma que utiliza el Certificado vinculado.
        // Número y comentario se mantienen en columnas separadas.
        if (array_key_exists('cantidad', $data) || array_key_exists('cantidad_comentario', $data)) {
            $orden->certificados()->update([
                'cantidad' => $orden->cantidad,
                'cantidad_comentario' => $orden->cantidad_comentario,
            ]);
        }

        // Guardar cambios NO finaliza la OT. Solo reconstruimos códigos si
        // realmente cambió la fecha o el número de viaje.
        $fechaNueva = optional($orden->fresh()->fecha)->format('Y-m-d');
        if ((string) $viajeAnterior !== (string) $orden->numero_viaje || $fechaAnterior !== $fechaNueva) {
            $orden->actualizarCodigos();
        }

        return redirect()->route('reciclaje.ordenes.edit', $orden)->with('ok', 'Cambios guardados. La Orden continúa '.($orden->estado === 'pendiente' ? 'pendiente hasta que pulses Finalizar proceso.' : 'con estado '.ucfirst($orden->estado).'.'));
    }

    /** Finaliza explícitamente la Orden. Guardar cambios nunca cambia el estado. */
    public function finalizar(OrdenTrabajo $orden)
    {
        if ($orden->estado === 'finalizada') {
            return redirect()->route('reciclaje.ordenes.show', $orden)->with('ok', 'La Orden de Trabajo ya está finalizada.');
        }
        if ($orden->estado === 'archivada') {
            return back()->withErrors(['estado' => 'Una Orden archivada no puede finalizarse directamente.']);
        }

        $requeridos = [
            'responsable' => 'Responsable del Proceso',
            'supervisor' => 'Supervisor',
            'elaboro' => 'Elaboró (Operador)',
            'reviso' => 'Revisó (Inspector)',
            'aprobo' => 'Aprobó (Supervisor)',
        ];
        $faltan = [];
        foreach ($requeridos as $campo => $etiqueta) {
            if (! trim((string) $orden->{$campo})) $faltan[] = $etiqueta;
        }
        if ($faltan) {
            throw ValidationException::withMessages([
                'finalizar' => 'Antes de finalizar seleccione: '.implode(', ', $faltan).'.',
            ]);
        }

        $orden->update(['estado' => 'finalizada']);
        return redirect()->route('reciclaje.ordenes.show', $orden)->with('ok', 'Proceso finalizado. La Orden de Trabajo quedó marcada como Finalizada.');
    }

    public function destroy(OrdenTrabajo $orden)
    {
        abort_unless(\App\Support\Reciclaje::esJefe(), 403, 'Solo el administrador puede eliminar.');
        $orden->delete();
        return redirect()->route('reciclaje.ordenes.index')->with('ok', 'Orden de Trabajo eliminada.');
    }

    private function validar(Request $request): array
    {
        return $request->validate([
            'numero_viaje'     => 'nullable|integer|min:1',
            'fecha'            => 'nullable|date',
            'cliente'          => 'required|string',
            'contacto'         => 'nullable|string',
            'orden_compra'     => 'nullable|string',
            'responsable'      => 'nullable|string',
            'supervisor'       => 'nullable|string',
            'prioridad'        => 'required|in:alta,media,baja',
            'codigo_lote'      => 'nullable|string',
            'tipo_envase'      => 'required|in:metalico,plastico,ibc',
            'capacidad'        => 'nullable|string',
            'cant_procedencia'            => 'nullable|integer|min:0',
            'cant_procedencia_comentario' => 'nullable|string|max:255',
            'cant_procesar'               => 'nullable|integer|min:0',
            'cant_procesar_comentario'    => 'nullable|string|max:255',
            'cantidad'                    => 'nullable|integer|min:0',
            'cantidad_comentario'         => 'nullable|string|max:255',
            'presion_aire'     => 'nullable|string',
            'pintura'          => 'nullable|string',
            'thinner'          => 'nullable|string',
            'hora_inicio'      => 'nullable',
            'hora_fin'         => 'nullable',
            'elaboro'          => 'nullable|string',
            'reviso'           => 'nullable|string',
            'aprobo'           => 'nullable|string',
            'observacion_servicios' => 'nullable|string',
        ]);
    }

    private function validarCargo(?string $nombre, string $cargo, ?string $historico, string $campo): void
    {
        if (!$nombre || $nombre === $historico) return;
        $valido = Personal::query()->where('activo', true)->where('nombre', $nombre)->conCargo($cargo)->exists();
        if (!$valido) {
            throw ValidationException::withMessages([$campo => 'La persona seleccionada no tiene el cargo requerido: '.(Personal::puestos()[$cargo] ?? $cargo).'.']);
        }
    }

    private function extras(Request $request): array
    {
        $equipos = [];
        foreach (OrdenTrabajo::listaEquipos() as $equipo) {
            $estado = $request->input('equipos.'.$equipo.'.estado', 'Bueno');
            $equipos[$equipo] = [
                'estado' => in_array($estado, ['Bueno', 'Requiere mantenimiento'], true)
                    ? $estado
                    : 'Bueno',
            ];
        }

        return [
            'cliente_entregar' => $request->input('cliente_entregar', []),
            'servicios'        => $request->input('servicios', []),
            'equipos'          => $equipos,
            'desechos'         => $request->input('desechos', []),
            'epp'              => $request->input('epp', []),
        ];
    }
}
