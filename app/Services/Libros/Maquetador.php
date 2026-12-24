<?php

namespace App\Services\Libros;

use App\Models\Libros\Libro;
use App\Services\CvPdf;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Arma el interior del libro impreso (PDF) con las reglas de KDP: tamaño, márgenes espejo según
 * páginas, capítulos en página derecha, índice con números reales, mínimo 24 páginas y total par.
 * Se arma en varias pasadas: se mide dónde cae cada capítulo y se ajusta.
 */
class Maquetador
{
    /** Resultado de la última armada: páginas, márgenes, páginas por capítulo. */
    public array $info = [];

    /** Datos de la última armada, para rehacer el PDF para leer con el ISBN (mismas páginas). */
    private ?array $ultimo = null;

    /** HTML de cada capítulo (Markdown → HTML seguro). */
    public static function html(?string $texto): string
    {
        return Str::markdown((string) $texto, ['html_input' => 'escape', 'allow_unsafe_links' => false]);
    }

    public function armar(Libro $libro, string $destino): array
    {
        $libro->loadMissing('capitulos');
        $caps = $libro->capitulos->filter(fn ($c) => filled($c->contenido))->values();
        if ($caps->isEmpty()) throw new RuntimeException('El libro no tiene capítulos con texto todavía.');
        if (!Portada::existe('pdfinfo') || !Portada::existe('pdftotext')) {
            throw new RuntimeException('Faltan herramientas PDF en el servidor. Ejecute: sudo apt install -y poppler-utils qpdf');
        }

        // 1) Estimar páginas para elegir el medianil (≈ 330 palabras por página en 6×9).
        $paginas = 10 + (int) ceil($caps->sum('palabras') / 330) + $caps->count();
        $estado = ['blancos' => [], 'toc' => [], 'relleno' => 0];
        for ($i = 0; $i < 3; $i++) {
            $m = Kdp::margenes($paginas, $libro->tamano);
            [$n, $pos] = $this->medir($libro, $caps, $m, $estado);
            if (Kdp::medianil($n) === Kdp::medianil($paginas)) { $paginas = $n; break; }
            $paginas = $n;
        }

        // 2) Capítulos en página derecha (impar): se agrega una página en blanco antes de los que caen en par.
        $corrimiento = 0;
        foreach ($caps as $c) {
            $p = $pos[$c->id] ?? null;
            if ($p === null) continue;
            if (($p + $corrimiento) % 2 === 0) { $estado['blancos'][] = $c->id; $corrimiento++; }
            $estado['toc'][$c->id] = $p + $corrimiento;
        }
        foreach (['agradecimientos', 'sobre_autor'] as $k) {
            if (isset($pos[$k])) $estado['toc'][$k] = $pos[$k] + $corrimiento;
        }

        // 3) Verificar, completar mínimo de páginas y dejar el total en par.
        [$n, $pos2] = $this->medir($libro, $caps, $m, $estado);
        $malos = $caps->filter(fn ($c) => isset($pos2[$c->id]) && $pos2[$c->id] % 2 === 0)->count();
        $total = max(Kdp::MIN_PAGINAS, $n);
        if ($total % 2) $total++;
        $estado['relleno'] = $total - $n;

        $this->ultimo = [$libro, $caps, $m, $estado];
        $html = $this->vista($libro, $caps, $m, $estado, false);
        $pdf = $this->pdf($html);
        file_put_contents($destino, $pdf);
        $final = self::contarPaginas($destino);

        return $this->info = ['paginas' => $final, 'margenes' => $m, 'capitulos_en_par' => $malos, 'blancos' => count($estado['blancos']), 'relleno' => $estado['relleno']];
    }

    /** Arma con marcas invisibles y devuelve [páginas, [id => página]]. */
    private function medir(Libro $libro, $caps, array $m, array $estado): array
    {
        $tmp = tempnam(sys_get_temp_dir(), 'libro').'.pdf';
        try {
            file_put_contents($tmp, $this->pdf($this->vista($libro, $caps, $m, $estado, true)));
            $n = self::contarPaginas($tmp);
            $texto = (string) shell_exec('pdftotext -enc UTF-8 '.escapeshellarg($tmp).' - 2>/dev/null');
            $pos = [];
            foreach (explode("\f", $texto) as $i => $pagina) {
                if (preg_match_all('/@@M([a-z_0-9]+)@@/', $pagina, $mm)) {
                    foreach ($mm[1] as $id) $pos[ctype_digit($id) ? (int) $id : $id] ??= $i + 1;
                }
            }

            return [$n, $pos];
        } finally {
            @unlink($tmp);
        }
    }

    /** El mismo interior, pero con el ISBN en la página legal (para el PDF para leer). */
    public function interiorConIsbn(string $destino): void
    {
        if (!$this->ultimo) throw new RuntimeException('Primero hay que armar el interior.');
        [$libro, $caps, $m, $estado] = $this->ultimo;
        file_put_contents($destino, $this->pdf($this->vista($libro, $caps, $m, $estado, false, true)));
    }

    private function vista(Libro $libro, $caps, array $m, array $estado, bool $marcas, bool $conIsbn = false): string
    {
        $fam = Fuentes::delLibro($libro->tipografia);

        return view('libros.pdf.interior', [
            'libro' => $libro, 'caps' => $caps, 'm' => $m, 't' => $libro->medidas(), 'estado' => $estado, 'marcas' => $marcas, 'conIsbn' => $conIsbn,
            'familia' => $fam, 'fuentes' => Fuentes::css([$fam, 'Cinzel']),
        ])->render();
    }

    private function pdf(string $html): string
    {
        return CvPdf::navegador($html)->timeout(600)->showBackground()->setOption('preferCSSPageSize', true)->pdf();
    }

    public static function contarPaginas(string $ruta): int
    {
        $info = (string) shell_exec('pdfinfo '.escapeshellarg($ruta).' 2>/dev/null');

        return preg_match('/^Pages:\s+(\d+)/m', $info, $m) ? (int) $m[1] : 0;
    }

    /** Escapa texto para usarlo dentro de content: "…" en CSS. */
    public static function cssTexto(string $t): string
    {
        return '"'.addcslashes(Str::limit(preg_replace('/\s+/', ' ', $t), 60), "\"\\").'"';
    }
}
