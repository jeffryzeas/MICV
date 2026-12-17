<?php

namespace App\Services;

use App\Http\Controllers\ChatController;
use App\Models\JzMensaje;
use App\Models\JzSubida;
use Illuminate\Support\Facades\DB;

class ChatLimpieza
{
    public static function ejecutar(): array
    {
        $r = ['temporales' => 0, 'una_vez' => 0, 'subidas' => 0];
        // Temporales vencidos: se borran por completo (mensaje, archivos y reacciones).
        JzMensaje::whereNotNull('expira_en')->where('expira_en', '<=', now())->orderBy('id')->chunkById(200, function ($ms) use (&$r) {
            foreach ($ms as $m) {
                ChatAdjunto::borrar(...ChatAdjunto::archivosDe($m->archivo, $m->miniatura, $m->meta));
                JzMensaje::where('respuesta_id', $m->id)->update(['respuesta_id' => null]);
                DB::table('jz_mensajes_ocultos')->where('mensaje_id', $m->id)->delete();
                $m->reacciones()->delete();
                $m->delete();
                $r['temporales']++;
            }
        });
        // «Ver una vez» abiertos: el archivo se destruye al terminar la ventana para verlo.
        JzMensaje::where('una_vez', true)->whereNotNull('archivo')->whereNotNull('abierto_en')
            ->where('abierto_en', '<', now()->subSeconds(ChatController::UNA_VEZ_SEGUNDOS))
            ->orderBy('id')->chunkById(200, function ($ms) use (&$r) {
                foreach ($ms as $m) {
                    ChatAdjunto::borrar(...ChatAdjunto::archivosDe($m->archivo, $m->miniatura, $m->meta));
                    $m->update(['archivo' => null, 'miniatura' => null, 'llave' => null, 'meta' => array_diff_key($m->meta ?? [], ['llave_mini' => 1, 'hls' => 1])]);
                    $r['una_vez']++;
                }
            });
        JzSubida::where('updated_at', '<', now()->subDay())->get()->each(function ($s) use (&$r) {
            ChatAdjunto::descartar($s);
            $r['subidas']++;
        });
        foreach (glob(ChatAdjunto::raiz().'/tmp/*') ?: [] as $d) {
            if (filemtime($d) < time() - 6 * 3600) {
                \Illuminate\Support\Facades\File::deleteDirectory($d);
            }
        }

        return $r;
    }
}
