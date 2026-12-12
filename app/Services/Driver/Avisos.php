<?php

namespace App\Services\Driver;

use App\Models\Driver\Item;
use App\Models\JzChat;
use App\Models\JzMensaje;
use App\Models\User;
use App\Services\ChatAcceso;
use Illuminate\Support\Str;

/** Avisa por el chat del sistema (la campanita) cuando el admin comparte algo. */
class Avisos
{
    public function compartido(User $de, iterable $para, Item $i, string $rol): int
    {
        $n = 0;
        // Llega como tarjeta del Driver (igual que al enviar desde el chat) con una nota del permiso.
        $texto = 'Le compartí '.($i->esCarpeta() ? 'la carpeta' : 'el archivo').' «'.$i->nombre.'» en el Driver ('.($rol === 'editar' ? 'puede ver y editar' : 'puede verlo').').';
        $meta = ['uuid' => $i->uuid, 'nombre' => $i->nombre, 'tipo' => $i->tipo, 'clase' => $i->clase, 'ext' => $i->ext, 'tamano' => (int) $i->tamano];
        foreach ($para as $u) {
            if ($u->id === $de->id || !ChatAcceso::habilitado($u)) {
                continue;
            }
            $ids = [$u->id, $de->id];
            sort($ids);
            $chat = JzChat::firstOrCreate(['uno_id' => $ids[0], 'dos_id' => $ids[1]]);
            JzMensaje::create(['chat_id' => $chat->id, 'user_id' => $de->id, 'clave' => (string) Str::uuid(), 'texto' => $texto, 'tipo' => 'driver', 'meta' => $meta, 'sistema' => true,
                'expira_en' => $chat->temporal_segundos ? now()->addSeconds($chat->temporal_segundos) : null]);
            $chat->touch();
            if (++$n >= 300) {
                break;
            }
        }

        return $n;
    }
}
