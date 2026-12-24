<?php

namespace App\Services\Libros;

use App\Models\Libros\Libro;
use RuntimeException;
use ZipArchive;

/**
 * eBook en EPUB 3 para Kindle, con el mismo cuidado que el impreso: portada, portada interior,
 * página legal, dedicatoria, epígrafe, ÍNDICE como página (con enlaces), capítulos con apertura
 * de libro (número, título, adorno, letra inicial), agradecimientos y sobre el autor.
 * Incluye nav.xhtml (EPUB 3), toc.ncx y guía (EPUB 2) para que el menú «Ir a» de Kindle funcione.
 */
class Epub
{
    private const CSS = <<<'CSS'
@charset "UTF-8";
html, body { margin: 0; padding: 0; }
body { font-family: Georgia, "Times New Roman", serif; line-height: 1.5; text-align: justify; widows: 2; orphans: 2; }
p { margin: 0; text-indent: 1.4em; }
h1, h2, h3 { text-align: left; font-weight: bold; page-break-after: avoid; -webkit-hyphens: none; hyphens: none; }
h2 { font-size: 1.15em; margin: 1.6em 0 0.6em 0; }
h3 { font-size: 1em; font-style: italic; margin: 1.2em 0 0.4em 0; }
h2 + p, h3 + p, blockquote + p, ul + p, ol + p, hr + p, .sin-sangria { text-indent: 0; }
blockquote { margin: 1.2em 1.5em; font-style: italic; }
blockquote p { text-indent: 0; }
ul, ol { margin: 0.8em 0 0.8em 1.6em; padding: 0; }
li { margin: 0.25em 0; text-align: left; }
hr { border: 0; text-align: center; margin: 1.4em 0; height: 1em; }
hr:after { content: "❦"; }
strong { font-weight: bold; }
em { font-style: italic; }
.centro { text-align: center; text-indent: 0; }

/* Portada */
.portada { margin: 0; padding: 0; text-align: center; page-break-after: always; }
.portada img { height: 100%; max-width: 100%; }

/* Portada interior */
.titulo-libro { text-align: center; margin-top: 20%; }
.titulo-libro h1 { text-align: center; font-size: 2em; line-height: 1.15; margin: 0; }
.titulo-libro .sub { text-align: center; text-indent: 0; font-style: italic; font-size: 1.1em; margin-top: 1em; }
.titulo-libro .linea { width: 25%; margin: 2em auto; border-top: 1px solid #777; }
.titulo-libro .autor { text-align: center; text-indent: 0; font-size: 1.05em; letter-spacing: 0.15em; text-transform: uppercase; }

/* Legal */
.legal { margin-top: 30%; font-size: 0.8em; line-height: 1.45; }
.legal p { text-indent: 0; text-align: left; margin-bottom: 0.7em; }

/* Dedicatoria y epígrafe */
.dedicatoria { margin-top: 30%; text-align: center; }
.dedicatoria p { text-align: center; text-indent: 0; font-style: italic; line-height: 1.7; }

/* Índice */
.indice h1 { text-align: center; font-size: 1.3em; letter-spacing: 0.2em; text-transform: uppercase; margin: 2em 0 1.5em 0; }
.indice ol { list-style-type: none; margin: 0; padding: 0; }
.indice li { margin: 0 0 0.9em 0; text-align: left; }
.indice a { text-decoration: none; color: inherit; }
.indice .n { display: inline-block; width: 2em; color: #666; }

/* Apertura de capítulo */
.cab { text-align: center; margin: 3em 0 2.2em 0; page-break-after: avoid; }
.cab .num { text-align: center; text-indent: 0; font-size: 0.8em; letter-spacing: 0.35em; color: #666; margin: 0; }
.cab h1 { text-align: center; font-size: 1.6em; line-height: 1.2; margin: 0.4em 0 0 0; }
.cab .orn { text-align: center; text-indent: 0; color: #888; margin-top: 0.6em; }
.texto > p:first-child { text-indent: 0; }
.texto > p:first-child:first-letter { float: left; font-size: 3.1em; line-height: 0.85; margin: 0.06em 0.08em 0 0; font-weight: bold; }
.extra .cab h1 { font-size: 1.4em; }
CSS;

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

    private static function pagina(string $titulo, string $cuerpo, string $idioma, string $tipo = ''): string
    {
        return '<?xml version="1.0" encoding="UTF-8"?>'."\n".'<!DOCTYPE html>'."\n"
            .'<html xmlns="http://www.w3.org/1999/xhtml" xmlns:epub="http://www.idpf.org/2007/ops" xml:lang="'.$idioma.'" lang="'.$idioma.'">'
            .'<head><meta charset="UTF-8"/><title>'.self::x($titulo).'</title><link rel="stylesheet" type="text/css" href="estilo.css"/></head>'
            .'<body'.($tipo ? ' epub:type="'.$tipo.'"' : '').'>'.$cuerpo.'</body></html>';
    }

    public function armar(Libro $libro, string $portadaJpg, string $destino): void
    {
        $libro->loadMissing('capitulos');
        $caps = $libro->capitulos->filter(fn ($c) => filled($c->contenido))->values();
        if ($caps->isEmpty()) throw new RuntimeException('El libro no tiene capítulos con texto todavía.');
        $id = 'urn:uuid:'.\Illuminate\Support\Str::uuid();
        $lang = $libro->idioma ?: 'es';
        $autor = self::x($libro->autor());

        $z = new ZipArchive;
        if ($z->open($destino, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) throw new RuntimeException('No se pudo crear el EPUB.');
        $z->addFromString('mimetype', 'application/epub+zip');
        $z->setCompressionName('mimetype', ZipArchive::CM_STORE); // debe ir primero y sin comprimir
        $z->addFromString('META-INF/container.xml', '<?xml version="1.0" encoding="UTF-8"?><container version="1.0" xmlns="urn:oasis:names:tc:opendocument:xmlns:container"><rootfiles><rootfile full-path="OEBPS/content.opf" media-type="application/oebps-package+xml"/></rootfiles></container>');
        $z->addFromString('OEBPS/estilo.css', self::CSS);
        $z->addFile($portadaJpg, 'OEBPS/portada.jpg');

        $items = []; $orden = []; $entradas = []; $n = 0;
        $add = function (string $archivo, string $titulo, string $cuerpo, ?string $enIndice = null, string $tipo = '') use (&$items, &$orden, &$entradas, &$n, $z, $lang) {
            $z->addFromString('OEBPS/'.$archivo, self::pagina($titulo, $cuerpo, $lang, $tipo));
            $idx = 'p'.(++$n);
            $items[] = '<item id="'.$idx.'" href="'.$archivo.'" media-type="application/xhtml+xml"/>';
            $orden[] = '<itemref idref="'.$idx.'"/>';
            if ($enIndice !== null) $entradas[] = ['archivo' => $archivo, 'titulo' => $titulo, 'num' => $enIndice];
        };

        // Portada, portada interior, legal, dedicatoria y epígrafe
        $add('portada.xhtml', $libro->titulo, '<div class="portada"><img src="portada.jpg" alt="'.self::x($libro->titulo).'"/></div>', null, 'cover');
        $add('titulo.xhtml', $libro->titulo, '<div class="titulo-libro"><h1>'.self::x($libro->titulo).'</h1>'
            .($libro->subtitulo ? '<p class="sub">'.self::x($libro->subtitulo).'</p>' : '').'<div class="linea"></div><p class="autor">'.$autor.'</p></div>', null, 'titlepage');
        $legal = '<p><strong>'.self::x($libro->tituloCompleto()).'</strong></p><p>© '.now()->year.' '.$autor.'. Todos los derechos reservados.</p>'
            .'<p>Ninguna parte de esta publicación puede ser reproducida, almacenada o transmitida en forma alguna ni por ningún medio sin el permiso previo y por escrito del autor, salvo citas breves en reseñas.</p>'
            .(in_array($libro->tipo, ['novela', 'cuentos'], true) ? '<p>Esta es una obra de ficción. Los nombres, personajes, lugares y sucesos son producto de la imaginación del autor o se usan de forma ficticia.</p>' : '')
            .(in_array($libro->tipo, ['guia', 'espiritual'], true) ? '<p>Este libro tiene fines informativos y de reflexión. No sustituye la orientación de un profesional de la salud, legal o financiero.</p>' : '')
            .($libro->isbn ? '<p>ISBN: '.self::x($libro->isbn).'</p>' : '')
            .'<p>'.($libro->edicion ? 'Edición '.self::x($libro->edicion) : 'Primera edición').': '.self::x(now()->locale('es')->translatedFormat('F \d\e Y')).'</p>';
        $add('legal.xhtml', 'Derechos', '<div class="legal">'.$legal.'</div>', null, 'copyright-page');
        if ($libro->dedicatoria) $add('dedicatoria.xhtml', 'Dedicatoria', '<div class="dedicatoria"><p>'.nl2br(self::x($libro->dedicatoria), true).'</p></div>', null, 'dedication');
        if ($libro->epigrafe) $add('epigrafe.xhtml', 'Epígrafe', '<div class="dedicatoria"><p>'.nl2br(self::x($libro->epigrafe), true).'</p></div>', null, 'epigraph');

        // El índice va aquí, pero se escribe al final (cuando ya se conocen todos los capítulos)
        $posIndice = count($orden);
        $n++; $idIndice = 'p'.$n;

        foreach ($caps as $i => $c) {
            $add('cap'.($i + 1).'.xhtml', $c->titulo,
                '<div class="cab"><p class="num">CAPÍTULO '.($i + 1).'</p><h1 id="c'.($i + 1).'">'.self::x($c->titulo).'</h1><p class="orn">❦</p></div>'
                .'<div class="texto">'.self::xhtml($c->contenido).'</div>', (string) ($i + 1), 'chapter');
        }
        if ($libro->agradecimientos) $add('agradecimientos.xhtml', 'Agradecimientos', '<div class="extra"><div class="cab"><h1>Agradecimientos</h1></div><div class="texto">'.self::xhtml($libro->agradecimientos).'</div></div>', '', 'acknowledgments');
        if ($libro->sobre_autor) $add('autor.xhtml', 'Sobre el autor', '<div class="extra"><div class="cab"><h1>Sobre el autor</h1></div><div class="texto">'.self::xhtml($libro->sobre_autor).'</div></div>', '', 'appendix');

        // Índice visible (página con enlaces)
        $lista = implode('', array_map(fn ($e) => '<li><a href="'.$e['archivo'].'">'.($e['num'] !== '' ? '<span class="n">'.$e['num'].'.</span>' : '<span class="n"></span>').self::x($e['titulo']).'</a></li>', $entradas));
        $z->addFromString('OEBPS/indice.xhtml', self::pagina('Índice', '<nav class="indice" epub:type="toc" id="toc"><h1>Índice</h1><ol>'.$lista.'</ol></nav>', $lang));
        array_splice($items, $posIndice, 0, ['<item id="'.$idIndice.'" href="indice.xhtml" media-type="application/xhtml+xml"/>']);
        array_splice($orden, $posIndice, 0, ['<itemref idref="'.$idIndice.'"/>']);

        // nav.xhtml (EPUB 3, oculto del recorrido) y toc.ncx (EPUB 2 / Kindle)
        $navLista = implode('', array_map(fn ($e) => '<li><a href="'.$e['archivo'].'">'.self::x($e['titulo']).'</a></li>', $entradas));
        $z->addFromString('OEBPS/nav.xhtml', self::pagina('Índice', '<nav epub:type="toc" id="nav"><h1>Índice</h1><ol><li><a href="indice.xhtml">Índice</a></li>'.$navLista.'</ol></nav>'
            .'<nav epub:type="landmarks" hidden="hidden"><ol><li><a epub:type="cover" href="portada.xhtml">Portada</a></li><li><a epub:type="toc" href="indice.xhtml">Índice</a></li><li><a epub:type="bodymatter" href="cap1.xhtml">Comienzo</a></li></ol></nav>', $lang));
        $puntos = ''; $k = 0;
        foreach (array_merge([['archivo' => 'indice.xhtml', 'titulo' => 'Índice']], $entradas) as $e) {
            $k++;
            $puntos .= '<navPoint id="n'.$k.'" playOrder="'.$k.'"><navLabel><text>'.self::x($e['titulo']).'</text></navLabel><content src="'.$e['archivo'].'"/></navPoint>';
        }
        $z->addFromString('OEBPS/toc.ncx', '<?xml version="1.0" encoding="UTF-8"?><ncx xmlns="http://www.daisy.org/z3986/2005/ncx/" version="2005-1" xml:lang="'.$lang.'">'
            .'<head><meta name="dtb:uid" content="'.$id.'"/><meta name="dtb:depth" content="1"/><meta name="dtb:totalPageCount" content="0"/><meta name="dtb:maxPageNumber" content="0"/></head>'
            .'<docTitle><text>'.self::x($libro->titulo).'</text></docTitle><docAuthor><text>'.$autor.'</text></docAuthor><navMap>'.$puntos.'</navMap></ncx>');

        $meta = '<dc:identifier id="uid">'.$id.'</dc:identifier><dc:title>'.self::x($libro->titulo).'</dc:title>'
            .'<dc:creator id="autor">'.$autor.'</dc:creator><dc:language>'.$lang.'</dc:language>'
            .'<dc:rights>© '.now()->year.' '.$autor.'</dc:rights>'
            .($libro->descripcion ? '<dc:description>'.self::x(strip_tags($libro->descripcion)).'</dc:description>' : '')
            .'<meta property="dcterms:modified">'.now()->utc()->format('Y-m-d\TH:i:s\Z').'</meta><meta name="cover" content="portada-img"/>';
        $z->addFromString('OEBPS/content.opf', '<?xml version="1.0" encoding="UTF-8"?>'
            .'<package xmlns="http://www.idpf.org/2007/opf" version="3.0" unique-identifier="uid" xml:lang="'.$lang.'"><metadata xmlns:dc="http://purl.org/dc/elements/1.1/">'.$meta.'</metadata>'
            .'<manifest><item id="nav" href="nav.xhtml" media-type="application/xhtml+xml" properties="nav"/><item id="ncx" href="toc.ncx" media-type="application/x-dtbncx+xml"/>'
            .'<item id="css" href="estilo.css" media-type="text/css"/><item id="portada-img" href="portada.jpg" media-type="image/jpeg" properties="cover-image"/>'.implode('', $items).'</manifest>'
            .'<spine toc="ncx">'.implode('', $orden).'</spine>'
            .'<guide><reference type="cover" title="Portada" href="portada.xhtml"/><reference type="toc" title="Índice" href="indice.xhtml"/><reference type="text" title="Comienzo" href="cap1.xhtml"/></guide>'
            .'</package>');
        $z->close();
    }
}
