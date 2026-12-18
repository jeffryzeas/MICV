<?php

namespace App\Http\Controllers;

use App\Models\Driver\Item;
use App\Models\Driver\Permiso;
use App\Models\JzChat;
use App\Models\JzMensaje;
use App\Models\JzReaccion;
use App\Models\JzSubida;
use App\Models\User;
use App\Services\ChatAcceso;
use App\Services\ChatAdjunto;
use App\Services\ChatCifrado;
use App\Services\Driver\Acceso as DriverAcceso;
use App\Services\Driver\Presentador;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Chat al estilo WhatsApp entre dos personas.
 * Nadie más (tampoco el administrador) puede leer una conversación: solo sus dos miembros.
 * Textos cifrados en la base de datos y adjuntos cifrados en disco (AES-256 con llave propia por archivo).
 */
class ChatController extends Controller
{
    /** Ventana para ver un «ver una vez» después de abrirlo (permite cargar el video por partes). */
    public const UNA_VEZ_SEGUNDOS = 180;

    public const EDITAR_MINUTOS = 15;

    public const BORRAR_TODOS_HORAS = 60;

    public const TEMPORALES = [0, 86400, 604800, 7776000];

    public const REACCIONES_MAX = 16;

    public function index(Request $r)
    {
        abort_unless(ChatAcceso::habilitado($r->user()), 403);

        return response()
            ->view('chat.index', ['conDriver' => DriverAcceso::puedeEntrar($r->user())])
            ->header('Cache-Control', 'no-store');
    }

    private function autorizar(Request $r, JzChat $chat): void
    {
        abort_unless($chat->miembro($r->user()) && $this->puedeVerConversacion($r, $chat), 403);
    }

    private function puedeVerConversacion(Request $request, JzChat $chat): bool
    {
        return ChatAcceso::puede($request->user(), $chat->otro($request->user()));
    }

    private function ocultos(User $u)
    {
        return DB::table('jz_mensajes_ocultos')->where('user_id', $u->id)->select('mensaje_id');
    }

    /** Mensajes que el usuario puede ver: sin los ocultos para él y sin los temporales vencidos. */
    private function visibles(JzChat $chat, User $u)
    {
        return $chat->mensajes()
            ->whereNotIn('id', $this->ocultos($u))
            ->where(fn ($q) => $q->whereNull('expira_en')->orWhere('expira_en', '>', now()));
    }

    private function colOtro(JzChat $chat, User $u, string $que): string
    {
        return ((int) $chat->uno_id === (int) $u->id ? 'dos_' : 'uno_').$que;
    }

    private function colMia(JzChat $chat, User $u, string $que): string
    {
        return ((int) $chat->uno_id === (int) $u->id ? 'uno_' : 'dos_').$que;
    }

    /** Palomitas grises dobles: lo que me llegó queda «entregado» para quien lo envió. */
    private function marcarEntregado(JzChat $chat, User $u): void
    {
        $max = (int) $chat->mensajes()->where('user_id', '!=', $u->id)->max('id');
        $col = $this->colMia($chat, $u, 'entregado');
        if ($max > (int) $chat->$col) {
            JzChat::whereKey($chat->id)->where($col, '<', $max)->update([$col => $max]);
            $chat->$col = $max;
        }
    }

    private function estadoDe(JzChat $chat, User $o): ?string
    {
        return Cache::get('jz-estado-'.$chat->id.'-'.$o->id);
    }

    private static function resumen(?JzMensaje $m): string
    {
        if (!$m) {
            return '';
        }
        if ($m->eliminado_en) {
            return 'Se eliminó este mensaje';
        }
        if ($m->una_vez) {
            return $m->tipo === 'video' ? 'Video (ver una vez)' : 'Foto (ver una vez)';
        }
        $txt = trim((string) $m->texto);

        return match ($m->tipo) {
            'voz' => 'Nota de voz'.(!empty($m->meta['duracion']) ? ' ('.self::reloj((float) $m->meta['duracion']).')' : ''),
            'foto' => $txt ?: 'Foto',
            'video' => $txt ?: 'Video',
            'audio' => $m->nombre ?: 'Audio',
            'documento' => $m->nombre ?: 'Documento',
            'driver' => 'Driver: '.($m->meta['nombre'] ?? 'archivo'),
            'evento' => self::textoEvento($m, null),
            default => $txt ?: (string) $m->nombre,
        };
    }

    private static function reloj(float $s): string
    {
        $s = (int) round($s);

        return ($s >= 3600 ? intdiv($s, 3600).':'.sprintf('%02d', intdiv($s % 3600, 60)) : intdiv($s, 60)).':'.sprintf('%02d', $s % 60);
    }

    private static function textoEvento(JzMensaje $m, ?User $u): string
    {
        $meta = $m->meta ?? [];
        $yo = $u && (int) $m->user_id === (int) $u->id;
        if (($meta['accion'] ?? '') === 'temporal') {
            $s = (int) ($meta['segundos'] ?? 0);
            $quien = $yo ? 'Usted' : ($m->usuario ? ChatPerfilController::datos($m->usuario)['nombre'] : 'Su contacto');
            if (!$s) {
                return $quien.' desactivó los mensajes temporales.';
            }

            return $quien.' activó los mensajes temporales. Los mensajes nuevos desaparecerán de este chat '.self::duracionTemporal($s).' después de enviarse.';
        }

        return (string) $m->texto;
    }

    public static function duracionTemporal(int $s): string
    {
        return match ($s) { 86400 => '24 horas', 604800 => '7 días', 7776000 => '90 días', default => intdiv($s, 3600).' horas' };
    }

    public function lista(Request $r)
    {
        $u = $r->user();
        abort_unless(ChatAcceso::habilitado($u), 403);
        if (!$r->expectsJson() && !$r->ajax()) {
            return redirect()->route('chat.index');
        }
        Cache::put('jz-online-'.$u->id, true, now()->addSeconds(45));
        Cache::put('jz-visto-'.$u->id, now()->toIso8601String(), now()->addDays(90));
        $chats = JzChat::with(['uno.cyber', 'dos.cyber'])
            ->where(fn ($q) => $q->where('uno_id', $u->id)->orWhere('dos_id', $u->id))
            ->orderByDesc('updated_at')
            ->get()
            ->filter(fn ($c) => $this->puedeVerConversacion($r, $c));
        $filas = $chats->map(function (JzChat $c) use ($u) {
            $this->marcarEntregado($c, $u);
            $o = $c->otro($u);
            $perfil = ChatPerfilController::datos($o);
            $ultimo = $this->visibles($c, $u)->latest('id')->first();
            $mio = $ultimo && (int) $ultimo->user_id === (int) $u->id && !$ultimo->eliminado_en && $ultimo->tipo !== 'evento';

            return [
                'perfil' => $perfil,
                'ultimo' => self::resumen($ultimo),
                'ultimo_tipo' => $ultimo?->eliminado_en ? 'eliminado' : ($ultimo?->una_vez ? 'una_vez' : $ultimo?->tipo),
                'ultimo_mio' => $mio,
                'ultimo_estado' => $mio ? $this->palomita($ultimo, $c, $u) : null,
                'fecha' => $ultimo?->created_at?->toIso8601String(),
                'id' => $c->id,
                'nombre' => $perfil['nombre'],
                'rol' => $perfil['rol'],
                'estado' => $this->estadoDe($c, $o),
                'temporal' => (int) $c->temporal_segundos,
                'nuevos' => $this->visibles($c, $u)
                    ->where('id', '>', $c->{$c->lectura($u)})
                    ->whereNull('eliminado_en')
                    ->where('user_id', '!=', $u->id)
                    ->count(),
            ];
        })->values();

        return response()
            ->json(['chats' => $filas, 'total' => $filas->sum('nuevos')])
            ->header('Cache-Control', 'no-store');
    }

    /** enviado | entregado | leido */
    private function palomita(JzMensaje $m, JzChat $c, User $u): string
    {
        if ($m->id <= (int) $c->{$this->colOtro($c, $u, 'leido')}) {
            return 'leido';
        }

        return $m->id <= (int) $c->{$this->colOtro($c, $u, 'entregado')} ? 'entregado' : 'enviado';
    }

    public function contactos(Request $r)
    {
        $u = $r->user();
        abort_unless(ChatAcceso::habilitado($u), 403);
        $q = mb_substr(trim((string) $r->query('q')), 0, 80);

        return response()->json(
            ChatAcceso::contactos($u)
                ->with('cyber')
                ->when($q, fn ($w) => $w->where(fn ($n) => $n
                    ->where('name', 'like', '%'.$q.'%')
                    ->orWhereHas('cliente', fn ($c) => $c->where(fn ($n) => $n
                        ->where('primer_nombre', 'like', '%'.$q.'%')
                        ->orWhere('primer_apellido', 'like', '%'.$q.'%')))))
                ->orderBy('name')
                ->limit(80)
                ->get()
                ->filter(fn ($o) => ChatAcceso::puede($u, $o))
                ->map(fn ($o) => ChatPerfilController::datos($o))
                ->values(),
        );
    }

    public function abrir(Request $r)
    {
        $d = $r->validate(['user_id' => 'required|integer']);
        $o = User::findOrFail($d['user_id']);
        abort_unless(ChatAcceso::puede($r->user(), $o), 403);
        $ids = [$r->user()->id, $o->id];
        sort($ids);
        $c = JzChat::firstOrCreate(['uno_id' => $ids[0], 'dos_id' => $ids[1]]);

        return response()->json(['id' => $c->id]);
    }

    public function mensajes(Request $r, JzChat $chat)
    {
        $this->autorizar($r, $chat);
        $d = $r->validate([
            'antes' => 'nullable|integer|min:1',
            'despues' => 'nullable|integer|min:0',
        ]);
        $u = $r->user();
        $this->marcarEntregado($chat, $u);
        $q = $this->visibles($chat, $u)->with(['respuesta.usuario', 'reacciones', 'usuario']);
        if (!empty($d['antes'])) {
            $q->where('id', '<', $d['antes']);
        }
        if (isset($d['despues'])) {
            $q->where('id', '>', $d['despues']);
        }
        $incremental = isset($d['despues']);
        $filas = $incremental
            ? $q->orderBy('id')->limit(60)->get()
            : $q->orderByDesc('id')->limit(60)->get()->reverse()->values();
        $o = $chat->otro($u);
        $ctx = $this->contexto($chat, $u);

        return response()
            ->json([
                'mensajes' => $filas->map(fn ($m) => $this->dato($m, $u, $ctx))->values(),
                'ultimo' => (int) $chat->mensajes()->max('id'),
                'otro_leido' => (int) $chat->{$this->colOtro($chat, $u, 'leido')},
                'otro_entregado' => (int) $chat->{$this->colOtro($chat, $u, 'entregado')},
                'estado' => $this->estadoDe($chat, $o),
                'en_linea' => (bool) Cache::get('jz-online-'.$o->id),
                'visto' => Cache::get('jz-visto-'.$o->id),
                'temporal' => (int) $chat->temporal_segundos,
                'mas' => !$incremental && $filas->count() === 60,
            ])
            ->header('Cache-Control', 'no-store');
    }

    private function contexto(JzChat $chat, User $u): array
    {
        return [
            'chat' => $chat,
            'leido' => (int) $chat->{$this->colOtro($chat, $u, 'leido')},
            'entregado' => (int) $chat->{$this->colOtro($chat, $u, 'entregado')},
            'ocultos' => DB::table('jz_mensajes_ocultos')->where('user_id', $u->id)->pluck('mensaje_id')->flip()->all(),
        ];
    }

    private function dato(JzMensaje $m, User $u, array $ctx): array
    {
        $oculto = isset($ctx['ocultos'][$m->id]);
        $eliminado = (bool) $m->eliminado_en;
        $mio = (int) $m->user_id === (int) $u->id;
        $vacio = $oculto || $eliminado;
        $meta = $m->meta ?? [];
        $d = [
            'id' => $m->id,
            'mio' => $mio,
            'oculto' => $oculto,
            'eliminado' => $eliminado,
            'editado' => (bool) $m->editado_en,
            'tipo' => $eliminado ? 'eliminado' : ($m->tipo ?: ($m->archivo ? $this->tipoLegado($m->mime) : 'texto')),
            'texto' => $vacio || $m->una_vez ? '' : ($m->tipo === 'evento' ? self::textoEvento($m, $u) : (string) $m->texto),
            'nombre' => $vacio ? null : $m->nombre,
            'mime' => $vacio ? null : $m->mime,
            'bytes' => $vacio ? null : $m->bytes,
            'miniatura' => null,
            'archivo' => null,
            'sistema' => (bool) $m->sistema,
            'hora' => $m->created_at->toIso8601String(),
            'estado' => $mio ? ($m->id <= $ctx['leido'] ? 'leido' : ($m->id <= $ctx['entregado'] ? 'entregado' : 'enviado')) : null,
            'leido' => $m->id <= $ctx['leido'],
            'reenviado' => (bool) $m->reenviado,
            'expira' => $m->expira_en?->toIso8601String(),
            'una_vez' => (bool) $m->una_vez,
            'abierto' => (bool) $m->abierto_en,
            'escuchado' => (bool) $m->escuchado_en,
            'meta' => $vacio ? [] : array_intersect_key($meta, array_flip(['duracion', 'ancho', 'alto', 'ondas', 'procesando', 'error_video', 'hls_pendiente'])),
            'reacciones' => [],
            'respuesta' => null,
            'driver' => null,
        ];
        if ($vacio) {
            return $d;
        }
        if ($m->archivo && !$m->una_vez) {
            $d['archivo'] = route('chat.archivo', $m);
            $d['descarga'] = route('chat.archivo', [$m, 'descargar' => 1]);
            $d['miniatura'] = $m->miniatura ? route('chat.archivo', [$m, 'mini' => 1]) : null;
            // Video largo partido en pedacitos (HLS): se reproduce por partes, como en Netflix.
            $d['hls'] = !empty($meta['hls']['var']) || !empty($meta['hls']['seg']) ? route('chat.archivo', [$m, 'hls' => 'lista']) : null;
        }
        if ($m->una_vez) {
            // Ni miniatura ni enlace: se pide con «abrir» y solo lo puede abrir quien lo recibió, una vez.
            $d['puede_abrir'] = !$mio && !$m->abierto_en;
        }
        $d['reacciones'] = $m->reacciones
            ->groupBy('emoji')
            ->map(fn ($g, $e) => ['emoji' => $e, 'n' => $g->count(), 'mia' => $g->contains('user_id', $u->id)])
            ->values()
            ->all();
        if ($m->respuesta_id && ($p = $m->respuesta)) {
            $quien = (int) $p->user_id === (int) $u->id;
            $d['respuesta'] = [
                'id' => $p->id,
                'mio' => $quien,
                'nombre' => $quien ? 'Usted' : ($p->usuario ? ChatPerfilController::datos($p->usuario)['nombre'] : ''),
                'texto' => isset($ctx['ocultos'][$p->id]) || ($p->expira_en && $p->expira_en->isPast()) ? 'Mensaje no disponible' : self::resumen($p),
                'tipo' => $p->eliminado_en ? 'eliminado' : ($p->una_vez ? 'una_vez' : $p->tipo),
                'mini' => !$p->eliminado_en && !$p->una_vez && $p->miniatura && !isset($ctx['ocultos'][$p->id]) ? route('chat.archivo', [$p, 'mini' => 1]) : null,
            ];
        }
        if ($m->tipo === 'driver') {
            $d['driver'] = $this->tarjetaDriver($meta, $u);
        }

        return $d;
    }

    private function tipoLegado(?string $mime): string
    {
        return match (true) {
            str_starts_with((string) $mime, 'image/') => 'foto',
            str_starts_with((string) $mime, 'audio/') => 'audio',
            str_starts_with((string) $mime, 'video/') => 'video',
            default => 'documento',
        };
    }

    private function tarjetaDriver(array $meta, User $u): array
    {
        $item = !empty($meta['uuid']) ? Item::where('uuid', $meta['uuid'])->first() : null;
        $acceso = app(DriverAcceso::class);
        $puede = $item && !$item->eliminado_en && $acceso->puedeVer($u, $item);
        $t = [
            'nombre' => $meta['nombre'] ?? 'Archivo',
            'tipo' => $meta['tipo'] ?? 'archivo',
            'clase' => $meta['clase'] ?? null,
            'ext' => $meta['ext'] ?? null,
            'tamano' => (int) ($meta['tamano'] ?? 0),
            'acceso' => $puede,
            'url' => null,
            'mini' => null,
        ];
        if ($puede) {
            $t['url'] = route('driver.index', [$item->tipo === 'carpeta' ? 'c' : 'f' => $item->uuid]);
            if ($item->tipo === 'archivo') {
                $t['mini'] = Presentador::privado($acceso)->item($item, $u)['mini'] ?? null;
            }
        }

        return $t;
    }

    public function sincronizar(Request $r, JzChat $chat)
    {
        $this->autorizar($r, $chat);
        $d = $r->validate(['ids' => 'required|array|max:200', 'ids.*' => 'integer|min:1']);
        $u = $r->user();
        $ctx = $this->contexto($chat, $u);
        $vivos = $this->visibles($chat, $u)->with(['respuesta.usuario', 'reacciones', 'usuario'])->whereIn('id', $d['ids'])->get();

        return response()
            ->json([
                'mensajes' => $vivos->map(fn ($m) => $this->dato($m, $u, $ctx))->values(),
                // Desaparecidos (temporales vencidos u ocultos en otro dispositivo): el cliente los quita.
                'quitar' => array_values(array_diff(array_map('intval', $d['ids']), $vivos->pluck('id')->all())),
            ])
            ->header('Cache-Control', 'no-store');
    }

    private function mensajeDelChat(Request $r, JzMensaje $m): void
    {
        $this->autorizar($r, $m->chat);
        abort_if($m->expira_en && $m->expira_en->isPast(), 404);
    }

    public function editarMensaje(Request $r, JzMensaje $mensaje)
    {
        $this->mensajeDelChat($r, $mensaje);
        abort_unless((int) $mensaje->user_id === (int) $r->user()->id, 403);
        $d = $r->validate(['texto' => 'required|string|max:6000']);
        abort_unless(trim($d['texto']) !== '', 422);
        abort_if($mensaje->una_vez || in_array($mensaje->tipo, ['voz', 'audio', 'documento', 'driver', 'evento'], true), 422, 'Este mensaje no se puede editar.');
        abort_if($mensaje->created_at->lt(now()->subMinutes(self::EDITAR_MINUTOS)), 422, 'Solo se puede editar durante los primeros '.self::EDITAR_MINUTOS.' minutos.');
        DB::transaction(function () use ($mensaje, $d) {
            $m = JzMensaje::lockForUpdate()->findOrFail($mensaje->id);
            abort_if($m->eliminado_en, 409);
            $m->update(['texto' => trim($d['texto']), 'editado_en' => now()]);
        });

        return response()->json(['ok' => true]);
    }

    public function eliminarMensaje(Request $r, JzMensaje $mensaje)
    {
        $this->autorizar($r, $mensaje->chat);
        $d = $r->validate(['para' => 'required|in:mi,todos']);
        if ($d['para'] === 'mi') {
            DB::table('jz_mensajes_ocultos')->insertOrIgnore(['mensaje_id' => $mensaje->id, 'user_id' => $r->user()->id]);
        } else {
            abort_unless((int) $mensaje->user_id === (int) $r->user()->id, 403);
            abort_if($mensaje->tipo === 'evento', 422);
            abort_if($mensaje->created_at->lt(now()->subHours(self::BORRAR_TODOS_HORAS)), 422, 'Ya no se puede eliminar para todos. Puede eliminarlo solo para usted.');
            DB::transaction(function () use ($mensaje) {
                $m = JzMensaje::lockForUpdate()->findOrFail($mensaje->id);
                $this->vaciar($m);
            });
        }

        return response()->json(['ok' => true]);
    }

    /** Borra contenido y archivos de un mensaje dejando la marca «Se eliminó este mensaje». */
    private function vaciar(JzMensaje $m): void
    {
        $files = ChatAdjunto::archivosDe($m->archivo, $m->miniatura, $m->meta);
        $m->reacciones()->delete();
        $m->update([
            'texto' => null, 'archivo' => null, 'miniatura' => null, 'nombre' => null, 'mime' => null, 'bytes' => 0,
            'meta' => null, 'llave' => null, 'eliminado_en' => now(),
        ]);
        DB::afterCommit(fn () => Storage::disk('local')->delete($files));
    }

    public function archivos(Request $r, JzChat $chat)
    {
        $this->autorizar($r, $chat);
        $d = $r->validate(['antes' => 'nullable|integer|min:1', 'clase' => 'nullable|in:medios,documentos']);
        $rows = $this->visibles($chat, $r->user())
            ->whereNull('eliminado_en')
            ->where('una_vez', false)
            ->whereNotNull('archivo')
            ->when(($d['clase'] ?? null) === 'medios', fn ($q) => $q->where(fn ($w) => $w->whereIn('tipo', ['foto', 'video'])->orWhere('mime', 'like', 'image/%')))
            ->when(($d['clase'] ?? null) === 'documentos', fn ($q) => $q->where(fn ($w) => $w->whereNotIn('tipo', ['foto', 'video'])->orWhereNull('tipo'))->where('mime', 'not like', 'image/%'))
            ->when($d['antes'] ?? null, fn ($q, $id) => $q->where('id', '<', $id))
            ->orderByDesc('id')
            ->limit(31)
            ->get();
        $mas = $rows->count() > 30;
        $rows = $rows->take(30);

        return response()
            ->json([
                'archivos' => $rows->map(fn ($m) => [
                    'id' => $m->id,
                    'nombre' => $m->nombre,
                    'mime' => $m->mime,
                    'tipo' => $m->tipo ?: $this->tipoLegado($m->mime),
                    'bytes' => $m->bytes,
                    'duracion' => $m->meta['duracion'] ?? null,
                    'hora' => $m->created_at->toIso8601String(),
                    'archivo' => route('chat.archivo', $m),
                    'miniatura' => $m->miniatura ? route('chat.archivo', [$m, 'mini' => 1]) : null,
                ])->values(),
                'mas' => $mas,
                'antes' => $rows->last()?->id,
            ])
            ->header('Cache-Control', 'no-store');
    }

    public function leer(Request $r, JzChat $chat)
    {
        $this->autorizar($r, $chat);
        $d = $r->validate(['hasta' => 'required|integer|min:0']);
        $v = min($d['hasta'], (int) $chat->mensajes()->max('id'));
        $col = $chat->lectura($r->user());
        JzChat::whereKey($chat->id)->where($col, '<', $v)->update([$col => $v]);
        $ent = $this->colMia($chat, $r->user(), 'entregado');
        JzChat::whereKey($chat->id)->where($ent, '<', $v)->update([$ent => $v]);

        return response()->json(['ok' => true]);
    }

    /** «escribiendo…» o «grabando audio…» durante unos segundos. */
    public function estado(Request $r, JzChat $chat)
    {
        $this->autorizar($r, $chat);
        $d = $r->validate(['estado' => 'required|in:escribiendo,grabando,nada']);
        $k = 'jz-estado-'.$chat->id.'-'.$r->user()->id;
        $d['estado'] === 'nada' ? Cache::forget($k) : Cache::put($k, $d['estado'], now()->addSeconds(6));
        Cache::put('jz-online-'.$r->user()->id, true, now()->addSeconds(45));

        return response()->json(['ok' => true]);
    }

    // ── Subidas por partes (videos de hasta 1 GB aunque Nginx o PHP acepten poco por petición)

    public function iniciarSubida(Request $r, JzChat $chat)
    {
        $this->autorizar($r, $chat);
        $d = $r->validate(['nombre' => 'required|string|max:200', 'tamano' => 'required|integer|min:1']);
        $max = ChatAdjunto::maximoBytes($d['nombre']);
        if ($max === null) {
            throw ValidationException::withMessages(['archivo' => 'Ese tipo de archivo no se puede enviar. Use fotos, videos, audio, PDF, Office o texto.']);
        }
        if ($d['tamano'] > $max) {
            throw ValidationException::withMessages(['archivo' => 'El archivo supera el máximo permitido ('.($max >= 1024 ** 3 ? round($max / 1024 ** 3).' GB' : round($max / 1024 ** 2).' MB').').']);
        }
        abort_if(JzSubida::where('user_id', $r->user()->id)->count() >= 20, 429, 'Tiene demasiados envíos en curso.');
        $s = JzSubida::create(['user_id' => $r->user()->id, 'chat_id' => $chat->id, 'nombre' => $d['nombre'], 'tamano' => $d['tamano']]);
        \Illuminate\Support\Facades\File::ensureDirectoryExists(ChatAdjunto::raiz().'/subidas', 0700);
        touch(ChatAdjunto::parte($s));

        return response()->json(['subida' => $s->id, 'trozo' => ChatAdjunto::trozo(), 'recibido' => 0]);
    }

    private function subida(Request $r, string $id): JzSubida
    {
        $s = Str::isUuid($id) ? JzSubida::whereKey($id)->where('user_id', $r->user()->id)->first() : null;
        abort_unless($s, 404, 'El envío ya no existe. Vuelva a intentarlo.');

        return $s;
    }

    public function trozo(Request $r, string $subida)
    {
        $s = $this->subida($r, $subida);
        $r->validate(['indice' => 'required|integer|min:0', 'trozo' => 'required|file']);
        $i = (int) $r->input('indice');
        if ($i < $s->trozos) {
            return response()->json(['recibido' => (int) $s->recibido, 'trozos' => $s->trozos]);
        }
        $bytes = $r->file('trozo')->getSize();
        if ($i !== $s->trozos || $bytes > ChatAdjunto::TROZO || $s->recibido + $bytes > $s->tamano) {
            return response()->json(['message' => 'La parte no coincide. Reintentando…', 'recibido' => (int) $s->recibido, 'trozos' => $s->trozos], 409);
        }
        $out = fopen(ChatAdjunto::parte($s), 'ab');
        $in = fopen($r->file('trozo')->getRealPath(), 'rb');
        stream_copy_to_stream($in, $out);
        fclose($in);
        fclose($out);
        clearstatcache(true, ChatAdjunto::parte($s));
        $s->update(['recibido' => filesize(ChatAdjunto::parte($s)), 'trozos' => $s->trozos + 1]);

        return response()->json(['recibido' => (int) $s->recibido, 'trozos' => $s->trozos]);
    }

    public function cancelarSubida(Request $r, string $subida)
    {
        ChatAdjunto::descartar($this->subida($r, $subida));

        return response()->json(['ok' => true]);
    }

    public function enviar(Request $r, JzChat $chat)
    {
        $this->autorizar($r, $chat);
        $d = $r->validate([
            'texto' => 'nullable|string|max:6000',
            'clave' => 'required|uuid',
            'archivo' => 'nullable|file|max:51200',
            'subida' => 'nullable|uuid',
            'sistema' => 'nullable|boolean',
            'respuesta_id' => 'nullable|integer',
            'una_vez' => 'nullable|boolean',
            'voz' => 'nullable|boolean',
            'ondas' => 'nullable|array|max:64',
            'ondas.*' => 'integer|min:0|max:100',
        ]);
        $u = $r->user();
        $tieneArchivo = $r->hasFile('archivo') || !empty($d['subida']);
        abort_unless(trim($d['texto'] ?? '') !== '' || $tieneArchivo, 422, 'Escriba un mensaje o adjunte un archivo.');
        $prev = JzMensaje::where('user_id', $u->id)->where('clave', $d['clave'])->first();
        if ($prev) {
            abort_unless((int) $prev->chat_id === (int) $chat->id, 409);
            if (!empty($d['subida'])) {
                JzSubida::whereKey($d['subida'])->where('user_id', $u->id)->get()->each(fn ($s) => ChatAdjunto::descartar($s));
            }

            return response()->json(['ok' => true, 'id' => $prev->id]);
        }
        $respuesta = null;
        if (!empty($d['respuesta_id'])) {
            $respuesta = $this->visibles($chat, $u)->whereKey($d['respuesta_id'])->first();
            abort_unless($respuesta, 422, 'El mensaje que quiere responder ya no existe.');
        }
        $archivo = [];
        if ($tieneArchivo) {
            $s = !empty($d['subida'])
                ? $this->subida($r, $d['subida'])
                : ChatAdjunto::subidaDe($r->file('archivo'), $u->id, $chat->id);
            abort_unless((int) $s->chat_id === (int) $chat->id, 403);
            try {
                $archivo = ChatAdjunto::guardar($s, $r->boolean('voz'), $d['ondas'] ?? []);
            } finally {
                ChatAdjunto::descartar($s);
            }
        }
        $unaVez = $r->boolean('una_vez') && in_array($archivo['tipo'] ?? null, ['foto', 'video'], true);
        try {
            $msg = DB::transaction(function () use ($u, $chat, $d, $archivo, $r, $respuesta, $unaVez) {
                $c = JzChat::lockForUpdate()->findOrFail($chat->id);
                $msg = JzMensaje::firstOrCreate(
                    ['user_id' => $u->id, 'clave' => $d['clave']],
                    [
                        'chat_id' => $chat->id,
                        'texto' => trim($d['texto'] ?? ''),
                        'tipo' => $archivo['tipo'] ?? 'texto',
                        'sistema' => $u->esAdmin() && $r->boolean('sistema'),
                        'respuesta_id' => $respuesta?->id,
                        'una_vez' => $unaVez,
                        'expira_en' => $c->temporal_segundos ? now()->addSeconds($c->temporal_segundos) : null,
                    ] + $archivo,
                );
                abort_unless((int) $msg->chat_id === (int) $chat->id, 409);
                if (!$msg->wasRecentlyCreated && isset($archivo['archivo'])) {
                    ChatAdjunto::borrar($archivo['archivo'], $archivo['miniatura'] ?? null);
                }
                $c->touch();

                return $msg;
            });
        } catch (\Throwable $e) {
            if (isset($archivo['archivo'])) {
                ChatAdjunto::borrar($archivo['archivo'], $archivo['miniatura'] ?? null);
            }
            throw $e;
        }
        if (!empty($msg->meta['procesando']) || !empty($msg->meta['hls_pendiente'])) {
            ChatAdjunto::despacharConversion($msg->id);
        }
        Cache::forget('jz-estado-'.$chat->id.'-'.$u->id);

        return response()->json(['ok' => true, 'id' => $msg->id], 201);
    }

    public function reaccion(Request $r, JzMensaje $mensaje)
    {
        $this->mensajeDelChat($r, $mensaje);
        $d = $r->validate(['emoji' => 'nullable|string|max:16']);
        abort_if($mensaje->eliminado_en || $mensaje->tipo === 'evento', 422);
        $e = trim((string) ($d['emoji'] ?? ''));
        // Solo emojis: nada de letras, números, etiquetas ni código.
        abort_if($e !== '' && (preg_match('/[\p{L}\p{N}<>&"\'\s]/u', $e) || !preg_match('/\p{So}|\p{Sk}|[\x{1F000}-\x{1FAFF}]|[\x{2600}-\x{27BF}]/u', $e) || mb_strlen($e) > 8), 422, 'Reacción no válida.');
        if ($e === '') {
            JzReaccion::where('mensaje_id', $mensaje->id)->where('user_id', $r->user()->id)->delete();
        } else {
            JzReaccion::updateOrCreate(['mensaje_id' => $mensaje->id, 'user_id' => $r->user()->id], ['emoji' => $e]);
        }
        $mensaje->chat->touch();

        return response()->json(['ok' => true]);
    }

    /** El micrófono de la nota de voz se pone de color cuando la otra persona la escuchó. */
    public function escuchado(Request $r, JzMensaje $mensaje)
    {
        $this->mensajeDelChat($r, $mensaje);
        if ((int) $mensaje->user_id !== (int) $r->user()->id && !$mensaje->escuchado_en) {
            JzMensaje::whereKey($mensaje->id)->whereNull('escuchado_en')->update(['escuchado_en' => now()]);
        }

        return response()->json(['ok' => true]);
    }

    /** Abre un «ver una vez»: solo quien lo recibió, una sola vez. */
    public function abrirUnaVez(Request $r, JzMensaje $mensaje)
    {
        $this->mensajeDelChat($r, $mensaje);
        abort_unless($mensaje->una_vez && $mensaje->archivo && !$mensaje->eliminado_en, 404);
        abort_if((int) $mensaje->user_id === (int) $r->user()->id, 403, 'Por privacidad, tampoco quien lo envía puede volver a verlo.');
        $ok = JzMensaje::whereKey($mensaje->id)->whereNull('abierto_en')->update(['abierto_en' => now()]);
        abort_unless($ok, 410, 'Ya abrió este archivo.');

        return response()->json([
            'archivo' => route('chat.archivo', $mensaje),
            'tipo' => $mensaje->tipo,
            'mime' => $mensaje->mime,
            'segundos' => self::UNA_VEZ_SEGUNDOS,
        ]);
    }

    public function reenviar(Request $r)
    {
        $u = $r->user();
        abort_unless(ChatAcceso::habilitado($u), 403);
        $d = $r->validate([
            'mensajes' => 'required|array|min:1|max:10',
            'mensajes.*' => 'integer',
            'destinos' => 'required|array|min:1|max:5',
            'destinos.*' => 'integer',
        ]);
        $origenes = JzMensaje::with('chat')->whereIn('id', $d['mensajes'])->orderBy('id')->get();
        abort_unless($origenes->count() === count(array_unique($d['mensajes'])), 404);
        foreach ($origenes as $m) {
            $this->mensajeDelChat($r, $m);
            abort_if($m->eliminado_en || $m->una_vez || $m->tipo === 'evento' || !empty($m->meta['procesando'])
                || DB::table('jz_mensajes_ocultos')->where('mensaje_id', $m->id)->where('user_id', $u->id)->exists(), 422, 'Algún mensaje ya no se puede reenviar.');
        }
        $destinos = [];
        foreach (array_unique($d['destinos']) as $id) {
            $o = User::findOrFail($id);
            abort_unless(ChatAcceso::puede($u, $o), 403);
            $ids = [$u->id, $o->id];
            sort($ids);
            $destinos[] = [JzChat::firstOrCreate(['uno_id' => $ids[0], 'dos_id' => $ids[1]]), $o];
        }
        $creados = [];
        foreach ($destinos as [$c, $o]) {
            foreach ($origenes as $m) {
                $meta = $m->meta;
                if ($m->tipo === 'driver') {
                    $item = Item::where('uuid', $meta['uuid'] ?? '')->first();
                    if (!$item || !$this->compartirDriver($u, $o, $item)) {
                        continue;
                    }
                }
                $archivo = ChatAdjunto::copiar($m->archivo);
                $mini = ChatAdjunto::copiar($m->miniatura);
                if (!empty($meta['hls']['archivo'])) {
                    $meta['hls']['archivo'] = ChatAdjunto::copiar($meta['hls']['archivo']);
                }
                $creados[] = JzMensaje::create([
                    'chat_id' => $c->id, 'user_id' => $u->id, 'clave' => (string) Str::uuid(),
                    'texto' => $m->texto, 'tipo' => $m->tipo === 'voz' ? 'audio' : $m->tipo, 'reenviado' => true,
                    'archivo' => $archivo, 'miniatura' => $mini, 'llave' => $archivo ? $m->llave : null,
                    'nombre' => $m->nombre ?: ($m->tipo === 'voz' ? 'Nota de voz.'.(str_contains((string) $m->mime, 'ogg') ? 'ogg' : 'webm') : null),
                    'mime' => $m->mime, 'bytes' => $m->bytes, 'meta' => $meta,
                    'expira_en' => $c->temporal_segundos ? now()->addSeconds($c->temporal_segundos) : null,
                ])->id;
            }
            $c->touch();
        }

        return response()->json(['ok' => true, 'enviados' => count($creados)]);
    }

    public function temporal(Request $r, JzChat $chat)
    {
        $this->autorizar($r, $chat);
        $d = $r->validate(['segundos' => 'required|integer|in:'.implode(',', self::TEMPORALES)]);
        $s = (int) $d['segundos'];
        if ((int) $chat->temporal_segundos === $s) {
            return response()->json(['ok' => true]);
        }
        DB::transaction(function () use ($chat, $s, $r) {
            $chat->update(['temporal_segundos' => $s ?: null]);
            JzMensaje::create([
                'chat_id' => $chat->id, 'user_id' => $r->user()->id, 'clave' => (string) Str::uuid(),
                'tipo' => 'evento', 'texto' => '', 'meta' => ['accion' => 'temporal', 'segundos' => $s],
            ]);
        });

        return response()->json(['ok' => true]);
    }

    /** Lista de mi Driver para elegir qué enviar (solo quien tiene acceso al módulo). */
    public function enviarDriver(Request $r, JzChat $chat)
    {
        $this->autorizar($r, $chat);
        $u = $r->user();
        abort_unless(DriverAcceso::puedeEntrar($u), 403);
        $d = $r->validate(['items' => 'required|array|min:1|max:10', 'items.*' => 'uuid', 'texto' => 'nullable|string|max:2000']);
        $o = $chat->otro($u);
        $items = Item::vivos()->whereIn('uuid', $d['items'])->get();
        abort_unless($items->count() === count(array_unique($d['items'])), 404);
        $acceso = app(DriverAcceso::class);
        foreach ($items as $i) {
            abort_unless($acceso->puedeVer($u, $i), 403);
            if (!$acceso->esDueno($u) && !$acceso->puedeVer($o, $i)) {
                throw ValidationException::withMessages(['items' => '«'.$i->nombre.'»: la otra persona no tiene acceso a ese archivo del Driver. Solo el administrador puede compartirlo.']);
            }
        }
        DB::transaction(function () use ($items, $u, $o, $chat, $d) {
            $c = JzChat::lockForUpdate()->findOrFail($chat->id);
            foreach ($items as $k => $i) {
                $this->compartirDriver($u, $o, $i);
                JzMensaje::create([
                    'chat_id' => $c->id, 'user_id' => $u->id, 'clave' => (string) Str::uuid(), 'tipo' => 'driver',
                    'texto' => $k === $items->count() - 1 ? trim($d['texto'] ?? '') : '',
                    'meta' => ['uuid' => $i->uuid, 'nombre' => $i->nombre, 'tipo' => $i->tipo, 'clase' => $i->clase, 'ext' => $i->ext, 'tamano' => (int) $i->tamano],
                    'expira_en' => $c->temporal_segundos ? now()->addSeconds($c->temporal_segundos) : null,
                ]);
            }
            $c->touch();
        });

        return response()->json(['ok' => true], 201);
    }

    /** El administrador (dueño del Driver) da permiso «ver» a quien recibe; los demás solo comparten lo que ya ve. */
    private function compartirDriver(User $de, User $para, Item $i): bool
    {
        $acceso = app(DriverAcceso::class);
        if ($acceso->puedeVer($para, $i)) {
            return true;
        }
        if (!$acceso->esDueno($de)) {
            return false;
        }
        Permiso::firstOrCreate(['item_id' => $i->id, 'user_id' => $para->id], ['rol' => 'ver', 'descargar' => true, 'creado_por' => $de->id]);
        app(\App\Services\Driver\Almacen::class)->evento($i, $de, 'compartir', 'Enviado por chat a '.ChatPerfilController::datos($para)['nombre'].' · puede ver');

        return true;
    }

    /**
     * Video por pedacitos: «lista» (las calidades), «l1» (lista de la calidad 1) o «1-23» (pedacito 23 de la calidad 1).
     * Cada pedido descifra solo su parte del archivo.
     */
    private function pedacito(JzMensaje $m, string $cual)
    {
        $h = $m->meta['hls'] ?? null;
        abort_if($m->una_vez || !$h || !Storage::disk('local')->exists($h['archivo'] ?? ''), 404);
        // Formato anterior (una sola calidad): se ve como una calidad más.
        $vars = $h['var'] ?? (isset($h['seg']) ? [['ancho' => 0, 'alto' => 0, 'banda' => 2000000, 'codecs' => 'avc1.4d4028,mp4a.40.2', 'seg' => $h['seg']]] : []);
        abort_unless($vars, 404);
        $V = \App\Services\VideoHls::class;
        if ($cual === 'lista') {
            return response($V::maestra($vars, fn (int $k) => route('chat.archivo', [$m, 'hls' => 'l'.$k])), 200, $V::cabeceras(true));
        }
        if (preg_match('/^l(\d{1,2})$/D', $cual, $x)) {
            abort_unless(isset($vars[(int) $x[1]]), 404);
            $k = (int) $x[1];

            return response($V::lista(array_column($vars[$k]['seg'], 0), fn (int $n) => route('chat.archivo', [$m, 'hls' => $k.'-'.$n])), 200, $V::cabeceras(true));
        }
        if (ctype_digit($cual)) {
            $cual = '0-'.$cual; // enlaces del formato anterior
        }
        abort_unless(preg_match('/^(\d{1,2})-(\d{1,6})$/D', $cual, $x) && isset($vars[(int) $x[1]]['seg'][(int) $x[2]]), 404);
        [, $inicio, $largo] = $vars[(int) $x[1]]['seg'][(int) $x[2]];
        $llave = \Illuminate\Support\Facades\Crypt::decryptString($h['llave']);
        $ruta = ChatAdjunto::ruta($h['archivo']);

        return new \Symfony\Component\HttpFoundation\StreamedResponse(function () use ($ruta, $llave, $inicio, $largo) {
            ChatCifrado::descifrarRango($ruta, $llave, (int) $inicio, (int) $inicio + (int) $largo - 1, function ($d) {
                echo $d;
            });
        }, 200, $V::cabeceras(false) + ['Content-Length' => (string) $largo]);
    }

    public function archivo(Request $r, JzMensaje $mensaje)
    {
        $this->autorizar($r, $mensaje->chat);
        abort_if(
            $mensaje->eliminado_en
            || ($mensaje->expira_en && $mensaje->expira_en->isPast())
            || DB::table('jz_mensajes_ocultos')->where('mensaje_id', $mensaje->id)->where('user_id', $r->user()->id)->exists(),
            404,
        );
        abort_unless($mensaje->archivo && Storage::disk('local')->exists($mensaje->archivo), 404);
        if ($r->filled('hls')) {
            return $this->pedacito($mensaje, (string) $r->query('hls'));
        }
        $mini = $r->boolean('mini') && $mensaje->miniatura;
        if ($mensaje->una_vez) {
            abort_if($mini || $r->boolean('descargar'), 403);
            abort_if((int) $mensaje->user_id === (int) $r->user()->id, 403);
            abort_unless($mensaje->abierto_en && $mensaje->abierto_en->gt(now()->subSeconds(self::UNA_VEZ_SEGUNDOS)), 410, 'Este archivo ya se abrió.');
        }
        $path = $mini ? $mensaje->miniatura : $mensaje->archivo;
        $mime = $mini ? 'image/jpeg' : (string) $mensaje->mime;
        $enLinea = !$r->boolean('descargar') && preg_match('~^(image|audio|video)/~', $mime);
        if ($mensaje->llave) {
            $llave = $mini ? ($mensaje->meta['llave_mini'] ?? null) : $mensaje->llave;
            abort_unless($llave, 404);
            $nombre = $mini ? 'miniatura.jpg' : ($mensaje->nombre ?: 'archivo');
            $res = ChatCifrado::respuesta($r, ChatAdjunto::ruta($path), $llave, $mime, $nombre, $enLinea ? 'inline' : 'attachment');
            if ($mini) {
                $res->headers->set('Cache-Control', 'private, max-age=86400');
            }

            return $res;
        }
        // Adjuntos anteriores a este cambio (sin cifrar).
        $headers = [
            'Content-Type' => $mime,
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store',
            'Content-Security-Policy' => "sandbox; default-src 'none'",
        ];
        if ($enLinea) {
            return response()->file(Storage::disk('local')->path($path), $headers);
        }

        return Storage::disk('local')->download($mensaje->archivo, $mensaje->nombre, $headers);
    }
}
