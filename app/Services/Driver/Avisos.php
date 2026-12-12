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
        $texto = '📁 Le compartí '.($i->esCarpeta() ? 'la carpeta' : 'el archivo').' «'.$i->nombre.'» en Driver ('
            .($rol === 'editar' ? 'puede ver y editar' : 'puede verlo').'). Ábralo aquí: '.route('driver.index', [$i->esCarpeta() ? 'c' : 'f' => $i->uuid]);
        foreach ($para as $u) {
            if ($u->id === $de->id || !ChatAcceso::habilitado($u)) {
                continue;
            }
            $ids = [$u->id, $de->id];
            sort($ids);
            $chat = JzChat::firstOrCreate(['uno_id' => $ids[0], 'dos_id' => $ids[1]]);
            JzMensaje::create(['chat_id' => $chat->id, 'user_id' => $de->id, 'clave' => (string) Str::uuid(), 'texto' => $texto, 'sistema' => true]);
            $chat->touch();
            if (++$n >= 300) {
                break;
            }
        }

        return $n;
    }
}
