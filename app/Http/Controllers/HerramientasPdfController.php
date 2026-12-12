<?php

namespace App\Http\Controllers;

use App\Models\Actividad;
use App\Models\Configuracion;
use App\Services\MotorPdf;
use App\Support\HerramientasPdf;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use RuntimeException;

class HerramientasPdfController extends Controller
{
    public function __construct(private MotorPdf $motor) {}

    public function index(Request $r)
    {
        $grupos = collect(HerramientasPdf::todas())->groupBy('grupo');

        return view('pdf.index', [
            'grupos' => $grupos,
            'conf' => Configuracion::actual(),
            'esAdmin' => $r->user()->esAdmin(),
            'instalado' => is_executable((string) config('pdf.python')),
        ]);
    }

    public function acceso(Request $r)
    {
        abort_unless($r->user()->esAdmin(), 403);
        $conf = Configuracion::actual();
        $conf->update(['pdf_negocios' => $r->boolean('pdf_negocios'), 'pdf_clientes' => $r->boolean('pdf_clientes')]);
        Actividad::registrar('pdf.acceso', 'Herramientas PDF · negocios: '.($conf->pdf_negocios ? 'sí' : 'no').' · clientes: '.($conf->pdf_clientes ? 'sí' : 'no'));

        return back()->with('mensaje', 'Acceso a las herramientas PDF actualizado.');
    }

    public function herramienta(string $clave)
    {
        abort_unless(HerramientasPdf::existe($clave), 404);
        $h = HerramientasPdf::datos($clave);
        if ($h['editor']) {
            return redirect()->route('pdf.editor', ['modo' => $h['editor'], 'h' => $clave]);
        }

        return view('pdf.herramienta', ['h' => $h, 'maxMb' => config('pdf.max_mb'), 'otras' => collect(HerramientasPdf::todas())->where('grupo', $h['grupo'])->where('clave', '!=', $clave)->take(4)]);
    }

    public function editor(Request $r)
    {
        $modo = in_array($r->query('modo'), ['paginas', 'editar', 'firmar'], true) ? $r->query('modo') : 'editar';
        $trabajo = $r->query('trabajo');
        if ($trabajo && !$this->motor->meta((string) $trabajo, $r->user())) {
            $trabajo = null;
        }
        $clave = HerramientasPdf::existe((string) $r->query('h')) ? (string) $r->query('h') : 'editor';
        // Si viene del Driver, al terminar se puede guardar de vuelta (nueva versión o archivo nuevo).
        $driver = null;
        if (Str::isUuid((string) $r->query('driver'))) {
            $item = \App\Models\Driver\Item::vivos()->where('uuid', $r->query('driver'))->first();
            if ($item && app(\App\Services\Driver\Acceso::class)->puedeEditar($r->user(), $item)) {
                $driver = ['id' => $item->uuid, 'nombre' => $item->nombre, 'url' => route('driver.desde-pdf', $item->uuid)];
            }
        }

        return view('pdf.editor', ['modo' => $modo, 'trabajo' => $trabajo, 'h' => HerramientasPdf::datos($clave), 'maxMb' => config('pdf.max_mb'), 'driver' => $driver]);
    }

    // ───────────── API del trabajo (JSON) ─────────────

    public function crear(Request $r): JsonResponse
    {
        return response()->json(['trabajo' => $this->motor->crear($r->user())]);
    }

    public function estado(Request $r, string $trabajo): JsonResponse
    {
        $meta = $this->metaO404($r, $trabajo);
        $archivos = [];
        foreach ($meta['archivos'] as $a) {
            $archivos[] = $this->ficha($trabajo, $a, $a['familia'] === 'pdf' ? $this->paginas($r, $trabajo, $a['id'], 'todas') : null);
        }

        return response()->json(['trabajo' => $trabajo, 'archivos' => $archivos]);
    }

    public function subir(Request $r, string $trabajo): JsonResponse
    {
        $this->metaO404($r, $trabajo);
        $max = config('pdf.max_mb') * 1024;
        $r->validate(['archivo' => ['required', 'file', 'max:'.$max]], [
            'archivo.max' => 'Cada archivo puede pesar hasta '.config('pdf.max_mb').' MB.',
            'archivo.uploaded' => 'El archivo no se pudo subir: puede pesar más de lo que permite el servidor.',
        ]);
        try {
            $a = $this->motor->agregar($trabajo, $r->user(), $r->file('archivo'));
            $paginas = $a['familia'] === 'pdf' && $r->input('vista') ? $this->paginas($r, $trabajo, $a['id'], (string) $r->input('vista')) : null;
        } catch (RuntimeException $e) {
            if (isset($a)) {
                $this->motor->quitar($trabajo, $r->user(), $a['id']);
            }

            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json(['archivo' => $this->ficha($trabajo, $this->motor->archivo($this->motor->meta($trabajo, $r->user()), $a['id']), $paginas)]);
    }

    public function quitar(Request $r, string $trabajo, string $archivo): JsonResponse
    {
        $this->metaO404($r, $trabajo);
        $this->motor->quitar($trabajo, $r->user(), $archivo);

        return response()->json(['ok' => true]);
    }

    public function vista(Request $r, string $trabajo, string $imagen)
    {
        $this->metaO404($r, $trabajo);
        $ruta = $this->motor->vista($trabajo, $imagen);
        abort_unless($ruta, 404);

        return response()->file($ruta, ['Content-Type' => 'image/png', 'Cache-Control' => 'private, max-age=3600']);
    }

    /** Página en alta resolución para el lienzo del editor. */
    public function pagina(Request $r, string $trabajo, string $archivo, int $n): JsonResponse
    {
        $this->metaO404($r, $trabajo);
        $ancho = (int) min(2000, max(400, (int) $r->query('ancho', 1200)));
        $ancho = (int) (ceil($ancho / 200) * 200); // pocos tamaños distintos = más caché
        try {
            $res = $this->motor->vistas($trabajo, $r->user(), $archivo, $ancho, max(0, $n));
        } catch (RuntimeException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }
        $d = $res['detalle'][0];

        return response()->json(['url' => route('pdf.vista', [$trabajo, $d['imagen']]), 'ancho' => $d['ancho'], 'alto' => $d['alto']]);
    }

    public function procesar(Request $r, string $trabajo): JsonResponse
    {
        $meta = $this->metaO404($r, $trabajo);
        $clave = (string) $r->input('herramienta');
        abort_unless(HerramientasPdf::existe($clave), 422);
        $h = HerramientasPdf::datos($clave);
        $r->validate(['archivos' => ['required', 'array', 'max:'.config('pdf.max_archivos')], 'archivos.*' => ['string'], 'opciones' => ['nullable', 'array']], ['archivos.required' => 'Suba al menos un archivo.']);

        $archivos = [];
        foreach ($r->input('archivos') as $aid) {
            $a = $this->motor->archivo($meta, (string) $aid);
            if (!$a) {
                return response()->json(['message' => 'Uno de los archivos ya no está. Vuelva a subirlo.'], 422);
            }
            $archivos[] = $a;
        }

        try {
            if ($h['editor']) {
                [$operacion, $opciones, $archivos] = $this->opcionesEditor($r, $trabajo, $meta, $archivos);
            } else {
                $operacion = $h['operacion'];
                $opciones = array_intersect_key((array) $r->input('opciones', []), array_flip(HerramientasPdf::OPCIONES[$clave] ?? []));
                foreach ($archivos as $a) {
                    if ($a['familia'] !== $h['acepta']) {
                        throw new RuntimeException('«'.$a['nombre'].'» no sirve para esta herramienta.');
                    }
                }
                if (count($archivos) < $h['minimo']) {
                    throw new RuntimeException('Esta herramienta necesita al menos '.$h['minimo'].' archivos.');
                }
                if (!$h['multiple']) {
                    $archivos = array_slice($archivos, 0, 1);
                }
            }
            [$corrida, $res] = $this->motor->procesar($trabajo, $operacion, $archivos, $opciones);
        } catch (RuntimeException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }
        Actividad::registrar('pdf.'.$clave, $h['titulo'].' · '.count($archivos).' archivo(s)');

        $salida = [];
        foreach ($res['archivos'] as $nombre) {
            $ruta = $this->motor->resultado($trabajo, $corrida, $nombre);
            if ($ruta) {
                $salida[] = [
                    'nombre' => $nombre, 'tamano' => filesize($ruta), 'pdf' => str_ends_with(strtolower($nombre), '.pdf'), 'corrida' => $corrida,
                    'url' => route('pdf.descargar', [$trabajo, $corrida, $nombre]),
                    'ver' => route('pdf.descargar', [$trabajo, $corrida, $nombre, 'ver' => 1]),
                    'editar' => str_ends_with(strtolower($nombre), '.pdf') ? route('pdf.seguir', [$trabajo, $corrida, $nombre]) : null,
                ];
            }
        }

        return response()->json(['archivos' => $salida, 'antes' => $res['antes'] ?? null, 'despues' => $res['despues'] ?? null, 'paginas' => $res['paginas'] ?? null, 'partes' => $res['partes'] ?? null]);
    }

    public function descargar(Request $r, string $trabajo, string $corrida, string $archivo)
    {
        $this->metaO404($r, $trabajo);
        $ruta = $this->motor->resultado($trabajo, $corrida, $archivo);
        abort_unless($ruta, 404, 'El archivo ya no está disponible: los resultados se borran a las pocas horas.');
        if ($r->boolean('ver') && str_ends_with(strtolower($archivo), '.pdf')) {
            return response()->file($ruta, ['Content-Type' => 'application/pdf', 'Content-Disposition' => 'inline; filename="'.addslashes($archivo).'"']);
        }

        return response()->download($ruta, $archivo);
    }

    /** Abre un resultado en el editor (en un trabajo nuevo). */
    public function seguir(Request $r, string $trabajo, string $corrida, string $archivo): JsonResponse
    {
        $this->metaO404($r, $trabajo);
        $ruta = $this->motor->resultado($trabajo, $corrida, $archivo);
        abort_unless($ruta && str_ends_with(strtolower($archivo), '.pdf'), 404);
        $nuevo = $this->motor->crear($r->user());
        $this->motor->agregarDesdeRuta($nuevo, $r->user(), $ruta, $archivo);

        return response()->json(['url' => route('pdf.editor', ['trabajo' => $nuevo])]);
    }

    // ───────────── apoyo ─────────────

    private function metaO404(Request $r, string $trabajo): array
    {
        $meta = Str::isUuid($trabajo) ? $this->motor->meta($trabajo, $r->user()) : null;
        abort_unless($meta, 404, 'Este trabajo ya no existe: los archivos se borran a las pocas horas.');

        return $meta;
    }

    private function paginas(Request $r, string $trabajo, string $aid, string $cuales): array
    {
        try {
            $res = $this->motor->vistas($trabajo, $r->user(), $aid, 260, null, $cuales === 'primera' ? 1 : null);
        } catch (RuntimeException $e) {
            // Un PDF con contraseña se acepta igual (para «Quitar contraseña»), sin vista previa.
            if (str_starts_with($e->getMessage(), 'El PDF está protegido')) {
                return ['total' => null, 'lista' => [], 'protegido' => true];
            }
            throw $e;
        }

        return [
            'total' => $res['paginas'],
            'lista' => array_map(fn ($d) => [
                'pagina' => $d['pagina'], 'ancho' => $d['ancho'], 'alto' => $d['alto'],
                'url' => route('pdf.vista', [$trabajo, $d['imagen']]),
            ], $res['detalle']),
        ];
    }

    private function ficha(string $trabajo, array $a, ?array $paginas): array
    {
        return ['id' => $a['id'], 'nombre' => $a['nombre'], 'familia' => $a['familia'], 'tamano' => $a['tamano'], 'paginas' => $paginas];
    }

    /** Arma las opciones de «organizar» con lo que envía el editor visual. */
    private function opcionesEditor(Request $r, string $trabajo, array $meta, array $archivos): array
    {
        $pdfs = array_values(array_filter($archivos, fn ($a) => $a['familia'] === 'pdf'));
        if (!$pdfs) {
            throw new RuntimeException('Suba al menos un PDF.');
        }
        $paginas = (array) $r->input('paginas', []);
        if (!$paginas || count($paginas) > config('pdf.max_paginas')) {
            throw new RuntimeException('El documento debe tener entre 1 y '.config('pdf.max_paginas').' páginas.');
        }
        $limpias = [];
        foreach ($paginas as $p) {
            $limpias[] = ['archivo' => (int) ($p['archivo'] ?? 0), 'pagina' => (int) ($p['pagina'] ?? 0), 'giro' => (int) ($p['giro'] ?? 0)];
        }

        $imagenes = [];
        $elementos = [];
        $dirFirmas = $this->motor->dir($trabajo).'/firmas';
        // Firmas e imágenes llegan una sola vez (recursos) aunque se usen en varias páginas.
        $recursos = [];
        foreach (array_slice((array) $r->input('recursos', []), 0, 30, true) as $k => $datos) {
            $clave = $this->guardarDataUrl((string) $datos, $dirFirmas);
            $recursos[(string) $k] = $clave;
            $imagenes[$clave] = $dirFirmas.'/'.$clave;
        }
        foreach (array_slice((array) $r->input('elementos', []), 0, 2000) as $e) {
            if (!is_array($e)) {
                continue;
            }
            if (in_array($e['tipo'] ?? '', ['imagen', 'firma'], true)) {
                if (isset($e['recurso'], $recursos[(string) $e['recurso']])) {
                    $e['imagen'] = $recursos[(string) $e['recurso']];
                } elseif (!empty($e['datos'])) {
                    $clave = $this->guardarDataUrl((string) $e['datos'], $dirFirmas);
                    $imagenes[$clave] = $dirFirmas.'/'.$clave;
                    $e['imagen'] = $clave;
                } elseif (!empty($e['imagen']) && ($img = $this->motor->archivo($meta, (string) $e['imagen'])) && $img['familia'] === 'imagen') {
                    $imagenes[$img['id']] = $this->motor->ruta($trabajo, $img);
                } else {
                    continue;
                }
                unset($e['datos'], $e['recurso']);
            }
            $elementos[] = $e;
        }
        $nombre = $r->filled('nombre') ? Str::limit(preg_replace('/[^\pL\pN\- _.]+/u', '', (string) $r->input('nombre')), 80, '') : $pdfs[0]['nombre'];

        return ['organizar', ['paginas' => $limpias, 'elementos' => $elementos, 'imagenes' => $imagenes, 'nombre' => $nombre ?: 'documento', 'sufijo' => $r->filled('nombre') ? '' : '-editado'], $pdfs];
    }

    /** Firma dibujada o imagen pegada (data:image/png;base64,...). */
    private function guardarDataUrl(string $datos, string $dir): string
    {
        if (!preg_match('#^data:image/(png|jpeg);base64,([A-Za-z0-9+/=]+)$#', $datos, $m) || strlen($m[2]) > 4_000_000) {
            throw new RuntimeException('La firma o imagen no es válida (máximo 3 MB, PNG o JPG).');
        }
        $bin = base64_decode($m[2], true);
        if ($bin === false || !@getimagesizefromstring($bin)) {
            throw new RuntimeException('La firma o imagen no es válida.');
        }
        File::ensureDirectoryExists($dir, 0700);
        $clave = Str::lower(Str::random(16)).'.'.($m[1] === 'jpeg' ? 'jpg' : 'png');
        file_put_contents($dir.'/'.$clave, $bin);

        return $clave;
    }
}
