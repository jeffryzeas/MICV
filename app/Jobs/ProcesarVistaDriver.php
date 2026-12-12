<?php

namespace App\Jobs;

use App\Models\Driver\Item;
use App\Services\Driver\Vistas;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

/** Genera las vistas previas de un archivo del Driver (miniaturas, páginas, video listo para ver). */
class ProcesarVistaDriver implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 1;

    public int $timeout = 4 * 3600 + 300;

    public function __construct(public int $itemId)
    {
        $this->onConnection('driver')->onQueue('driver');
    }

    public function handle(Vistas $vistas): void
    {
        $i = Item::find($this->itemId);
        if ($i && !$i->eliminado_en) {
            $vistas->procesar($i);
        }
    }
}
