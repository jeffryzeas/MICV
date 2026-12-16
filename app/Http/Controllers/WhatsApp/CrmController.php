<?php

namespace App\Http\Controllers\WhatsApp;

use App\Http\Controllers\Controller;
use App\Models\Cliente;
use App\Models\WhatsApp\Contacto;
use App\Models\WhatsApp\Entrega;
use App\Models\WhatsApp\Respuesta;
use App\Services\CvDatos;
use App\Services\WhatsApp\Entregas;
use App\Services\WhatsApp\Mensajeria;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use RuntimeException;

/** WhatsApp como CRM: etapa, etiquetas y notas de cada contacto; CV y tarjeta con «¿Desea recibirlo?»; respuestas rápidas. */
class CrmController extends Controller
{
    /** Cambia etapa, etiquetas, notas, fijado, archivado, «no leído» o el cliente vinculado. */
    public function actualizar(Request $r, Contacto $contacto)
    {
        $d = $r->validate([
            'etapa' => ['sometimes', Rule::in(array_keys(Contacto::ETAPAS))],
            'etiquetas' => 'sometimes|array|max:12',
            'etiquetas.*' => 'string|max:30',
            'notas' => 'sometimes|nullable|string|max:5000',
            'fijado' => 'sometimes|boolean',
            'archivado' => 'sometimes|boolean',
            'no_leido' => 'sometimes|boolean',
            'cliente_id' => 'sometimes|nullable|integer|exists:clientes,id',
        ]);
        if (array_key_exists('etiquetas', $d)) {
            $d['etiquetas'] = collect($d['etiquetas'])->map(fn ($e) => mb_substr(trim(preg_replace('/\s+/u', ' ', $e)), 0, 30))->filter()->unique(fn ($e) => mb_strtolower($e))->values()->all() ?: null;
        }
        if (array_key_exists('no_leido', $d)) {
            $contacto->no_leidos = $d['no_leido'] ? max(1, $contacto->no_leidos) : 0;
            unset($d['no_leido']);
        }
        $contacto->fill($d)->save();
        $b = app(BandejaController::class);

        return response()->json(['contacto' => $b->contacto($contacto->refresh()), 'ficha' => $b->ficha($contacto), 'etiquetas' => BandejaController::etiquetasUsadas()]);
    }

    /**
     * Envía el CV o la tarjeta de un cliente por WhatsApp.
     * Si el cliente escribió en las últimas 24 h sale directo; si no, primero el aviso con «Sí, enviármelo».
     */
    public function ofrecer(Request $r, Cliente $cliente, string $tipo, Mensajeria $wa, Entregas $entregas)
    {
        abort_unless(isset(Entrega::TIPOS[$tipo]), 404);
        $d = $r->validate([
            'diseno' => ['nullable', Rule::in(array_keys(CvDatos::DISENOS))],
            'idioma' => 'nullable|in:es,en',
            'hoja' => 'nullable|boolean',
            'texto' => 'nullable|string|max:1024',
            'preguntar' => 'nullable|boolean',
        ]);
        try {
            $k = $wa->contactoDeCliente($cliente);
            $e = $entregas->ofrecer($k, $cliente, $tipo, $d, $r->user(), $r->boolean('preguntar'));
        } catch (RuntimeException $ex) {
            return $this->respuesta($r, false, $ex->getMessage(), $cliente);
        }
        $nombre = $tipo === 'cv' ? 'El CV' : 'La tarjeta';
        [$ok, $texto] = match ($e->estado) {
            'enviado' => [true, $nombre.' se envió por WhatsApp.'],
            'esperando' => [true, 'Se le preguntó por WhatsApp si quiere recibirlo. Cuando toque «Sí, enviármelo», '.mb_strtolower($nombre).' le llega solo.'],
            default => [false, $e->error ?: 'No se pudo enviar.'],
        };

        return $this->respuesta($r, $ok, $texto, $cliente, $k->id, $e->estado);
    }

    public function reintentar(Request $r, Entrega $entrega, Entregas $entregas)
    {
        try {
            $e = $entregas->reintentar($entrega, $r->user());
        } catch (RuntimeException $ex) {
            return response()->json(['message' => $ex->getMessage()], 422);
        }

        return response()->json(['estado' => $e->estado, 'error' => $e->error]);
    }

    // ───────────── Respuestas rápidas

    public function respuestas()
    {
        return response()->json(Respuesta::orderBy('atajo')->get(['id', 'atajo', 'texto']));
    }

    public function guardarRespuesta(Request $r)
    {
        $d = $r->validate([
            'id' => 'nullable|integer|exists:whatsapp_respuestas,id',
            'atajo' => ['required', 'string', 'max:30', 'regex:/^[\pL\pN_-]+$/u', Rule::unique('whatsapp_respuestas', 'atajo')->ignore($r->input('id'))],
            'texto' => 'required|string|max:4096',
        ], ['atajo.regex' => 'El atajo: una sola palabra, sin espacios (ej.: hola, precios).', 'atajo.unique' => 'Ya existe una respuesta con ese atajo.']);
        $d['atajo'] = mb_strtolower($d['atajo']);
        Respuesta::updateOrCreate(['id' => $d['id'] ?? null], $d);

        return $this->respuestas();
    }

    public function borrarRespuesta(Respuesta $respuesta)
    {
        $respuesta->delete();

        return $this->respuestas();
    }

    private function respuesta(Request $r, bool $ok, string $texto, Cliente $c, ?int $contacto = null, ?string $estado = null)
    {
        if ($r->expectsJson()) {
            return response()->json(['ok' => $ok, 'message' => $texto, 'contacto' => $contacto, 'estado' => $estado, 'chat' => $contacto ? route('whatsapp.index', ['contacto' => $contacto]) : null], $ok ? 200 : 422);
        }

        return back()->with($ok ? 'mensaje' : 'error', $texto);
    }
}
