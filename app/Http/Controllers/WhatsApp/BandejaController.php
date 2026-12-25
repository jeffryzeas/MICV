<?php

namespace App\Http\Controllers\WhatsApp;

use App\Http\Controllers\Controller;
use App\Models\Cliente;
use App\Models\WhatsApp\Contacto;
use App\Models\WhatsApp\Entrega;
use App\Models\WhatsApp\Respuesta;
use App\Models\WhatsApp\Cuenta;
use App\Models\WhatsApp\Mensaje;
use App\Models\WhatsApp\Plantilla;
use App\Services\CvDatos;
use App\Services\WhatsApp\Api;
use App\Services\WhatsApp\Mensajeria;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;

/** Bandeja de WhatsApp: conversaciones, respuestas de los clientes y envíos. */
class BandejaController extends Controller
{
    /** Mensajes que se cargan por vez. */
    private const PAGINA = 100;

    public function index(Request $r, Mensajeria $wa)
    {
        $cuenta = Cuenta::actual();
        $abrir = null;
        if ($r->filled('cliente')) {
            $c = Cliente::findOrFail($r->integer('cliente'));
            try {
                $abrir = $wa->contactoDeCliente($c)->id;
            } catch (RuntimeException $e) {
                return redirect()->route('clientes.show', $c)->with('error', $e->getMessage());
            }
        } elseif ($r->filled('contacto')) {
            $abrir = Contacto::findOrFail($r->integer('contacto'))->id;
        }

        return view('whatsapp.bandeja', [
            'cuenta' => $cuenta,
            'abrir' => $abrir,
            'accion' => in_array($r->query('accion'), ['cv', 'tarjeta'], true) ? $r->query('accion') : null,
            'aviso' => (bool) Plantilla::delSistema('aviso'),
            'saludo' => Plantilla::delSistema('saludo')?->only('cuerpo'),
            'config' => \App\Models\Configuracion::actualSegura(),
            'etapas' => Contacto::ETAPAS,
            'etiquetas' => self::etiquetasUsadas(),
            'respuestas' => Respuesta::orderBy('atajo')->get(['id', 'atajo', 'texto']),
            'plantillas' => Plantilla::where('estado', 'APPROVED')->whereNotIn('nombre', ['hello_world', ...array_values(Plantilla::SISTEMA)])->orderBy('nombre')->get(),
            'disenos' => CvDatos::DISENOS,
            'variables' => Mensajeria::VARIABLES,
        ]);
    }

    public function contactos(Request $r)
    {
        $q = trim((string) $r->query('q'));
        $filtro = (string) $r->query('filtro', 'todos');
        $lista = Contacto::with('cliente:id,primer_nombre,segundo_nombre,primer_apellido,segundo_apellido,foto')
            ->when($filtro === 'archivados', fn ($w) => $w->where('archivado', true), fn ($w) => $w->where('archivado', false))
            ->when($filtro === 'no_leidos', fn ($w) => $w->where('no_leidos', '>', 0))
            ->when($filtro === 'esperando', fn ($w) => $w->whereHas('entregas', fn ($e) => $e->where('estado', 'esperando')))
            ->when(isset(Contacto::ETAPAS[$r->query('etapa')]), fn ($w) => $w->where('etapa', $r->query('etapa')))
            ->when($r->filled('etiqueta'), fn ($w) => $w->whereJsonContains('etiquetas', (string) $r->query('etiqueta')))
            ->when($q !== '', function ($w) use ($q) {
                $digitos = preg_replace('/\D/', '', $q);
                $w->where(function ($x) use ($q, $digitos) {
                    $x->where('nombre_perfil', 'like', "%$q%")
                        ->orWhereHas('cliente', fn ($c) => $c->where('primer_nombre', 'like', "%$q%")->orWhere('primer_apellido', 'like', "%$q%")->orWhere('segundo_apellido', 'like', "%$q%"));
                    if ($digitos !== '') {
                        $x->orWhere('wa_id', 'like', "%$digitos%");
                    }
                });
            })
            ->orderByDesc('fijado')->orderByDesc('ultimo_mensaje_en')->orderByDesc('id')->limit(200)->get();
        $ultimos = Mensaje::whereIn('id', Mensaje::selectRaw('MAX(id)')->whereIn('contacto_id', $lista->pluck('id'))->groupBy('contacto_id'))->get()->keyBy('contacto_id');

        return response()->json($lista->map(fn (Contacto $k) => $this->contacto($k) + ['ultimo' => isset($ultimos[$k->id]) ? $this->resumen($ultimos[$k->id]) : null]));
    }

    public function nuevo(Request $r, Mensajeria $wa)
    {
        $d = $r->validate(['numero' => 'required|string|max:30', 'codigo' => 'nullable|string|max:5']);
        try {
            $k = $wa->contactoDeNumero($d['numero'], $d['codigo'] ?? '+505');
        } catch (RuntimeException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json($this->contacto($k));
    }

    public function conversacion(Request $r, Contacto $contacto, Mensajeria $wa)
    {
        $q = $contacto->mensajes()->with('plantilla:id,nombre,botones', 'usuario:id,name');
        if ($r->filled('despues')) {
            $q->where('id', '>', $r->integer('despues'));
            $mensajes = $q->orderBy('id')->limit(200)->get();
        } else {
            // Por fecha real (el historial del celular llega después, con fechas viejas).
            $mensajes = $q->orderByRaw('COALESCE(enviado_en, created_at) DESC')->orderByDesc('id')->skip(max(0, min(100000, $r->integer('saltar'))))->limit(self::PAGINA)->get()->reverse()->values();
        }
        // Estados (entregado, leído) y reacciones que cambiaron hace poco.
        $recientes = $contacto->mensajes()->where('updated_at', '>=', now()->subMinutes(10))->get(['id', 'direccion', 'estado', 'datos']);
        $estados = $recientes->where('direccion', 'out')->pluck('estado', 'id');
        $sinLeer = $contacto->no_leidos;
        if ($contacto->no_leidos > 0) {
            $wa->marcarLeido($contacto);
        }

        $json = ['contacto' => $this->contacto($contacto->refresh()), 'mensajes' => $mensajes->map(fn ($m) => $this->mensaje($m)), 'estados' => $estados,
            'reacciones' => $recientes->mapWithKeys(fn ($m) => [$m->id => (object) ($m->datos['reacciones'] ?? [])]), 'sin_leer' => $sinLeer, 'mas' => !$r->filled('despues') && $mensajes->count() === self::PAGINA];
        if (!$r->filled('despues') || $r->boolean('ficha')) {
            $json['ficha'] = $this->ficha($contacto);
        }

        return response()->json($json);
    }

    public function enviar(Request $r, Contacto $contacto, Mensajeria $wa)
    {
        $d = $r->validate([
            'modo' => 'required|in:texto,plantilla,archivo,cv,voz',
            'texto' => 'nullable|string|max:4096',
            'plantilla_id' => 'nullable|integer|exists:whatsapp_plantillas,id',
            'valores' => 'nullable|array|max:20',
            'valores.*' => 'nullable|string|max:1000',
            'archivo' => 'nullable|file|max:16384',
            'diseno' => 'nullable|string|max:30',
            'idioma' => 'nullable|in:es,en',
            'cuando' => 'nullable|date|after:now|before:'.now()->addDays(60)->toDateString(),
            'responde_a' => 'nullable|string|max:191',
            'duracion' => 'nullable|numeric|min:0|max:3600',
            'ondas' => 'nullable|string|max:400',
        ], ['cuando.after' => 'La fecha programada ya pasó.', 'archivo.max' => 'El archivo pesa más de 16 MB (límite de WhatsApp).']);
        $u = $r->user();
        $cuando = !empty($d['cuando']) ? Carbon::parse($d['cuando'], config('app.timezone')) : null;
        $p = !empty($d['plantilla_id']) ? Plantilla::find($d['plantilla_id']) : null;
        try {
            $m = match ($d['modo']) {
                'texto' => $wa->enviarTexto($contacto, (string) ($d['texto'] ?? ''), $u, $cuando, $d['responde_a'] ?? null, true),
                'plantilla' => $wa->enviarPlantilla($contacto, $p ?? throw new RuntimeException('Elija una plantilla.'), $d['valores'] ?? [], $u, $cuando,
                    $r->hasFile('archivo') ? $wa->guardarArchivo($r->file('archivo')) : null),
                'archivo' => $wa->enviarArchivo($contacto, $r->hasFile('archivo') ? $wa->guardarArchivo($r->file('archivo')) : throw new RuntimeException('Elija un archivo.'), $d['texto'] ?? null, $u, $cuando, true, $d['responde_a'] ?? null),
                'voz' => $wa->enviarVoz($contacto, $r->file('archivo') ?? throw new RuntimeException('Grabe la nota de voz.'), (int) round((float) ($d['duracion'] ?? 0)),
                    array_map(fn ($x) => max(0, min(100, (int) $x)), array_filter(explode(',', (string) ($d['ondas'] ?? '')), 'strlen')), $u, $d['responde_a'] ?? null, true),
                'cv' => $wa->enviarCv($contacto, $contacto->cliente ?? throw new RuntimeException('Este contacto no está vinculado a un cliente.'), $u,
                    ['diseno' => $d['diseno'] ?? 'pro', 'idioma' => $d['idioma'] ?? 'es'], $d['texto'] ?? null, $p, $d['valores'] ?? [], $cuando),
            };
        } catch (RuntimeException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json(['mensaje' => $this->mensaje($m->load('plantilla:id,nombre,botones', 'usuario:id,name')), 'contacto' => $this->contacto($contacto->refresh())],
            $m->estado === 'fallido' ? 422 : 200);
    }

    public function noContactar(Request $r, Contacto $contacto)
    {
        $contacto->update(['no_contactar' => $r->boolean('valor')]);

        return response()->json($this->contacto($contacto));
    }

    public function cancelar(Mensaje $mensaje)
    {
        abort_unless(in_array($mensaje->estado, ['programado', 'esperando'], true), 409, 'Ese mensaje ya salió.');
        $mensaje->update(['estado' => 'cancelado']);

        return $this->responder($mensaje);
    }

    public function reintentar(Mensaje $mensaje, Mensajeria $wa)
    {
        abort_unless($mensaje->estado === 'fallido' && $mensaje->direccion === 'out', 409);
        $mensaje->update(['estado' => 'pendiente', 'error' => null]);

        return $this->responder($wa->despachar($mensaje));
    }

    public function reaccionar(Request $r, Mensaje $mensaje, Mensajeria $wa)
    {
        $d = $r->validate(['emoji' => 'nullable|string|max:16']);
        try {
            $wa->reaccionar($mensaje, $d['emoji'] ?? null);
        } catch (RuntimeException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json(['reacciones' => (object) ($mensaje->refresh()->datos['reacciones'] ?? [])]);
    }

    private function responder(Mensaje $m)
    {
        return request()->expectsJson() ? response()->json(['mensaje' => $this->mensaje($m->load('plantilla:id,nombre,botones', 'usuario:id,name'))]) : back()->with('mensaje', 'Listo.');
    }

    /** Archivo de un mensaje (el que llegó se baja de Meta la primera vez y se guarda). */
    public function archivo(Mensaje $mensaje, Api $api)
    {
        if (!$mensaje->archivo && $mensaje->direccion === 'in' && !empty($mensaje->datos['media_id'])) {
            try {
                $f = $api->descargarArchivo($mensaje->datos['media_id']);
            } catch (RuntimeException $e) {
                abort(404, $e->getMessage());
            }
            $ruta = 'whatsapp/recibidos/'.now()->format('Y/m').'/'.Str::random(32);
            Storage::disk('local')->put($ruta, $f['bytes']);
            $mensaje->update(['archivo' => $ruta, 'archivo_mime' => $f['mime'], 'archivo_nombre' => $mensaje->datos['nombre'] ?? null]);
        }
        abort_unless($mensaje->archivo && Storage::disk('local')->exists($mensaje->archivo), 404);
        $mime = $mensaje->archivo_mime ?: 'application/octet-stream';
        $nombre = $mensaje->archivo_nombre ?: 'archivo'.$this->extension($mime);
        $enLinea = preg_match('~^(image|audio|video)/|application/pdf~', $mime);

        return response()->file(Storage::disk('local')->path($mensaje->archivo), [
            'Content-Type' => $mime,
            'Content-Disposition' => ($enLinea ? 'inline' : 'attachment').'; filename="'.addslashes($nombre).'"',
            'Cache-Control' => 'private, max-age=3600',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function programados()
    {
        return view('whatsapp.programados', [
            'cuenta' => Cuenta::actual(),
            'mensajes' => Mensaje::with('contacto.cliente', 'plantilla', 'usuario')->where('estado', 'programado')->orderBy('programado_para')->get(),
            'fallidos' => Mensaje::with('contacto.cliente', 'plantilla')->where('estado', 'fallido')->where('direccion', 'out')->where('updated_at', '>=', now()->subDays(7))->latest('id')->limit(50)->get(),
        ]);
    }

    // ───────────── Formato JSON

    public function contacto(Contacto $k): array
    {
        $c = $k->cliente;

        return [
            'id' => $k->id,
            'nombre' => $k->nombre(),
            'perfil' => $k->nombre_perfil,
            'numero' => $k->numeroBonito(),
            'cliente' => $c ? ['id' => $c->id, 'url' => route('clientes.show', $c), 'foto' => $c->foto ? route('clientes.foto', $c) : null] : null,
            'iniciales' => mb_strtoupper(mb_substr(preg_replace('/[^\p{L} ]/u', '', $k->nombre()) ?: '#', 0, 1)),
            'ventana' => $k->ventanaAbierta(),
            'ventana_cierra' => $k->ventanaCierra()?->toIso8601String(),
            'no_leidos' => $k->no_leidos,
            'no_contactar' => $k->no_contactar,
            'cuando' => $k->ultimo_mensaje_en?->toIso8601String(),
            'etapa' => $k->etapa ?: 'nuevo',
            'etiquetas' => array_values($k->etiquetas ?? []),
            'fijado' => $k->fijado,
            'archivado' => $k->archivado,
        ];
    }

    /** Panel del contacto (CRM): datos del cliente, notas y lo que se le ha enviado. */
    public function ficha(Contacto $k): array
    {
        $c = $k->cliente;

        return [
            'notas' => (string) $k->notas,
            'cliente' => $c ? [
                'id' => $c->id, 'nombre' => $c->nombreCompleto(), 'profesion' => $c->profesion, 'correo' => $c->correo,
                'telefono' => trim(($c->telefono_codigo_pais ?: '').' '.$c->telefono),
                'ficha' => route('clientes.show', $c), 'tarjeta' => route('tarjetas.editar', $c),
                'cv' => route('cv.vista', $c), 'editar' => route('clientes.edit', $c),
            ] : null,
            'entregas' => $k->entregas()->latest('id')->limit(10)->get()->map(fn (Entrega $e) => [
                'id' => $e->id, 'tipo' => $e->tipo, 'nombre' => $e->tipo === 'cv' ? 'Currículum' : 'Tarjeta',
                'estado' => $e->estado, 'estado_texto' => Entrega::ESTADOS[$e->estado] ?? $e->estado, 'error' => $e->error,
                'cuando' => $e->created_at->toIso8601String(), 'respondido' => $e->respondido_en?->toIso8601String(),
            ])->values(),
            'desde' => $k->created_at?->toIso8601String(),
            'total' => $k->mensajes()->count(),
        ];
    }

    /** Etiquetas que ya se usan (para sugerirlas). */
    public static function etiquetasUsadas(): array
    {
        return Contacto::whereNotNull('etiquetas')->pluck('etiquetas')->flatten()->filter()->countBy()->sortDesc()->keys()->take(40)->values()->all();
    }

    private function resumen(Mensaje $m): array
    {
        $t = match ($m->tipo) {
            'image' => '📷 Foto', 'video' => '🎥 Video', 'audio' => !empty($m->datos['voz']) ? '🎤 Nota de voz' : '🎧 Audio', 'location' => '📍 Ubicación', 'document' => '📄 '.($m->archivo_nombre ?: $m->datos['nombre'] ?? 'Documento'), 'sticker' => 'Sticker',
            default => (string) $m->cuerpo,
        };

        return ['texto' => Str::limit(preg_replace('/\s+/u', ' ', $t), 80), 'tipo' => $m->tipo === 'audio' && !empty($m->datos['voz']) ? 'voz' : $m->tipo, 'yo' => $m->direccion === 'out', 'estado' => $m->estado];
    }

    private function mensaje(Mensaje $m): array
    {
        $tieneArchivo = $m->archivo || !empty($m->datos['media_id']);
        $mime = $m->archivo_mime ?: ($m->datos['mime'] ?? null);

        return [
            'id' => $m->id,
            'yo' => $m->direccion === 'out',
            'tipo' => $m->tipo,
            'texto' => $m->cuerpo,
            'estado' => $m->estado,
            'error' => $m->error,
            'plantilla' => $m->plantilla?->nombre,
            'por' => $m->usuario?->name,
            'hora' => ($m->enviado_en ?? $m->created_at)->toIso8601String(),
            'programado' => $m->programado_para?->toIso8601String(),
            'archivo' => $tieneArchivo ? route('whatsapp.mensajes.archivo', $m) : null,
            'archivo_nombre' => $m->archivo_nombre ?: ($m->datos['nombre'] ?? null),
            'mime' => $mime,
            'bytes' => $m->archivo && Storage::disk('local')->exists($m->archivo) ? Storage::disk('local')->size($m->archivo) : null,
            'voz' => !empty($m->datos['voz']), 'duracion' => $m->datos['duracion'] ?? null, 'ondas' => $m->datos['ondas'] ?? null,
            'mapa' => isset($m->datos['lat'], $m->datos['lng']) ? 'https://www.google.com/maps?q='.(float) $m->datos['lat'].','.(float) $m->datos['lng'] : null,
            'reacciones' => (object) ($m->datos['reacciones'] ?? []),
            'wamid' => $m->wamid,
            'responde_a' => $m->datos['responde_a'] ?? null,
            'origen' => !empty($m->datos['desde_celular']) ? 'celular' : (!empty($m->datos['historial']) ? 'historial' : null),
            'botones' => $m->tipo === 'template' && $m->plantilla ? collect($m->plantilla->botones ?? [])->pluck('text')->filter()->values() : null,
            'boton' => in_array($m->tipo, ['button', 'interactive'], true),
        ];
    }

    private function extension(string $mime): string
    {
        return ['image/jpeg' => '.jpg', 'image/png' => '.png', 'image/webp' => '.webp', 'audio/ogg' => '.ogg', 'audio/mpeg' => '.mp3', 'video/mp4' => '.mp4', 'application/pdf' => '.pdf'][explode(';', $mime)[0]] ?? '';
    }
}
