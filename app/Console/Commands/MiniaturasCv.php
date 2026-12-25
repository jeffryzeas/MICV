<?php

namespace App\Console\Commands;

use App\Services\CvDatos;
use App\Services\CvEjemplo;
use App\Services\CvPdf;
use Illuminate\Console\Command;

class MiniaturasCv extends Command
{
    protected $signature = 'micv:miniaturas-cv {--html : Guardar HTML de ejemplo para revisión} {--solo= : Claves separadas por coma}';

    protected $description = 'Genera capturas reales de las plantillas del catálogo con datos y retrato ficticios, sin crear clientes.';

    public function handle(): int
    {
        $cliente = CvEjemplo::cliente();
        $dir = public_path('images/cv');
        is_dir($dir.'/mini') || mkdir($dir.'/mini', 0775, true);
        $solo = array_filter(explode(',', (string) $this->option('solo')));
        foreach (CvDatos::DISENOS as $clave => $nombre) {
            if ($solo && !in_array($clave, $solo, true)) {
                continue;
            }
            $datos = CvDatos::armar($cliente, $clave, null, false);
            if ($clave !== 'ats') {
                $datos['foto'] = CvEjemplo::retrato();
            }
            $html = view('cv.'.$clave, $datos)->render();
            if ($this->option('html')) {
                $out = storage_path('app/ejemplos-cv');
                is_dir($out) || mkdir($out, 0775, true);
                file_put_contents($out.'/'.$clave.'.html', $html);
            } else {
                $b = CvPdf::navegador($html)->windowSize(816, 1056)->showBackground();
                if (CvDatos::esPro($clave)) {
                    $b->waitForFunction('window.cvListo===true', null, 15000);
                }
                $png = $b->screenshot();
                file_put_contents($dir.'/'.$clave.'.png', $png);
                // Versión liviana para la galería (se ven muchas a la vez).
                if (function_exists('imagewebp') && ($im = imagecreatefromstring($png))) {
                    $mini = \App\Support\Miniatura::reducir($im, 408);
                    imagewebp($mini, $dir.'/mini/'.$clave.'.webp', 82);
                }
            }
            $this->line($nombre);
        }

        return self::SUCCESS;
    }
}
