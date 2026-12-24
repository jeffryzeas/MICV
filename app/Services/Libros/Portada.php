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
            'barras' => $modo === 'contra' ? self::codigoBarras($libro->isbn) : null,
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

    /** Código de barras EAN-13 del ISBN (SVG) para la contraportada del PDF para leer. */
    public static function codigoBarras(?string $isbn): ?string
    {
        $n = preg_replace('/\D/', '', (string) $isbn);
        if (strlen($n) !== 13) return null;
        try {
            $g = new \Picqer\Barcode\BarcodeGeneratorSVG;

            return preg_replace('/^.*?(?=<svg)/s', '', $g->getBarcode($n, $g::TYPE_EAN_13, 2, 70));
        } catch (\Throwable) {
            return null;
        }
    }

    public static function existe(string $programa): bool
    {
        return trim((string) shell_exec('command -v '.escapeshellarg($programa).' 2>/dev/null')) !== '';
    }

    /** Una sola página del tamaño del libro (portada o contraportada), para el PDF de lectura. */
    public function pagina(Libro $libro, int $paginas, string $cual, string $destino): void
    {
        $t = Kdp::tamano($libro->tamano);
        $b = CvPdf::navegador($this->html($libro, $paginas, $cual === 'contra' ? 'contra' : 'ebook', 96))->timeout(180)->showBackground()->margins(0, 0, 0, 0)
            ->paperSize($t['ancho'] * 25.4, $t['alto'] * 25.4, 'mm')->setOption('preferCSSPageSize', true)
            ->waitForFunction('window.tarjetaLista === true', null, 20000);
        file_put_contents($destino, $b->pdf());
    }

    /** Libro completo para leer: portada a color + interior + contraportada, en un solo PDF. */
    public function libroCompleto(Libro $libro, int $paginas, string $interior, string $destino): void
    {
        $tmp = sys_get_temp_dir().'/libro-'.$libro->id.'-'.bin2hex(random_bytes(4));
        try {
            $this->pagina($libro, $paginas, 'portada', $tmp.'-a.pdf');
            $this->pagina($libro, $paginas, 'contra', $tmp.'-b.pdf');
            $partes = [escapeshellarg($tmp.'-a.pdf'), escapeshellarg($interior), escapeshellarg($tmp.'-b.pdf')];
            // pdfunite primero (poppler-utils, que el sistema ya usa); qpdf de respaldo, con el rango
            // de páginas explícito («1-z») porque algunas versiones confunden el archivo con un rango.
            $salida = []; $codigo = 1; $ok = false;
            if (self::existe('pdfunite')) {
                exec('pdfunite '.implode(' ', $partes).' '.escapeshellarg($destino).' 2>&1', $salida, $codigo);
                $ok = $codigo === 0 && is_file($destino);
            }
            if (!$ok && self::existe('qpdf')) {
                $salida = [];
                exec('qpdf --empty --pages '.implode(' ', array_map(fn ($a) => $a.' 1-z', $partes)).' -- '.escapeshellarg($destino).' 2>&1', $salida, $codigo);
                $ok = ($codigo === 0 || $codigo === 3) && is_file($destino); // 3 = solo avisos
            }
            if (!self::existe('pdfunite') && !self::existe('qpdf')) {
                throw new \RuntimeException('Para el PDF completo falta qpdf. En el servidor: sudo apt install -y qpdf');
            }
            if (!$ok || !is_file($destino)) {
                throw new \RuntimeException('No se pudo unir el PDF completo: '.implode(' ', $salida));
            }
        } finally {
            @unlink($tmp.'-a.pdf'); @unlink($tmp.'-b.pdf');
        }
    }
}
