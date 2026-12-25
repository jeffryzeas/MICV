<?php

namespace App\Console\Commands;

use App\Models\Tarjeta;
use App\Services\CvPdf;
use App\Services\TarjetaRender;
use App\Support\TarjetaDisenos;
use Illuminate\Console\Command;

class MiniaturasTarjetas extends Command
{
    protected $signature = 'micv:miniaturas-tarjetas {--solo= : Claves separadas por coma} {--frase : Con frase, para revisar}';

    protected $description = 'Genera capturas reales de los diseños de tarjetas con datos ficticios.';

    public function handle(): int
    {
        $dir = public_path('images/tarjetas');
        is_dir($dir) || mkdir($dir, 0775, true);
        $solo = array_filter(explode(',', (string) $this->option('solo')));
        foreach (TarjetaDisenos::CATALOGO as $clave => $d) {
            if ($solo && !in_array($clave, $solo, true)) {
                continue;
            }
            $t = new Tarjeta(['diseno' => $clave, 'imagen' => 'ninguna', 'qr' => 'whatsapp', 'datos' => ['nombre' => 'Andrea Solís', 'cargo' => $d[0], 'telefono' => '+506 8888 0000',
                'correo' => 'andrea@ejemplo.com', 'web' => 'ejemplo.com', 'direccion' => 'Cartago centro'] + ($this->option('frase') ? ['frase' => 'Rápido, seguro y puntual'] : [])]);
            $im = imagecreatefromstring(CvPdf::png(TarjetaRender::html($t, 'png'), '.tj', 2));
            $mini = \App\Support\Miniatura::reducir($im, 560);
            imagewebp($mini, $dir.'/'.$clave.'.webp', 84);
            $this->line($d[0]);
        }

        return self::SUCCESS;
    }
}
