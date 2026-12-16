<?php

namespace App\Http\Controllers\Admin\TelegramCv;

use App\Http\Controllers\Controller;
use App\Models\Actividad;
use App\Models\TelegramCvCuenta as Cuenta;
use App\Services\TelegramCvCliente;
use App\Services\TelegramCvError;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

/**
 * Bandeja de Telegram: leer y responder los chats privados de la cuenta de Telegram del sistema.
 * El navegador nunca recibe el access_hash: solo puede abrir chats que el servidor listó antes.
 */
class ChatController extends Controller
{
    private function cuenta(): Cuenta
    {
        $c = Cuenta::sistema();
        abort_unless($c->lista(), response()->json(['message' => 'Telegram del sistema no está conectado. Conéctelo en «Telegram del sistema».', 'motivo' => 'sin_cuenta'], 409));

        return $c;
    }

    private function clavePeers(Cuenta $c): string
    {
        return 'tg-chat:peers:'.$c->id.':'.$c->revision;
    }

    private function error(TelegramCvError $e)
    {
        return response()->json(['message' => $e->getMessage(), 'motivo' => $e->motivo, 'espera' => $e->espera], $e->motivo === 'ocupada' || $e->motivo === 'limite' ? 429 : 422);
    }

    public function index()
    {
        $c = Cuenta::sistema();

        return response()->view('telegram-cv.chat', ['conectada' => $c->lista(), 'cuenta' => $c])->header('Cache-Control', 'private, no-store');
    }

    public function chats(TelegramCvCliente $tg)
    {
        $c = $this->cuenta();
        try {
            // Varias pestañas abiertas comparten la misma consulta por unos segundos.
            $chats = Cache::remember('tg-chat:lista:'.$c->id.':'.$c->revision, 8, fn () => $tg->operar($c, 'chats', ['limite' => 40])['chats'] ?? []);
        } catch (TelegramCvError $e) {
            return $this->error($e);
        }
        $peers = Cache::get($this->clavePeers($c), []);
        foreach ($chats as $x) {
            $peers[(string) $x['id']] = (string) $x['access_hash'];
        }
        Cache::put($this->clavePeers($c), $peers, now()->addDays(2));

        return response()->json(collect($chats)->map(fn ($x) => collect($x)->except('access_hash')->all())->values())->header('Cache-Control', 'private, no-store');
    }

    public function mensajes(Request $r, string $id, TelegramCvCliente $tg)
    {
        $c = $this->cuenta();
        abort_unless(preg_match('/^[1-9][0-9]{0,18}$/D', $id), 404);
        $hash = Cache::get($this->clavePeers($c), [])[$id] ?? null;
        if (!$hash) {
            return response()->json(['message' => 'Abra el chat desde la lista.', 'motivo' => 'peer'], 404);
        }
        $desde = max(0, (int) $r->query('desde', 0));
        $leer = $r->boolean('leer');
        try {
            $o = Cache::remember('tg-chat:m:'.$c->id.':'.$id.':'.$desde.':'.(int) $leer, 4, fn () => $tg->operar($c, 'mensajes', ['peer' => ['id' => $id, 'access_hash' => $hash], 'desde' => $desde, 'limite' => $desde ? 50 : 40, 'leer' => $leer]));
        } catch (TelegramCvError $e) {
            return $this->error($e);
        }
        if (!empty($o['leido'])) {
            Cache::forget('tg-chat:lista:'.$c->id.':'.$c->revision);
        }

        return response()->json(['mensajes' => $o['mensajes'] ?? [], 'visto' => (int) ($o['visto'] ?? 0)])->header('Cache-Control', 'private, no-store');
    }

    public function enviar(Request $r, string $id, TelegramCvCliente $tg)
    {
        $c = $this->cuenta();
        abort_unless(preg_match('/^[1-9][0-9]{0,18}$/D', $id), 404);
        $d = $r->validate(['texto' => 'required|string|max:4096']);
        $texto = trim($d['texto']);
        if ($texto === '' || intdiv(strlen(mb_convert_encoding($texto, 'UTF-16LE', 'UTF-8')), 2) > 4096) {
            return response()->json(['message' => 'El mensaje está vacío o es demasiado largo para Telegram.'], 422);
        }
        $hash = Cache::get($this->clavePeers($c), [])[$id] ?? null;
        if (!$hash) {
            return response()->json(['message' => 'Abra el chat desde la lista.', 'motivo' => 'peer'], 404);
        }
        try {
            $o = $tg->operar($c, 'enviar', ['peer' => ['id' => $id, 'access_hash' => $hash], 'tipo' => 'mensaje', 'mensaje' => $texto, 'random_id' => (string) random_int(1, PHP_INT_MAX)]);
        } catch (TelegramCvError $e) {
            return $this->error($e);
        }
        Cache::forget('tg-chat:lista:'.$c->id.':'.$c->revision);
        Actividad::registrar('telegram_chat_respuesta', 'chat '.$id);

        return response()->json(['id' => (int) ($o['mensaje_id'] ?? 0), 'saliente' => true, 'texto' => $texto, 'tipo' => 'texto', 'fecha' => now()->timestamp]);
    }
}
