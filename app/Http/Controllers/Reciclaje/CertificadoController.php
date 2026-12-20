<?php

namespace App\Http\Controllers\Reciclaje;

use App\Http\Controllers\Controller;

use App\Models\Reciclaje\Certificado;
use App\Models\Reciclaje\OrdenTrabajo;
use Illuminate\Http\Request;

class CertificadoController extends Controller
{
    public function index(Request $request)
    {
        $certificados = Certificado::with('ordenTrabajo')
            ->when($request->q, function ($qy) use ($request) {
                $t = '%' . $request->q . '%';
                $qy->where(fn ($w) => $w->where('consecutivo', 'like', $t)->orWhere('codigo', 'like', $t)->orWhere('cliente', 'like', $t)->orWhere('lote', 'like', $t));
            })
            ->orderByDesc('id')->paginate(15)->withQueryString();
        return view('reciclaje.certificados.index', compact('certificados'));
    }

    public function create()
    {
        $certificado = new Certificado([
            'fecha_entrega' => now(),
            'tipo_envase'   => 'Tambor metálico',
            'capacidad'     => '200 L',
            'declaracion'   => 'Se certifica que el lote fue reacondicionado conforme a los procedimientos internos y cumple los requisitos de calidad.',
        ]);
        $ordenes = OrdenTrabajo::orderByDesc('id')->get();
        return view('reciclaje.certificados.create', compact('certificado', 'ordenes'));
    }

    public function store(Request $request)
    {
        $data = $this->validar($request);
        $data['consecutivo'] = Certificado::siguienteConsecutivo(); // automatico
        Certificado::create($data);

        return redirect()->route('reciclaje.certificados.index')->with('ok', 'Certificado emitido.');
    }

    public function show(Certificado $certificado)
    {
        $certificado->load('ordenTrabajo');
        return view('reciclaje.certificados.show', compact('certificado'));
    }

    public function edit(Certificado $certificado)
    {
        $ordenes = OrdenTrabajo::orderByDesc('id')->get();
        return view('reciclaje.certificados.edit', compact('certificado', 'ordenes'));
    }

    public function update(Request $request, Certificado $certificado)
    {
        $data = $this->validar($request);
        $data['cliente'] = $certificado->cliente;
        // Los nombres históricos de firma pueden permanecer en BD, pero el Certificado no los imprime ni configura.
        unset($data['inspector'], $data['gerente'], $data['recibido_cliente'], $data['recibido_cliente_contacto_id']);
        $certificado->update($data);
        return redirect()->route('reciclaje.certificados.show',$certificado)->with('ok', 'Certificado actualizado.');
    }

    public function destroy(Certificado $certificado)
    {
        abort_unless(\App\Support\Reciclaje::esJefe(), 403, 'Solo el administrador puede eliminar.');
        $certificado->delete();
        return redirect()->route('reciclaje.certificados.index')->with('ok', 'Certificado eliminado.');
    }

    private function validar(Request $request): array
    {
        return $request->validate([
            'orden_trabajo_id' => 'nullable|exists:rec_ordenes_trabajo,id,cyber_id,'.\App\Support\Reciclaje::negocioId(),
            'cliente'          => 'nullable|string',
            'lote'             => 'nullable|string',
            'fecha_entrega'    => 'nullable|date',
            'tipo_envase'      => 'nullable|string',
            'capacidad'        => 'nullable|string',
            'cantidad'              => 'nullable|integer|min:0',
            'cantidad_comentario'   => 'nullable|string|max:255',
            'declaracion'      => 'nullable|string',
            'estado'           => 'required|in:pendiente,emitido',
        ]);
    }
}
