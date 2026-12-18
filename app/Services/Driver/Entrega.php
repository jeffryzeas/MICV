<?php

namespace App\Services\Driver;

use App\Models\Driver\Item;
use Illuminate\Support\Str;
use RuntimeException;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\ResponseHeaderBag;

/**
 * Entrega de archivos del Driver (con soporte de saltos «Range» para video y audio).
 * Solo se muestran en el navegador los tipos seguros; todo lo demás se descarga.
 */
class Entrega
{
    private const EN_LINEA = ['image/jpeg', 'image/png', 'image/gif', 'image/webp', 'image/avif', 'image/bmp', 'application/pdf', 'text/plain'];

    public function __construct(private Almacen $almacen, private Vistas $vistas) {}

    private function base(BinaryFileResponse $r, string $tipo, bool $privado = true): BinaryFileResponse
    {
        $r->headers->set('Content-Type', $tipo);
        $r->headers->set('X-Content-Type-Options', 'nosniff');
        $r->headers->set('Cache-Control', $privado ? 'private, max-age=3600' : 'private, no-store');

        return $r;
    }

    public function descargar(Item $i, ?int $versionId = null): BinaryFileResponse
    {
        $v = $versionId ? $i->versiones()->whereKey($versionId)->firstOrFail() : $i->version;
        abort_unless($v && is_file($ruta = $this->almacen->absoluta($v->ruta)), 404, 'El archivo no está disponible.');
        $r = new BinaryFileResponse($ruta);
        $r->setContentDisposition(ResponseHeaderBag::DISPOSITION_ATTACHMENT, $i->nombre, Str::ascii($i->nombre) ?: 'archivo');

        return $this->base($r, 'application/octet-stream', false);
    }

    /** Muestra el original en el navegador si es un tipo seguro. */
    public function ver(Item $i): BinaryFileResponse
    {
        $v = $i->version;
        abort_unless($v && is_file($ruta = $this->almacen->absoluta($v->ruta)), 404);
        $mime = $i->mime ?: 'application/octet-stream';
        if ($i->clase === 'texto' || $i->ext === 'csv') {
            $mime = 'text/plain; charset=utf-8'; // nunca HTML ni JS ejecutable
        } elseif ($i->ext === 'svg') {
            $r = $this->base(new BinaryFileResponse($ruta), 'image/svg+xml');
            $r->headers->set('Content-Security-Policy', "sandbox; default-src 'none'; style-src 'unsafe-inline'; img-src data:");

            return $r;
        } elseif (in_array($i->clase, ['video', 'audio'], true)) {
            $mime = $i->meta('tipo') ?: $mime;
        } elseif (!in_array($mime, self::EN_LINEA, true)) {
            return $this->descargar($i);
        }
        $r = $this->base(new BinaryFileResponse($ruta), $mime);
        $r->setContentDisposition(ResponseHeaderBag::DISPOSITION_INLINE, $i->nombre, Str::ascii($i->nombre) ?: 'archivo');

        return $r;
    }

    /**
     * Video por pedacitos: «lista» (las calidades), «l1» (lista de la calidad 1) o «1-23» (pedacito 23 de la calidad 1).
     * $url(x) arma la dirección con n = x.
     */
    public function pedacito(Item $i, string $cual, callable $url): \Symfony\Component\HttpFoundation\Response
    {
        abort_unless((int) $i->meta('hls') > 0, 404, 'Este video no está partido en pedacitos.');
        $V = \App\Services\VideoHls::class;
        $dir = $this->almacen->dirVistas($i).'/hls';
        if (!is_file($dir.'/master.m3u8')) { // formato anterior: una sola calidad en hls/index.m3u8
            if ($cual === 'lista') {
                return response($V::lista(array_column($V::leer($dir.'/index.m3u8'), 0), fn (int $n) => $url((string) $n)), 200, $V::cabeceras(true));
            }
            abort_unless(preg_match('/^\d{1,5}$/D', $cual) && is_file($ruta = $dir.'/s'.str_pad($cual, 5, '0', STR_PAD_LEFT).'.ts'), 404);

            return new BinaryFileResponse($ruta, 200, $V::cabeceras(false));
        }
        if ($cual === 'lista') {
            return response($V::maestra($V::leerMaestra($dir), fn (int $k) => $url('l'.$k)), 200, $V::cabeceras(true));
        }
        if (preg_match('/^l(\d{1,2})$/D', $cual, $x)) {
            abort_unless(is_file($lista = $dir.'/v'.(int) $x[1].'/index.m3u8'), 404);
            $k = (int) $x[1];

            return response($V::lista(array_column($V::leer($lista), 0), fn (int $n) => $url($k.'-'.$n)), 200, $V::cabeceras(true));
        }
        abort_unless(preg_match('/^(\d{1,2})-(\d{1,5})$/D', $cual, $x) && is_file($ruta = $dir.'/v'.(int) $x[1].'/s'.str_pad($x[2], 5, '0', STR_PAD_LEFT).'.ts'), 404);

        return new BinaryFileResponse($ruta, 200, $V::cabeceras(false));
    }

    /** Video o audio listo para reproducir (original o convertido). */
    public function medio(Item $i): BinaryFileResponse
    {
        $cual = $i->meta('reproducir');
        abort_unless($cual, 404, 'El video todavía se está preparando.');
        if ($cual === 'original') {
            $ruta = $this->almacen->absoluta($i->version->ruta);
        } else {
            abort_unless(in_array($cual, ['video.mp4', 'audio.m4a'], true), 404);
            $ruta = $this->almacen->dirVistas($i).'/'.$cual;
        }
        abort_unless(is_file($ruta), 404);
        $r = $this->base(new BinaryFileResponse($ruta), $i->meta('tipo') ?: 'video/mp4');
        $r->setContentDisposition(ResponseHeaderBag::DISPOSITION_INLINE, 'medio');

        return $r;
    }

    /** Miniatura, vista liviana, lámina de la línea de tiempo o el PDF de un documento de Office. */
    public function derivado(Item $i, string $cual): BinaryFileResponse
    {
        $permitidos = ['mini' => $i->meta('mini'), 'previa' => $i->meta('previa'), 'sprite' => $i->meta('sprite.archivo'), 'pdf' => $i->meta('pdf')];
        $archivo = $permitidos[$cual] ?? null;
        abort_unless($archivo && preg_match('/^[a-z]+\.(webp|jpg|pdf)$/', $archivo), 404);
        $ruta = $this->almacen->dirVistas($i).'/'.$archivo;
        abort_unless(is_file($ruta), 404);
        $tipo = str_ends_with($archivo, '.pdf') ? 'application/pdf' : (str_ends_with($archivo, '.jpg') ? 'image/jpeg' : 'image/webp');

        return $this->base(new BinaryFileResponse($ruta), $tipo);
    }

    public function pagina(Item $i, int $n, int $ancho): BinaryFileResponse
    {
        abort_unless(in_array($i->clase, ['pdf', 'office'], true), 404);
        try {
            $ruta = $this->vistas->pagina($i, max(0, $n), $ancho);
        } catch (RuntimeException $e) {
            abort(422, $e->getMessage());
        }

        return $this->base(new BinaryFileResponse($ruta), 'image/webp');
    }

    /** Primeros 512 KB de un archivo de texto, como JSON (el visor lo muestra escapado). */
    public function texto(Item $i): array
    {
        abort_unless(in_array($i->clase, ['texto'], true) || $i->ext === 'csv', 404);
        $ruta = $this->almacen->absoluta($i->version->ruta);
        $limite = 512 * 1024;
        $t = (string) file_get_contents($ruta, false, null, 0, $limite);
        if (!mb_check_encoding($t, 'UTF-8')) {
            $t = mb_convert_encoding($t, 'UTF-8', 'Windows-1252');
        }

        return ['texto' => $t, 'cortado' => $i->tamano > $limite];
    }

    public function zip(string $ruta, string $nombre): BinaryFileResponse
    {
        $r = new BinaryFileResponse($ruta);
        $r->setContentDisposition(ResponseHeaderBag::DISPOSITION_ATTACHMENT, $nombre, Str::ascii($nombre));
        $r->deleteFileAfterSend(true);

        return $this->base($r, 'application/zip', false);
    }
}
