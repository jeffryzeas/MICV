<?php

namespace App\Jobs;

use App\Models\Libros\Libro;
use App\Services\Libros\Epub;
use App\Services\Libros\Maquetador;
use App\Services\Libros\Portada;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Storage;

/** Arma los 4 archivos para Amazon: interior PDF, portada PDF, portada JPG del eBook y EPUB. */
class ArmarLibro implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 1;
    public int $timeout = 900;

    public function __construct(public int $libroId)
    {
        $this->onConnection('libros')->onQueue('libros');
    }

    public static function ejecutar(Libro $libro): array
    {
        $libro->refresh()->load('capitulos');
        $disco = Storage::disk('local');
        $dir = $libro->directorio();
        $disco->makeDirectory($dir);
        $base = \Illuminate\Support\Str::slug($libro->titulo) ?: 'libro';
        $rutas = ['interior' => "$dir/$base-interior.pdf", 'portada' => "$dir/$base-portada.pdf", 'portada_jpg' => "$dir/$base-portada-ebook.jpg", 'epub' => "$dir/$base.epub", 'lectura' => "$dir/$base-libro-completo.pdf"];

        $maq = new Maquetador;
        $info = $maq->armar($libro, $disco->path($rutas['interior']));
        $p = (new Portada)->pdf($libro, $info['paginas'], $disco->path($rutas['portada']));
        (new Portada)->jpg($libro, $info['paginas'], $disco->path($rutas['portada_jpg']));
        (new Epub)->armar($libro, $disco->path($rutas['portada_jpg']), $disco->path($rutas['epub']));
        // El PDF para leer es un extra: si falla, se avisa pero los archivos para Amazon quedan listos igual.
        $aviso = null;
        try {
            // El ISBN (y su código de barras) solo va en el PDF para leer: en los archivos para Amazon lo pone Amazon.
            $interior = $disco->path($rutas['interior']);
            $conIsbn = null;
            if ($libro->isbn) {
                $conIsbn = tempnam(sys_get_temp_dir(), 'isbn').'.pdf';
                $maq->interiorConIsbn($conIsbn);
                $interior = $conIsbn;
            }
            try {
                (new Portada)->libroCompleto($libro, $info['paginas'], $interior, $disco->path($rutas['lectura']));
            } finally {
                if ($conIsbn) @unlink($conIsbn);
            }
        } catch (\Throwable $e) {
            report($e);
            unset($rutas['lectura']);
            $aviso = 'Los archivos para Amazon están listos, pero no se pudo crear el «Libro completo (PDF para leer)»: '.$e->getMessage();
        }

        // Borra archivos viejos con otro nombre (si cambió el título)
        foreach ($disco->files($dir) as $f) {
            if (!in_array($f, $rutas, true)) $disco->delete($f);
        }
        $libro->forceFill(['archivos' => $rutas + ['info' => $info + ['lomo' => $p['lomo'], 'portada_ancho' => $p['ancho'], 'portada_alto' => $p['alto']]],
            'paginas' => $info['paginas'], 'estado' => 'listo', 'error' => $aviso, 'armado_en' => now()])->save();

        return $info;
    }

    public function handle(): void
    {
        $libro = Libro::with('capitulos')->find($this->libroId);
        if (!$libro) return;
        try {
            self::ejecutar($libro);
        } catch (\Throwable $e) {
            report($e);
            $libro->forceFill(['estado' => 'error', 'error' => \Illuminate\Support\Str::limit($e->getMessage(), 400)])->save();
        }
    }

    public function failed(\Throwable $e): void
    {
        Libro::whereKey($this->libroId)->update(['estado' => 'error', 'error' => 'Se tardó demasiado o falló al armar: '.\Illuminate\Support\Str::limit($e->getMessage(), 200)]);
    }
}
