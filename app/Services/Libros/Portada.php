<?php

namespace App\Services\Libros;

use App\Models\Libros\Libro;
use App\Services\CvPdf;
use App\Support\Archivos;

/** Portada del libro impreso (contraportada + lomo + portada, con sangrado) y portada del eBook (JPG). */
class Portada
{
    private function datos(Libro $libro, int $paginas, string $modo, float $u): array
    {
        return [
            'libro' => $libro, 'p' => Kdp::portada($paginas, $libro->tamano, $libro->papel), 'conLomo' => Kdp::lomoConTexto($paginas),
            'modo' => $modo, 'u' => $u, 'imagen' => $libro->portada_imagen ? Archivos::dataUri($libro->portada_imagen) : null,
            'fuentes' => Fuentes::css(['Cinzel', 'Playfair Display', 'Lora', 'Montserrat']),
        ];
    }

    public function html(Libro $libro, int $paginas, string $modo = 'impresa', ?float $u = null): string
    {
        $u ??= $modo === 'ebook' ? 1600 / Kdp::tamano($libro->tamano)['ancho'] : 96;

        return view('libros.pdf.portada', $this->datos($libro, $paginas, $modo, $u))->render();
    }

    /** PDF de la portada completa para el libro impreso. */
    public function pdf(Libro $libro, int $paginas, string $destino): array
    {
        $p = Kdp::portada($paginas, $libro->tamano, $libro->papel);
        $b = CvPdf::navegador($this->html($libro, $paginas))->timeout(180)->showBackground()->margins(0, 0, 0, 0)
            ->paperSize($p['ancho'] * 25.4, $p['alto'] * 25.4, 'mm')->setOption('preferCSSPageSize', true)
            ->waitForFunction('window.tarjetaLista === true', null, 20000);
        file_put_contents($destino, $b->pdf());

        return $p;
    }

    /** Portada del eBook: JPG de 1600 px de ancho (proporción del libro). */
    public function jpg(Libro $libro, int $paginas, string $destino): void
    {
        $t = Kdp::tamano($libro->tamano);
        $alto = (int) round(1600 * $t['alto'] / $t['ancho']);
        CvPdf::navegador($this->html($libro, $paginas, 'ebook'))->timeout(180)->windowSize(1600, $alto)->setScreenshotType('jpeg', 92)
            ->waitForFunction('window.tarjetaLista === true', null, 20000)->save($destino);
    }
}
