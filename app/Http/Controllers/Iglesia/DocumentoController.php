<?php

namespace App\Http\Controllers\Iglesia;

use App\Http\Controllers\Controller;
use App\Models\Actividad;
use App\Models\Iglesia\Ceremonia;
use App\Models\Iglesia\Directiva;
use App\Models\Iglesia\Documento;
use App\Models\Iglesia\Miembro;
use App\Services\Iglesia\Emisor;
use App\Services\Iglesia\Hoja;
use App\Support\Iglesia;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class DocumentoController extends Controller
{
    public function index(Request $r)
    {
        $r->validate(['q' => 'nullable|string|max:100', 'tipo' => ['nullable', Rule::in(array_keys(Emisor::TIPOS))], 'campo' => 'nullable|integer']);
        $l = '%'.addcslashes((string) $r->query('q'), '%_\\').'%';

        return view('iglesia.documentos.index', ['docs' => Documento::with('campo')->delCampo($r->query('campo'))->when($r->query('tipo'), fn ($q, $v) => $q->where('tipo', $v))
            ->when($r->query('q'), fn ($q) => $q->where(fn ($w) => $w->where('titular', 'like', $l)->orWhere('numero', 'like', $l)->orWhere('codigo', 'like', $l)))->orderByDesc('id')->paginate(25)->withQueryString()]);
    }

    /** @return array{0:?Miembro,1:?Ceremonia,2:?Directiva} */
    private function origen(Request $r, string $tipo): array
    {
        $de = Emisor::TIPOS[$tipo][2];
        $r->validate(['miembro_id' => 'nullable|integer', 'ceremonia_id' => 'nullable|integer', 'directiva_id' => 'nullable|integer']);
        $c = in_array($de, ['bautismo', 'presentacion', 'matrimonio'], true) && $r->filled('ceremonia_id') ? Ceremonia::where('tipo', $de)->findOrFail($r->integer('ceremonia_id')) : null;
        $m = $de === 'miembro' && $r->filled('miembro_id') ? Miembro::findOrFail($r->integer('miembro_id')) : ($de === 'bautismo' ? $c?->miembro : null);

        return [$m, $c, $r->filled('directiva_id') ? Directiva::findOrFail($r->integer('directiva_id')) : null];
    }

    public function create(Request $r)
    {
        $tipo = (string) $r->query('tipo');
        if (!isset(Emisor::TIPOS[$tipo])) {
            return redirect()->route('iglesia.documentos.index'); // allí se elige el tipo
        }
        [$m, $c, $dir] = $this->origen($r, $tipo);
        $de = Emisor::TIPOS[$tipo][2];

        return view('iglesia.documentos.form', ['tipo' => $tipo, 'def' => Emisor::TIPOS[$tipo], 'm' => $m, 'c' => $c, 'dir' => $dir, 'p' => Iglesia::perfil(), 'directivas' => Directiva::with('campo')->where('activa', true)->orderBy('nombre')->get(),
            'ceremonias' => in_array($de, ['bautismo', 'presentacion', 'matrimonio'], true) ? Ceremonia::where('tipo', $de)->whereDate('fecha', '<=', now()->toDateString())->orderByDesc('fecha')->limit(400)->get() : collect()]);
    }

    /** Texto sugerido mientras se llena el formulario. */
    public function texto(Request $r, Emisor $e)
    {
        $d = $r->validate(['tipo' => ['required', Rule::in(array_keys(Emisor::TIPOS))], 'motivo' => 'nullable|string|max:300', 'cuando' => 'nullable|string|max:150', 'donde' => 'nullable|string|max:200', 'predicador' => 'nullable|string|max:150']);
        [$m, $c, $dir] = $this->origen($r, $d['tipo']);

        return response()->json(['texto' => $e->texto($d['tipo'], $m, $c, $dir, $d)]);
    }

    public function store(Request $r, Emisor $e)
    {
        $d = $r->validate(['tipo' => ['required', Rule::in(array_keys(Emisor::TIPOS))], 'fecha' => 'required|date|before_or_equal:today', 'vence_en' => 'nullable|date|after:today', 'titulo' => 'nullable|string|max:80', 'cuerpo' => 'required|string|max:5000', 'destinatario' => 'nullable|string|max:300',
            'diseno' => ['nullable', Rule::in(array_keys(Emisor::DISENOS))], 'firma1' => 'nullable|string|max:150', 'cargo1' => 'nullable|string|max:80', 'firma2' => 'nullable|string|max:150', 'cargo2' => 'nullable|string|max:80'], [], ['cuerpo' => 'texto', 'vence_en' => 'vencimiento']);
        [$m, $c, $dir] = $this->origen($r, $d['tipo']);
        [, , $de, $cert] = Emisor::TIPOS[$d['tipo']];
        if (($de === 'miembro' && !$m) || (in_array($de, ['bautismo', 'presentacion', 'matrimonio'], true) && !$c)) {
            throw ValidationException::withMessages([$de === 'miembro' ? 'miembro_id' : 'ceremonia_id' => 'Elija para quién es el documento.']);
        }
        if ($cert && mb_strlen($d['cuerpo']) > 700) {
            throw ValidationException::withMessages(['cuerpo' => 'El texto de un certificado puede tener hasta 700 letras para que quepa en la hoja.']);
        }
        $d += array_fill_keys(['titulo', 'destinatario', 'diseno', 'firma1', 'cargo1', 'firma2', 'cargo2'], null);
        if (!$d['firma1'] && !Iglesia::perfil()->pastor_nombre) {
            throw ValidationException::withMessages(['firma1' => 'Escriba quién firma (o póngalo en Datos de la iglesia).']);
        }
        $doc = DB::transaction(function () use ($e, $d, $m, $c, $dir) {
            $doc = $e->emitir($d['tipo'], $d, $m, $c, $dir);
            if ($d['tipo'] === 'carta_traslado' && $m && $m->estado !== 'trasladado') {
                $m->anotar('traslado_salida', $doc->fecha->toDateString(), 'Carta '.$doc->numero.($d['destinatario'] ? ' para '.str_replace("\n", ', ', $d['destinatario']) : ''));
            }

            return $doc;
        });
        Actividad::registrar('iglesia_documento', $doc->numero);

        return redirect()->route('iglesia.documentos.show', $doc)->with('mensaje', Emisor::TIPOS[$d['tipo']][0].' N.º '.$doc->numero.' listo.');
    }

    public function show(Documento $documento)
    {
        return view('iglesia.documentos.show', ['doc' => $documento->load(['miembro', 'autor'])]);
    }

    public function pdf(Request $r, Documento $documento, Emisor $e)
    {
        return Hoja::pdf($e->html($documento), $documento->numero.'.pdf', $r->boolean('descargar'));
    }

    public function anular(Request $r, Documento $documento)
    {
        abort_unless(Iglesia::esJefe() || (int) $documento->user_id === (int) $r->user()->id, 403);
        $d = $r->validate(['motivo' => 'required|string|max:255']);
        abort_if($documento->anulado_en, 422, 'Ya estaba anulado.');
        $documento->update(['anulado_en' => now(), 'motivo_anulacion' => $d['motivo']]);
        Actividad::registrar('iglesia_documento_anular', $documento->numero);

        return back()->with('mensaje', 'Documento anulado. Quien escanee el código verá que ya no es válido.');
    }
}
