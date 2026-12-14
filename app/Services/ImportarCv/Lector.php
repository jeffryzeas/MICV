<?php

namespace App\Services\ImportarCv;

use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use RuntimeException;
use Symfony\Component\Process\ExecutableFinder;
use Symfony\Component\Process\Process;

/**
 * Saca el texto de un CV en PDF o imagen.
 * - PDF con texto (Word, Canva, sistemas): pdftotext.
 * - PDF escaneado o imagen (PNG/JPG): reconocimiento de texto con Tesseract (español + inglés).
 * Del PDF también intenta sacar la foto de la persona.
 */
class Lector
{
    public const PAGINAS = 4;

    private string $dir;

    /** @return array{texto:string, metodo:string, foto:?string, paginas:int} — foto: ruta temporal */
    public function leer(string $ruta, string $extension): array
    {
        $this->dir = storage_path('app/tmp-importar/'.Str::random(20));
        File::ensureDirectoryExists($this->dir);
        try {
            $ext = strtolower($extension);
            if ($ext === 'pdf') {
                return $this->pdf($ruta);
            }
            if (in_array($ext, ['png', 'jpg', 'jpeg', 'webp'], true)) {
                return ['texto' => $this->ocrImagen($ruta), 'metodo' => 'ocr', 'foto' => null, 'paginas' => 1];
            }
            throw new RuntimeException('Formato no admitido. Use PDF, PNG o JPG.');
        } finally {
            // La foto (si hay) ya se copió fuera antes de borrar la carpeta.
            File::deleteDirectory($this->dir);
        }
    }

    public static function binario(string $nombre): ?string
    {
        return (new ExecutableFinder())->find($nombre, null, ['/usr/bin', '/usr/local/bin']);
    }

    /** Qué falta instalar en el servidor (para avisar en pantalla). */
    public static function faltantes(): array
    {
        return array_values(array_filter(['pdftotext', 'pdftoppm', 'pdfimages', 'tesseract'], fn ($b) => !self::binario($b)));
    }

    private function correr(array $cmd, int $segundos = 90): string
    {
        $bin = self::binario($cmd[0]);
        if (!$bin) {
            throw new RuntimeException($cmd[0] === 'tesseract'
                ? 'Falta el lector de texto de imágenes (OCR). En el servidor ejecute: sudo bash bin/instalar-ocr.sh'
                : 'Faltan las herramientas de PDF del servidor. Ejecute: sudo bash bin/instalar-ocr.sh');
        }
        $cmd[0] = $bin;
        $p = new Process($cmd, $this->dir, ['OMP_THREAD_LIMIT' => '1', 'LANG' => 'C.UTF-8']);
        $p->setTimeout($segundos);
        $p->run();
        if (!$p->isSuccessful()) {
            throw new RuntimeException('No se pudo leer el archivo (¿está dañado o protegido con contraseña?).');
        }

        return $p->getOutput();
    }

    private function pdf(string $ruta): array
    {
        $info = $this->correr(['pdfinfo', $ruta], 30);
        $paginas = preg_match('/^Pages:\s+(\d+)/m', $info, $m) ? (int) $m[1] : 1;
        $ultima = (string) min(self::PAGINAS, max(1, $paginas));
        $texto = $this->textoOrdenado($ruta, $ultima) ?? $this->correr(['pdftotext', '-enc', 'UTF-8', '-f', '1', '-l', $ultima, $ruta, '-'], 60);
        $metodo = 'texto';
        // Poco texto = PDF escaneado o hecho con imágenes: se lee con OCR.
        if (mb_strlen(preg_replace('/\s+/u', '', $texto)) < 80) {
            $this->correr(['pdftoppm', '-r', '300', '-gray', '-png', '-f', '1', '-l', $ultima, $ruta, $this->dir.'/pag'], 120);
            $texto = '';
            foreach (glob($this->dir.'/pag*.png') ?: [] as $png) {
                $texto .= $this->ocrImagen($png)."\n\f";
            }
            $metodo = 'ocr';
        }

        return ['texto' => $texto, 'metodo' => $metodo, 'foto' => $metodo === 'texto' ? $this->fotoPdf($ruta) : null, 'paginas' => $paginas];
    }

    /**
     * Texto del PDF respetando las columnas: con las coordenadas de cada línea se busca el
     * canal vertical vacío de los diseños a dos columnas y se lee una columna completa y luego
     * la otra (pdftotext a secas mezcla líneas de ambas). Las líneas a la misma altura dentro
     * de una columna se unen con « | » («Cargo | 2019 – 2021»).
     */
    private function textoOrdenado(string $ruta, string $ultima): ?string
    {
        $html = $this->dir.'/bbox.html';
        try {
            $this->correr(['pdftotext', '-enc', 'UTF-8', '-bbox-layout', '-f', '1', '-l', $ultima, $ruta, $html], 60);
        } catch (RuntimeException) {
            return null;
        }
        $x = @file_get_contents($html);
        if (!$x || !preg_match_all('~<page width="([\d.]+)" height="([\d.]+)">(.*?)</page>~s', $x, $paginas, PREG_SET_ORDER)) {
            return null;
        }
        $texto = '';
        foreach ($paginas as [, $W, $H, $cuerpo]) {
            $lineas = [];
            preg_match_all('~<line xMin="([\d.]+)" yMin="([\d.]+)" xMax="([\d.]+)" yMax="([\d.]+)">(.*?)</line>~s', $cuerpo, $ls, PREG_SET_ORDER);
            foreach ($ls as $l) {
                preg_match_all('~<word[^>]*>(.*?)</word>~s', $l[5], $ws);
                $t = trim(html_entity_decode(implode(' ', $ws[1]), ENT_QUOTES | ENT_XML1, 'UTF-8'));
                if ($t !== '') {
                    $lineas[] = ['x0' => (float) $l[1], 'y0' => (float) $l[2], 'x1' => (float) $l[3], 'y1' => (float) $l[4], 't' => $t];
                }
            }
            $texto .= $this->ordenarColumnas($lineas, (float) $W, (float) $H)."\n";
        }

        return $texto;
    }

    private function ordenarColumnas(array $lineas, float $W, float $H): string
    {
        $corte = null;
        foreach ([0, 0.08, 0.16, 0.25, 0.35] as $f) {
            $y0 = $H * $f;
            $abajo = array_filter($lineas, fn ($l) => $l['y0'] >= $y0);
            if (count($abajo) < 6) {
                break;
            }
            $paso = $W / 200;
            $tapado = array_fill(0, 201, false);
            foreach ($abajo as $l) {
                for ($i = (int) floor($l['x0'] / $paso); $i <= (int) ceil($l['x1'] / $paso) && $i <= 200; $i++) {
                    $tapado[$i] = true;
                }
            }
            $mejor = null;
            $ini = null;
            for ($i = 30; $i <= 170; $i++) {
                if (!$tapado[$i] && $ini === null) {
                    $ini = $i;
                }
                if (($tapado[$i] || $i === 170) && $ini !== null) {
                    if ($i - $ini >= 2 && (!$mejor || $i - $ini > $mejor[1] - $mejor[0])) {
                        $mejor = [$ini, $i];
                    }
                    $ini = null;
                }
            }
            if ($mejor) {
                $cx = ($mejor[0] + $mejor[1]) / 2 * $paso;
                $izq = array_filter($abajo, fn ($l) => $l['x1'] <= $cx);
                $der = array_filter($abajo, fn ($l) => $l['x0'] >= $cx);
                $letras = fn ($g) => array_sum(array_map(fn ($l) => mb_strlen($l['t']), $g));
                $total = max(1, $letras($abajo));
                if (count($izq) >= max(3, count($abajo) * 0.2) && count($der) >= max(3, count($abajo) * 0.2)
                    && $letras($izq) >= $total * 0.15 && $letras($der) >= $total * 0.15) {
                    $corte = [$cx, $y0];
                    break;
                }
            }
        }
        if (!$corte) {
            return $this->unirFilas($lineas);
        }
        [$cx, $y0] = $corte;
        $arriba = array_filter($lineas, fn ($l) => $l['y0'] < $y0);
        $izq = array_filter($lineas, fn ($l) => $l['y0'] >= $y0 && $l['x1'] <= $cx);
        $der = array_filter($lineas, fn ($l) => $l['y0'] >= $y0 && $l['x0'] >= $cx);
        $anchoIzq = $cx;
        $anchoDer = $W - $cx;
        $grupos = $anchoDer >= $anchoIzq ? [$arriba, $der, $izq] : [$arriba, $izq, $der];

        return implode("\n", array_filter(array_map(fn ($g) => $this->unirFilas($g), $grupos)));
    }

    /**
     * Ordena de arriba abajo. Lo que está en la misma fila se une con « | » si es un periodo
     * («Cargo | 2019 – 2021»); si son dos bloques lado a lado (dos referencias), se lee
     * primero el de la izquierda completo y luego el de la derecha.
     */
    private function unirFilas(array $lineas): string
    {
        usort($lineas, fn ($a, $b) => [$a['y0'], $a['x0']] <=> [$b['y0'], $b['x0']]);
        $filas = [];
        foreach ($lineas as $l) {
            $u = count($filas) - 1;
            $c = ($l['y0'] + $l['y1']) / 2;
            if ($u >= 0) {
                $f = $filas[$u];
                $cf = ($f[0]['y0'] + $f[0]['y1']) / 2;
                $alto = max(4, $l['y1'] - $l['y0'], $f[0]['y1'] - $f[0]['y0']);
                $choca = collect($f)->contains(fn ($o) => $l['x0'] < $o['x1'] && $l['x1'] > $o['x0']);
                if (abs($c - $cf) < $alto * 0.5 && !$choca) {
                    $filas[$u][] = $l;
                    usort($filas[$u], fn ($a, $b) => $a['x0'] <=> $b['x0']);

                    continue;
                }
            }
            $filas[] = [$l];
        }
        // «Etiqueta: | valor» en la misma fila → una sola línea.
        foreach ($filas as &$f) {
            if (count($f) === 2 && preg_match('/:$/u', $f[0]['t'])) {
                $f = [['t' => $f[0]['t'].' '.$f[1]['t']] + $f[0]];
                $f[0]['x1'] = $f[0]['x1'];
            }
        }
        unset($f);
        $esPeriodo = fn ($t) => (bool) preg_match('/\b(19|20)\d{2}\b|actualidad|presente|\bactual\b/iu', $t);
        $out = [];
        for ($i = 0; $i < count($filas); $i++) {
            $f = $filas[$i];
            if (count($f) === 2 && !$esPeriodo($f[1]['t']) && !$esPeriodo($f[0]['t'])) {
                // Bloque de filas con dos piezas alineadas: dos columnas pequeñas.
                $x = $f[1]['x0'];
                $j = $i;
                $izq = [];
                $der = [];
                while ($j < count($filas) && count($filas[$j]) <= 2 && (count($filas[$j]) === 1 || (abs($filas[$j][1]['x0'] - $x) < 12 && !$esPeriodo($filas[$j][1]['t']) && !$esPeriodo($filas[$j][0]['t'])))) {
                    // Termina con un salto grande o con un título en mayúsculas.
                    $previa = $filas[$j - 1][0] ?? null;
                    $salto = $j > $i && $previa && ($filas[$j][0]['y0'] - $previa['y1']) > 1.6 * max(4, $previa['y1'] - $previa['y0']);
                    $esTitulo = count($filas[$j]) === 1 && preg_match('/\p{Lu}{3}/u', $filas[$j][0]['t']) && mb_strtoupper($filas[$j][0]['t']) === $filas[$j][0]['t'];
                    if ($j > $i && ($salto || $esTitulo)) {
                        break;
                    }
                    if (count($filas[$j]) === 1) {
                        // Una sola pieza: va al lado donde está.
                        if (abs($filas[$j][0]['x0'] - $x) < 12) {
                            $der[] = $filas[$j][0]['t'];
                        } elseif ($j > $i && $filas[$j][0]['x1'] < $x) {
                            $izq[] = $filas[$j][0]['t'];
                        } else {
                            break;
                        }
                    } else {
                        $izq[] = $filas[$j][0]['t'];
                        $der[] = $filas[$j][1]['t'];
                    }
                    $j++;
                }
                array_push($out, ...$izq, ...$der);
                $i = $j - 1;

                continue;
            }
            $out[] = implode(' | ', array_map(fn ($l) => $l['t'], $f));
        }

        return implode("\n", $out);
    }

    private function ocrImagen(string $ruta): string
    {
        $img = $this->prepararImagen($ruta);
        $partes = $this->columnas($img);
        if (!$partes) {
            return $this->tesseract($img);
        }
        $texto = '';
        foreach ($partes as $p) {
            $texto .= $this->tesseract($p)."\n\n";
        }

        return $texto;
    }

    /**
     * Diseños a dos columnas (Canva, barra lateral oscura): el OCR mezcla las líneas de ambas
     * columnas. Se busca el canal vertical sin texto y se lee cada columna por separado
     * (la oscura, invertida). Devuelve las rutas de las partes, o [] si es de una columna.
     */
    private function columnas(string $img): array
    {
        $im = @imagecreatefrompng($img);
        if (!$im) {
            return [];
        }
        $W = imagesx($im);
        $H = imagesy($im);
        $w = 400;
        $h = max(1, (int) round($H * $w / $W));
        $chica = imagecreatetruecolor($w, $h);
        imagecopyresampled($chica, $im, 0, 0, 0, 0, $w, $h, $W, $H);
        $lum = [];
        for ($y = 0; $y < $h; $y++) {
            for ($x = 0; $x < $w; $x++) {
                $lum[$y][$x] = imagecolorat($chica, $x, $y) & 0xFF;
            }
        }
        imagedestroy($chica);
        $corte = null;
        foreach ([0, 0.1, 0.2, 0.3, 0.4] as $desde) {
            $y0 = (int) ($h * $desde);
            $tr = array_fill(0, $w, 0);
            for ($y = max(1, $y0); $y < $h; $y++) {
                for ($x = 0; $x < $w; $x++) {
                    if (abs($lum[$y][$x] - $lum[$y - 1][$x]) > 45) {
                        $tr[$x]++;
                    }
                }
            }
            $total = array_sum($tr);
            if ($total < 50) {
                break;
            }
            $tope = max(1, (int) (($h - $y0) * 0.004));
            $mejor = null;
            $ini = null;
            for ($x = (int) ($w * 0.15); $x <= (int) ($w * 0.85); $x++) {
                $vacio = $tr[$x] <= $tope && $x < (int) ($w * 0.85);
                if ($vacio && $ini === null) {
                    $ini = $x;
                }
                if ((!$vacio || $x === (int) ($w * 0.85)) && $ini !== null) {
                    if ($x - $ini >= 3 && (!$mejor || $x - $ini > $mejor[1] - $mejor[0])) {
                        $mejor = [$ini, $x];
                    }
                    $ini = null;
                }
            }
            if ($mejor) {
                $cx = (int) (($mejor[0] + $mejor[1]) / 2);
                $izq = array_sum(array_slice($tr, 0, $cx));
                if ($izq > $total * 0.08 && $total - $izq > $total * 0.08) {
                    $corte = [$cx, $y0];
                    break;
                }
            }
        }
        if (!$corte) {
            imagedestroy($im);

            return [];
        }
        [$cx, $y0] = [(int) round($corte[0] * $W / $w), (int) round($corte[1] * $H / $h)];
        $zonas = [];
        if ($y0 > 0) {
            $zonas[] = [0, 0, $W, $y0];
        }
        $izq = [0, $y0, $cx, $H - $y0];
        $der = [$cx, $y0, $W - $cx, $H - $y0];
        // La columna más ancha (la principal, donde suele ir el nombre) primero.
        array_push($zonas, ...($der[2] >= $izq[2] ? [$der, $izq] : [$izq, $der]));
        $rutas = [];
        foreach ($zonas as $i => [$x, $y, $ancho, $alto]) {
            $p = imagecrop($im, ['x' => $x, 'y' => $y, 'width' => $ancho, 'height' => $alto]);
            if (!$p) {
                continue;
            }
            if ($this->luminancia($p) < 110) {
                imagefilter($p, IMG_FILTER_NEGATE);
            }
            $ruta = $this->dir.'/col'.$i.'-'.Str::random(6).'.png';
            imagepng($p, $ruta);
            imagedestroy($p);
            $rutas[] = $ruta;
        }
        imagedestroy($im);

        return $rutas;
    }

    private function luminancia($im): float
    {
        $w = imagesx($im);
        $h = imagesy($im);
        $s = 0;
        $n = 0;
        for ($y = 0; $y < $h; $y += max(1, (int) ($h / 60))) {
            for ($x = 0; $x < $w; $x += max(1, (int) ($w / 60))) {
                $s += imagecolorat($im, $x, $y) & 0xFF;
                $n++;
            }
        }

        return $n ? $s / $n : 255;
    }

    private function tesseract(string $imagen): string
    {
        $idiomas = $this->idiomasOcr();

        return $this->correr(['tesseract', $imagen, 'stdout', '-l', $idiomas, '--psm', '3'], 120);
    }

    private function idiomasOcr(): string
    {
        $bin = self::binario('tesseract');
        if (!$bin) {
            return 'spa';
        }
        $p = new Process([$bin, '--list-langs']);
        $p->setTimeout(15);
        $p->run();
        $l = $p->getOutput().$p->getErrorOutput();
        $usar = array_values(array_filter(['spa', 'eng'], fn ($x) => preg_match('/^'.$x.'$/m', $l)));
        if (!in_array('spa', $usar, true)) {
            throw new RuntimeException('Falta el idioma español del OCR. En el servidor ejecute: sudo bash bin/instalar-ocr.sh');
        }

        return implode('+', $usar);
    }

    /** Gris, más grande si es chica (el OCR lee mejor a ~300 ppp). */
    private function prepararImagen(string $ruta): string
    {
        if (!function_exists('imagecreatefromstring')) {
            return $ruta;
        }
        $datos = @file_get_contents($ruta);
        $im = $datos ? @imagecreatefromstring($datos) : false;
        if (!$im) {
            throw new RuntimeException('La imagen está dañada o no se puede abrir.');
        }
        $w = imagesx($im);
        $h = imagesy($im);
        if ($w * $h > 60_000_000) {
            throw new RuntimeException('La imagen es demasiado grande.');
        }
        $escala = $w < 1600 ? min(3, 2000 / max(1, $w)) : 1;
        $nw = (int) round($w * $escala);
        $nh = (int) round($h * $escala);
        $lienzo = imagecreatetruecolor($nw, $nh);
        imagefill($lienzo, 0, 0, imagecolorallocate($lienzo, 255, 255, 255));
        imagecopyresampled($lienzo, $im, 0, 0, 0, 0, $nw, $nh, $w, $h);
        imagefilter($lienzo, IMG_FILTER_GRAYSCALE);
        $salida = $this->dir.'/ocr.png';
        imagepng($lienzo, $salida);
        imagedestroy($im);
        imagedestroy($lienzo);

        return $salida;
    }

    /** Foto de la persona: la imagen más grande de la 1.ª página con forma de retrato (no un fondo de página). */
    private function fotoPdf(string $ruta): ?string
    {
        try {
            $lista = $this->correr(['pdfimages', '-list', '-f', '1', '-l', '1', $ruta], 30);
            $info = $this->correr(['pdfinfo', '-f', '1', '-l', '1', '-box', $ruta], 30);
        } catch (RuntimeException) {
            return null;
        }
        $pagina = preg_match('/Page\s+1\s+size:\s+([\d.]+)\s+x\s+([\d.]+)/', $info, $m) ? [(float) $m[1], (float) $m[2]] : [612, 792];
        $mejor = null;
        $i = -1;
        foreach (preg_split('/\R/', $lista) as $fila) {
            $c = preg_split('/\s+/', trim($fila));
            if (count($c) < 14 || !ctype_digit($c[0])) {
                continue;
            }
            $i++;
            [$tipo, $w, $h] = [$c[2], (int) $c[3], (int) $c[4]];
            if ($tipo !== 'image' || $w < 90 || $h < 90) {
                continue;
            }
            $prop = $w / $h;
            // ppp de la imagen en la página: si ocupa casi toda la hoja es un fondo o un escaneo.
            $xppi = (float) ($c[12] ?? 0);
            $anchoEnPagina = $xppi > 0 ? $w / $xppi * 72 : 0;
            if ($prop < 0.55 || $prop > 1.6 || ($anchoEnPagina && $anchoEnPagina > $pagina[0] * 0.6)) {
                continue;
            }
            if (!$mejor || $w * $h > $mejor[1]) {
                $mejor = [$i, $w * $h];
            }
        }
        if (!$mejor) {
            return null;
        }
        try {
            $this->correr(['pdfimages', '-png', '-f', '1', '-l', '1', $ruta, $this->dir.'/img'], 60);
        } catch (RuntimeException) {
            return null;
        }
        // pdfimages numera en el mismo orden que -list (incluye máscaras).
        $archivo = sprintf('%s/img-%03d.png', $this->dir, $mejor[0]);
        if (!is_file($archivo)) {
            return null;
        }
        $destino = storage_path('app/tmp-importar/foto-'.Str::random(16).'.png');
        copy($archivo, $destino);

        return $destino;
    }
}
