<?php

namespace App\Services\Libros;

use App\Models\Libros\Libro;
use RuntimeException;
use ZipArchive;

/** eBook en EPUB 3 (lo que pide Kindle): portada, página legal, índice navegable y capítulos. */
class Epub
{
    private static function x(?string $t): string
    {
        return htmlspecialchars((string) $t, ENT_XML1 | ENT_QUOTES, 'UTF-8');
    }

    /** Markdown → XHTML válido (cierra etiquetas vacías). */
    private static function xhtml(?string $md): string
    {
        $h = Maquetador::html($md);

        return preg_replace(['/<br\s*>/i', '/<hr\s*>/i', '/<img([^>]*?)(?<!\/)>/i'], ['<br/>', '<hr/>', '<img$1/>'], $h);
    }

    private static function pagina(string $titulo, string $cuerpo, string $idioma): string
    {
        return '<?xml version="1.0" encoding="UTF-8"?>'."\n".'<!DOCTYPE html>'."\n"
            .'<html xmlns="http://www.w3.org/1999/xhtml" xmlns:epub="http://www.idpf.org/2007/ops" xml:lang="'.$idioma.'" lang="'.$idioma.'">'
            .'<head><meta charset="UTF-8"/><title>'.self::x($titulo).'</title><link rel="stylesheet" type="text/css" href="estilo.css"/></head>'
            .'<body>'.$cuerpo.'</body></html>';
    }

    public function armar(Libro $libro, string $portadaJpg, string $destino): void
    {
        $libro->loadMissing('capitulos');
        $caps = $libro->capitulos->filter(fn ($c) => filled($c->contenido))->values();
        if ($caps->isEmpty()) throw new RuntimeException('El libro no tiene capítulos con texto todavía.');
        $id = 'urn:uuid:'.\Illuminate\Support\Str::uuid();
        $lang = $libro->idioma ?: 'es';

        $z = new ZipArchive;
        if ($z->open($destino, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) throw new RuntimeException('No se pudo crear el EPUB.');
        $z->addFromString('mimetype', 'application/epub+zip');
        $z->setCompressionName('mimetype', ZipArchive::CM_STORE); // debe ir primero y sin comprimir
        $z->addFromString('META-INF/container.xml', '<?xml version="1.0" encoding="UTF-8"?><container version="1.0" xmlns="urn:oasis:names:tc:opendocument:xmlns:container"><rootfiles><rootfile full-path="OEBPS/content.opf" media-type="application/oebps-package+xml"/></rootfiles></container>');
        $z->addFromString('OEBPS/estilo.css', "body{font-family:serif;line-height:1.5;margin:0 5%}\np{margin:0;text-indent:1.4em;text-align:justify}\nh1{text-align:center;margin:2em 0 1em;font-size:1.6em;line-height:1.2}\n.num{text-align:center;letter-spacing:.25em;font-size:.8em;color:#555;margin-top:3em}\nh2{font-size:1.15em;margin:1.4em 0 .5em}\nh1+p,h2+p,h3+p,.num+h1+p{text-indent:0}\nblockquote{margin:1em 1.5em;font-style:italic}\n.centro{text-align:center;text-indent:0}\n.legal p{text-indent:0;font-size:.85em;margin-bottom:.6em}\n.portada{margin:0;padding:0;text-align:center}\n.portada img{max-width:100%;max-height:100%}\n");
        $z->addFile($portadaJpg, 'OEBPS/portada.jpg');

        $items = []; $orden = []; $nav = [];
        $add = function (string $archivo, string $titulo, string $cuerpo, bool $enIndice = true) use (&$items, &$orden, &$nav, $z, $lang) {
            $z->addFromString('OEBPS/'.$archivo, self::pagina($titulo, $cuerpo, $lang));
            $idx = 'i'.count($items);
            $items[] = '<item id="'.$idx.'" href="'.$archivo.'" media-type="application/xhtml+xml"/>';
            $orden[] = '<itemref idref="'.$idx.'"/>';
            if ($enIndice) $nav[] = '<li><a href="'.$archivo.'">'.self::x($titulo).'</a></li>';
        };

        $add('portada.xhtml', $libro->titulo, '<div class="portada"><img src="portada.jpg" alt="'.self::x($libro->titulo).'"/></div>', false);
        $add('titulo.xhtml', $libro->titulo, '<h1>'.self::x($libro->titulo).'</h1>'.($libro->subtitulo ? '<p class="centro"><em>'.self::x($libro->subtitulo).'</em></p>' : '')
            .'<p class="centro" style="margin-top:3em">'.self::x($libro->autor()).'</p>'
            .'<div class="legal" style="margin-top:5em"><p>© '.now()->year.' '.self::x($libro->autor()).'. Todos los derechos reservados.</p>'
            .'<p>Ninguna parte de esta publicación puede ser reproducida sin el permiso previo y por escrito del autor, salvo citas breves en reseñas.</p></div>', false);
        if ($libro->dedicatoria) $add('dedicatoria.xhtml', 'Dedicatoria', '<p class="centro" style="margin-top:4em"><em>'.nl2br(self::x($libro->dedicatoria), false).'</em></p>', false);
        foreach ($caps as $i => $c) {
            $add('cap'.($i + 1).'.xhtml', $c->titulo, '<p class="num">CAPÍTULO '.($i + 1).'</p><h1>'.self::x($c->titulo).'</h1>'.self::xhtml($c->contenido));
        }
        if ($libro->agradecimientos) $add('agradecimientos.xhtml', 'Agradecimientos', '<h1>Agradecimientos</h1>'.self::xhtml($libro->agradecimientos));
        if ($libro->sobre_autor) $add('autor.xhtml', 'Sobre el autor', '<h1>Sobre el autor</h1>'.self::xhtml($libro->sobre_autor));

        $z->addFromString('OEBPS/nav.xhtml', self::pagina('Índice', '<nav epub:type="toc" id="toc"><h1>Índice</h1><ol>'.implode('', $nav).'</ol></nav>'
            .'<nav epub:type="landmarks" hidden="hidden"><ol><li><a epub:type="cover" href="portada.xhtml">Portada</a></li><li><a epub:type="bodymatter" href="cap1.xhtml">Comienzo</a></li></ol></nav>', $lang));

        $meta = '<dc:identifier id="uid">'.$id.'</dc:identifier><dc:title>'.self::x($libro->titulo).'</dc:title>'
            .'<dc:creator>'.self::x($libro->autor()).'</dc:creator><dc:language>'.$lang.'</dc:language>'
            .($libro->descripcion ? '<dc:description>'.self::x(strip_tags($libro->descripcion)).'</dc:description>' : '')
            .'<meta property="dcterms:modified">'.now()->utc()->format('Y-m-d\TH:i:s\Z').'</meta><meta name="cover" content="portada-img"/>';
        $z->addFromString('OEBPS/content.opf', '<?xml version="1.0" encoding="UTF-8"?>'
            .'<package xmlns="http://www.idpf.org/2007/opf" version="3.0" unique-identifier="uid" xml:lang="'.$lang.'"><metadata xmlns:dc="http://purl.org/dc/elements/1.1/">'.$meta.'</metadata>'
            .'<manifest><item id="nav" href="nav.xhtml" media-type="application/xhtml+xml" properties="nav"/><item id="css" href="estilo.css" media-type="text/css"/>'
            .'<item id="portada-img" href="portada.jpg" media-type="image/jpeg" properties="cover-image"/>'.implode('', $items).'</manifest>'
            .'<spine>'.implode('', $orden).'</spine></package>');
        $z->close();
    }
}
