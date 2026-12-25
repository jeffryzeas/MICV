<?php

namespace App\Http\Controllers\WhatsApp;

use App\Http\Controllers\Controller;
use App\Models\Cliente;
use App\Models\WhatsApp\Contacto;
use App\Services\CvDatos;
use Illuminate\Support\Carbon;
use App\Models\WhatsApp\Cuenta;
use App\Models\WhatsApp\Plantilla;
use App\Services\WhatsApp\Mensajeria;
use App\Services\WhatsApp\Plantillas;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use RuntimeException;

class PlantillaController extends Controller
{
    public function index(Request $r)
    {
        // Desde la lista de clientes: ?clientes=1,2,3 deja esos destinatarios elegidos.
        $ids = collect(explode(',', (string) $r->query('clientes')))->map(fn ($x) => (int) $x)->filter()->take(100);
        $pre = $ids->isEmpty() ? collect() : Cliente::whereIn('id', $ids)->get()->map(fn ($c) => $this->clienteJson($c))->values();

        // Si hay plantillas en revisión, se pregunta a Meta (como mucho una vez por minuto).
        $cuenta = Cuenta::actual();
        if ($cuenta->conectada() && Plantilla::whereIn('estado', ['PENDING', 'IN_APPEAL'])->exists() && \Illuminate\Support\Facades\Cache::add('wa:plantillas:auto', 1, 60)) {
            try {
                app(Plantillas::class)->sincronizar();
            } catch (RuntimeException) {
            }
        }

        return view('whatsapp.plantillas', [
            'preElegidos' => $pre,
            'disenos' => CvDatos::DISENOS,
            'cuenta' => Cuenta::actual(),
            'plantillas' => Plantilla::orderByRaw("CASE estado WHEN 'APPROVED' THEN 0 WHEN 'PENDING' THEN 1 ELSE 2 END")->orderBy('nombre')->get(),
            'variables' => Mensajeria::VARIABLES,
            'sugeridas' => \App\Services\WhatsApp\PlantillasSugeridas::todas(),
            'idiomas' => Plantillas::IDIOMAS,
        ]);
    }

    public function sincronizar(Plantillas $p)
    {
        try {
            $n = $p->sincronizar();
        } catch (RuntimeException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('mensaje', "Plantillas al día ({$n}).");
    }

    public function store(Request $r, Plantillas $p)
    {
        $d = $r->validate([
            'nombre' => ['required', 'string', 'max:120', 'regex:/^[a-z0-9_]+$/'],
            'idioma' => ['required', Rule::in(array_keys(Plantillas::IDIOMAS))],
            'categoria' => 'required|in:UTILITY,MARKETING',
            'encabezado' => 'required|in:NONE,TEXT,DOCUMENT,IMAGE',
            'encabezado_texto' => 'nullable|required_if:encabezado,TEXT|string|max:60',
            'ejemplo_archivo' => 'nullable|required_if:encabezado,DOCUMENT,IMAGE|file|max:5120|mimes:pdf,jpg,jpeg,png',
            'cuerpo' => 'required|string|max:1024',
            'pie' => 'nullable|string|max:60',
            'variables' => 'nullable|array',
            'variables.*' => ['nullable', Rule::in(array_keys(Mensajeria::VARIABLES))],
            'ejemplos' => 'nullable|array',
            'ejemplos.*' => 'nullable|string|max:200',
            'respuestas' => 'nullable|array|max:3',
            'respuestas.*' => 'nullable|string|max:25',
            'boton_url_texto' => 'nullable|string|max:25',
            'boton_url' => 'nullable|required_with:boton_url_texto|url:https|max:2000',
        ], [
            'nombre.regex' => 'El nombre: solo minúsculas, números y guion bajo (ej.: cv_listo).',
            'encabezado_texto.required_if' => 'Escriba el texto del encabezado.',
            'ejemplo_archivo.required_if' => 'Meta pide un archivo de ejemplo para el encabezado.',
        ]);
        try {
            $p->crear($d, $r->file('ejemplo_archivo'));
        } catch (RuntimeException $e) {
            return back()->withErrors(['cuerpo' => $e->getMessage()])->withInput();
        }

        return back()->with('mensaje', 'Plantilla enviada a Meta para revisión. Normalmente se aprueba en minutos.');
    }

    /** Crea en Meta una de las plantillas que usa el sistema (código de acceso o aviso de documento). */
    public function sistema(string $cual, Plantillas $p)
    {
        try {
            $p->crearDelSistema($cual);
        } catch (RuntimeException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('mensaje', 'Plantilla enviada a Meta para revisión. Normalmente se aprueba en minutos; toque «Actualizar desde Meta» para ver el estado.');
    }

    /** Manda a revisión una plantilla sugerida, o todas las que falten. */
    public function sugerida(string $clave, Plantillas $p)
    {
        $todas = \App\Services\WhatsApp\PlantillasSugeridas::todas();
        abort_unless($clave === 'todas' || isset($todas[$clave]), 404);
        $hechas = 0;
        $errores = [];
        foreach ($clave === 'todas' ? array_keys($todas) : [$clave] as $k) {
            if (Plantilla::where('nombre', $todas[$k]['datos']['nombre'])->whereNotIn('estado', ['REJECTED', 'DISABLED'])->exists()) {
                continue;
            }
            try {
                $p->crearSugerida($k);
                $hechas++;
            } catch (RuntimeException $e) {
                $errores[] = $e->getMessage();
            }
        }
        $r = back()->withFragment('sugeridas');
        if ($errores) {
            return $r->with('error', ($hechas ? "Se enviaron {$hechas}. " : '').'Meta no aceptó: '.mb_substr(implode(' · ', $errores), 0, 600));
        }

        return $r->with('mensaje', $hechas ? "Enviadas a Meta para revisión: {$hechas}. Normalmente responde en minutos." : 'Esas plantillas ya estaban enviadas.');
    }

    public function variables(Request $r, Plantilla $plantilla)
    {
        $d = $r->validate(['variables' => 'nullable|array', 'variables.*' => ['nullable', Rule::in(array_keys(Mensajeria::VARIABLES))]]);
        $plantilla->update(['variables' => array_filter($d['variables'] ?? [])]);

        return back()->with('mensaje', 'Datos automáticos de «'.$plantilla->nombre.'» guardados.');
    }

    /** Buscador de destinatarios: clientes con teléfono. */
    public function clientes(Request $r)
    {
        $q = trim((string) $r->query('q'));
        $dig = preg_replace('/\D/', '', $q);
        $lista = Cliente::personas()->whereNotNull('telefono')->where('telefono', '!=', '')
            ->when($q !== '', fn ($w) => $w->where(function ($x) use ($q, $dig) {
                foreach (explode(' ', $q) as $palabra) {
                    if ($palabra === '') {
                        continue;
                    }
                    $x->where(fn ($y) => $y->where('primer_nombre', 'like', "%$palabra%")->orWhere('segundo_nombre', 'like', "%$palabra%")
                        ->orWhere('primer_apellido', 'like', "%$palabra%")->orWhere('segundo_apellido', 'like', "%$palabra%")->orWhere('profesion', 'like', "%$palabra%"));
                }
                if (strlen($dig) >= 4) {
                    $x->orWhere('telefono', 'like', '%'.substr($dig, -4).'%')->orWhere('numero_documento', 'like', "%$dig%");
                }
            }))
            ->orderByDesc('updated_at')->limit(30)->get();

        return response()->json($lista->map(fn ($c) => $this->clienteJson($c))->values());
    }

    private function clienteJson(Cliente $c): array
    {
        $wa = Mensajeria::waId($c->telefono_codigo_pais ?: '+505', $c->telefono);
        $k = $wa ? Contacto::where('wa_id', $wa)->first() : null;

        return ['id' => $c->id, 'nombre' => $c->nombreCompleto(), 'telefono' => trim(($c->telefono_codigo_pais ?: '').' '.$c->telefono), 'valido' => (bool) $wa,
            'baja' => (bool) $k?->no_contactar, 'profesion' => $c->profesion];
    }

    /** Enviar una plantilla aprobada a uno o varios clientes (o números) desde el sistema. */
    public function enviar(Request $r, Plantilla $plantilla, Mensajeria $wa)
    {
        $d = $r->validate([
            'clientes' => 'nullable|array|max:100', 'clientes.*' => 'integer',
            'numeros' => 'nullable|array|max:20', 'numeros.*' => 'nullable|string|max:25',
            'valores' => 'nullable|array|max:20', 'valores.*' => 'nullable|string|max:1000',
            'archivo' => 'nullable|file|max:16384|mimes:pdf,jpg,jpeg,png',
            'cv' => 'nullable|boolean', 'diseno' => 'nullable|string|max:30', 'idioma' => 'nullable|in:es,en',
            'cuando' => 'nullable|date|after:now|before:'.now()->addDays(60)->toDateString(),
        ], ['cuando.after' => 'La fecha programada ya pasó.', 'clientes.max' => 'Hasta 100 destinatarios por envío.']);
        if (!Cuenta::actual()->conectada()) {
            return response()->json(['message' => 'WhatsApp no está vinculado.'], 422);
        }
        $contactos = collect();
        $saltados = [];
        foreach (Cliente::whereIn('id', $d['clientes'] ?? [])->get() as $c) {
            try {
                $contactos->push($wa->contactoDeCliente($c));
            } catch (RuntimeException $e) {
                $saltados[] = [$c->nombreCompleto(), $e->getMessage()];
            }
        }
        foreach (array_filter($d['numeros'] ?? []) as $n) {
            try {
                $contactos->push($wa->contactoDeNumero($n, '+506'));
            } catch (RuntimeException $e) {
                $saltados[] = [$n, $e->getMessage()];
            }
        }
        $contactos = $contactos->unique('id')->values();
        if ($contactos->isEmpty()) {
            return response()->json(['message' => $saltados ? $saltados[0][0].': '.$saltados[0][1] : 'Elija al menos un destinatario.'], 422);
        }
        @set_time_limit(180);
        try {
            $res = $wa->enviarPlantillaVarios($plantilla, $contactos, $d['valores'] ?? [], $r->user(),
                !empty($d['cuando']) ? Carbon::parse($d['cuando'], config('app.timezone')) : null,
                $r->file('archivo'), $r->boolean('cv') ? ['diseno' => $d['diseno'] ?? 'pro', 'idioma' => $d['idioma'] ?? 'es'] : null);
        } catch (RuntimeException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }
        $res['saltados'] = array_merge($saltados, $res['saltados']);

        return response()->json($res);
    }

    public function destroy(Plantilla $plantilla, Plantillas $p)
    {
        try {
            $p->borrar($plantilla);
        } catch (RuntimeException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('mensaje', 'Plantilla borrada.');
    }
}
