<?php

namespace App\Http\Controllers\Libros;

use App\Http\Controllers\Controller;
use App\Jobs\ArmarLibro;
use App\Jobs\EscribirCapituloLibro;
use App\Models\Configuracion;
use App\Models\Libros\Libro;
use App\Models\Libros\LibroCapitulo;
use App\Services\Libros\Gemini;
use App\Services\Libros\Kdp;
use App\Services\Libros\Portada;
use App\Services\Libros\Redactor;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;

/** Libros para Amazon KDP: datos, IA (Gemini), pegar texto y armar los archivos. */
class LibroController extends Controller
{
    public function index()
    {
        return view('libros.index', [
            'libros' => Libro::withCount('capitulos')->withSum('capitulos', 'palabras')->latest('updated_at')->paginate(24),
            'gemini' => Gemini::configurado(),
        ]);
    }

    // ---------- Conexión con Gemini ----------
    public function gemini()
    {
        $c = Configuracion::actual();

        return view('libros.gemini', ['tieneLlave' => filled($c->gemini_api_key) || filled(config('services.gemini.key')), 'modelo' => Gemini::modelo()]);
    }

    public function guardarGemini(Request $r)
    {
        $d = $r->validate(['llave' => ['nullable', 'string', 'max:120', 'regex:/^[A-Za-z0-9_\-]{20,120}$/'], 'modelo' => ['nullable', 'string', 'max:80', 'regex:/^[a-z0-9.\-]+$/'], 'quitar' => 'nullable|boolean'],
            ['llave.regex' => 'La llave de Gemini tiene letras, números, guiones (empieza normalmente con «AIza»).', 'modelo.regex' => 'Escriba el nombre del modelo tal como lo da Google, por ejemplo gemini-flash-lite-latest.']);
        $c = Configuracion::actual();
        $cambios = ['gemini_modelo' => $d['modelo'] ?? null];
        if ($r->boolean('quitar')) $cambios['gemini_api_key'] = null;
        elseif (filled($d['llave'] ?? null)) $cambios['gemini_api_key'] = $d['llave'];
        $c->update($cambios);

        return redirect()->route('libros.gemini')->with('mensaje', 'Conexión con Gemini guardada.');
    }

    public function probarGemini(Gemini $ia)
    {
        try {
            $t = $ia->texto('Responde en español, muy breve.', 'Escribe una frase corta de bienvenida para un escritor.', 0.7, 100);

            return back()->with('mensaje', '✓ Gemini respondió: «'.\Illuminate\Support\Str::limit($t, 140).'»');
        } catch (\Throwable $e) {
            return back()->with('error', $e->getMessage());
        }
    }

    // ---------- Libro ----------
    private function reglas(): array
    {
        return [
            'titulo' => 'required|string|max:200', 'subtitulo' => 'nullable|string|max:200',
            'autor_nombre' => 'required|string|max:100', 'autor_apellidos' => 'nullable|string|max:100',
            'serie' => 'nullable|string|max:150', 'edicion' => 'nullable|string|max:20',
            'tipo' => ['required', Rule::in(array_keys(Libro::TIPOS))], 'idioma' => 'required|in:es,en',
            'tema' => 'nullable|string|max:3000', 'publico' => 'nullable|string|max:200', 'tono' => 'nullable|string|max:100',
            'tamano' => ['required', Rule::in(array_keys(Kdp::TAMANOS))], 'papel' => 'required|in:blanco,crema',
            'tipografia' => ['required', Rule::in(array_keys(Libro::TIPOGRAFIAS))],
            'dedicatoria' => 'nullable|string|max:600', 'epigrafe' => 'nullable|string|max:600',
            'agradecimientos' => 'nullable|string|max:8000', 'sobre_autor' => 'nullable|string|max:4000',
            'contraportada' => 'nullable|string|max:1500', 'descripcion' => 'nullable|string|max:4000',
            'palabras_clave' => 'nullable|array|max:7', 'palabras_clave.*' => 'nullable|string|max:50',
            'categorias' => 'nullable|array|max:3', 'categorias.*' => 'nullable|string|max:150',
            'isbn' => ['nullable', 'string', 'max:30', function ($a, $v, $fail) { if ($v !== null && $v !== '' && !self::isbnValido($v)) $fail('Ese ISBN no es válido. Cópielo tal como se lo da Amazon (13 números, ej. 9798156283194).'); }],
            'portada_plantilla' => ['required', Rule::in(array_keys(Libro::PLANTILLAS_PORTADA))],
            'portada_color1' => ['required', 'regex:/^#[0-9a-fA-F]{6}$/'], 'portada_color2' => ['required', 'regex:/^#[0-9a-fA-F]{6}$/'],
            'imagen' => 'nullable|image|mimes:jpg,jpeg,png,webp|max:20480', 'quitar_imagen' => 'nullable|boolean',
        ];
    }

    /** Deja solo los dígitos (y X final en ISBN-10). */
    public static function isbnLimpio(?string $v): string
    {
        return strtoupper(preg_replace('/[^0-9Xx]/', '', preg_replace('/^\s*ISBN[-: ]*/i', '', (string) $v)));
    }

    public static function isbnValido(?string $v): bool
    {
        $n = self::isbnLimpio($v);
        if (preg_match('/^\d{13}$/', $n)) {
            $s = 0;
            for ($i = 0; $i < 12; $i++) $s += (int) $n[$i] * ($i % 2 ? 3 : 1);
            return (10 - $s % 10) % 10 === (int) $n[12];
        }
        if (preg_match('/^\d{9}[\dX]$/', $n)) {
            $s = 0;
            for ($i = 0; $i < 10; $i++) $s += ($n[$i] === 'X' ? 10 : (int) $n[$i]) * (10 - $i);
            return $s % 11 === 0;
        }

        return false;
    }

    private function datos(Request $r): array
    {
        $d = $r->validate($this->reglas(), [], ['autor_nombre' => 'nombre del autor', 'portada_color1' => 'color principal', 'portada_color2' => 'color de acento']);
        foreach (['palabras_clave', 'categorias'] as $k) {
            $d[$k] = array_values(array_filter(array_map('trim', $d[$k] ?? []), fn ($x) => $x !== ''));
        }
        unset($d['imagen'], $d['quitar_imagen']);
        $d['isbn'] = filled($d['isbn'] ?? null) ? self::isbnLimpio($d['isbn']) : null;

        return $d;
    }

    private function imagen(Request $r, Libro $l): void
    {
        if ($r->boolean('quitar_imagen') && $l->portada_imagen) {
            Storage::disk(\App\Support\Archivos::DISCO)->delete($l->portada_imagen);
            $l->update(['portada_imagen' => null]);
        }
        if ($r->hasFile('imagen')) {
            $ruta = $r->file('imagen')->store($l->directorio().'/imagenes', \App\Support\Archivos::DISCO);
            if ($l->portada_imagen) Storage::disk(\App\Support\Archivos::DISCO)->delete($l->portada_imagen);
            $l->update(['portada_imagen' => $ruta]);
        }
    }

    public function create()
    {
        $u = auth()->user();

        return view('libros.form', ['libro' => new Libro(['autor_nombre' => $u->name, 'tipo' => 'guia', 'idioma' => 'es', 'tamano' => '6x9', 'papel' => 'crema', 'tipografia' => 'garamond', 'portada_plantilla' => 'mistico', 'portada_color1' => '#3b2a7a', 'portada_color2' => '#e8c26a'])]);
    }

    public function store(Request $r)
    {
        $l = Libro::create($this->datos($r) + ['user_id' => $r->user()->id]);
        $this->imagen($r, $l);

        return redirect()->route('libros.ver', $l)->with('mensaje', 'Libro creado. Ahora arme los capítulos: con la IA o pegando su texto.')
            ->with('titulo_sugerido', self::revisarTitulo($l->titulo));
    }

    public function show(Libro $libro)
    {
        $libro->load('capitulos');

        return view('libros.ver', ['libro' => $libro, 'gemini' => Gemini::configurado(), 'kdp' => $libro->paginas ? Kdp::portada($libro->paginas, $libro->tamano, $libro->papel) : null]);
    }

    public function edit(Libro $libro)
    {
        return view('libros.form', ['libro' => $libro]);
    }

    public function update(Request $r, Libro $libro)
    {
        $libro->update($this->datos($r));
        $this->imagen($r, $libro);

        return redirect()->route('libros.ver', $libro)->with('mensaje', 'Datos guardados. Vuelva a «Armar archivos» para que se apliquen.')
            ->with('titulo_sugerido', self::revisarTitulo($libro->titulo));
    }

    /**
     * La IA revisa la ortografía del título (lo que escribe el autor). Se recuerda por título para no
     * volver a preguntar a Gemini; si la IA no responde, no se frena nada.
     */
    public static function revisarTitulo(?string $titulo): ?string
    {
        $titulo = trim((string) $titulo);
        if ($titulo === '' || !Gemini::configurado()) return null;
        $k = 'libros:ortografia:'.md5($titulo);
        if (Cache::get($k.':ok')) return null;
        try {
            $c = Cache::rememberForever($k, fn () => app(Redactor::class)->ortografiaTitulo($titulo) ?? '');
        } catch (\Throwable $e) {
            report($e);

            return null;
        }

        return $c !== '' ? $c : null;
    }

    public function corregirTitulo(Request $r, Libro $libro)
    {
        $d = $r->validate(['titulo' => 'required|string|max:200']);
        $libro->update(['titulo' => $d['titulo']]);

        return redirect()->route('libros.ver', $libro)->with('mensaje', 'Título corregido. Toque «Armar archivos» para que salga bien en la portada y el libro.');
    }

    public function tituloBien(Libro $libro)
    {
        Cache::forever('libros:ortografia:'.md5(trim($libro->titulo)).':ok', true);

        return redirect()->route('libros.ver', $libro)->with('mensaje', 'Listo, se deja el título como usted lo escribió.');
    }

    public function destroy(Libro $libro)
    {
        Storage::disk('local')->deleteDirectory($libro->directorio());
        Storage::disk(\App\Support\Archivos::DISCO)->deleteDirectory($libro->directorio());
        $libro->delete();

        return redirect()->route('libros.index')->with('mensaje', 'Libro eliminado.');
    }

    /** Para refrescar la pantalla mientras la IA escribe o se arma el libro. */
    public function estado(Libro $libro)
    {
        $libro->load('capitulos');

        return response()->json([
            'estado' => $libro->estado, 'error' => $libro->error, 'paginas' => $libro->paginas,
            'capitulos' => $libro->capitulos->map(fn ($c) => ['id' => $c->id, 'estado' => $c->estado, 'error' => $c->error, 'palabras' => $c->palabras])->values(),
        ]);
    }

    // ---------- IA ----------
    private function sinGemini()
    {
        return back()->with('error', 'Primero conecte Gemini (es gratis): Libros → Conectar Gemini.');
    }

    public function indiceIa(Request $r, Libro $libro, Redactor $redactor)
    {
        if (!Gemini::configurado()) return $this->sinGemini();
        $n = (int) $r->validate(['capitulos' => 'required|integer|min:3|max:40'])['capitulos'];
        if ($libro->capitulos()->whereNotNull('contenido')->where('contenido', '!=', '')->exists()) {
            return back()->with('error', 'El libro ya tiene capítulos con texto. Para no perder nada, el índice con IA solo se arma en un libro sin texto.');
        }
        try {
            $lista = $redactor->indice($libro, $n);
        } catch (\Throwable $e) {
            return back()->with('error', $e->getMessage());
        }
        $libro->capitulos()->delete();
        foreach ($lista as $i => $c) {
            LibroCapitulo::create(['libro_id' => $libro->id, 'orden' => $i + 1, 'titulo' => $c['titulo'], 'resumen' => $c['resumen']]);
        }

        return back()->with('mensaje', 'La IA propuso '.count($lista).' capítulos. Revíselos y luego toque «Escribir todo con IA» o escriba usted.');
    }

    public function escribirTodo(Libro $libro)
    {
        if (!Gemini::configurado()) return $this->sinGemini();
        $vacios = $libro->capitulos()->where(fn ($q) => $q->whereNull('contenido')->orWhere('contenido', ''))->whereIn('estado', ['vacio', 'error'])->get();
        foreach ($vacios as $c) {
            $c->forceFill(['estado' => 'generando', 'error' => null])->saveQuietly();
            EscribirCapituloLibro::dispatch($c->id);
        }

        return back()->with('mensaje', $vacios->isEmpty() ? 'No hay capítulos vacíos para escribir.' : 'La IA está escribiendo '.$vacios->count().' capítulo(s), uno por uno. Puede salir de esta pantalla: sigue sola.');
    }

    public function fichaIa(Libro $libro, Redactor $redactor)
    {
        if (!Gemini::configurado()) return $this->sinGemini();
        try {
            $f = $redactor->ficha($libro->load('capitulos'));
        } catch (\Throwable $e) {
            return back()->with('error', $e->getMessage());
        }
        $libro->update(array_filter([
            'subtitulo' => $libro->subtitulo ?: $f['subtitulo'], 'descripcion' => $f['descripcion'], 'contraportada' => $f['contraportada'],
            'palabras_clave' => $f['palabras_clave'] ?: null, 'categorias' => $f['categorias'] ?: null,
        ], fn ($v) => $v !== null && $v !== ''));

        return back()->with('mensaje', 'Listos los textos para Amazon: descripción, 7 palabras clave, categorías y contraportada. Revíselos abajo.')->withFragment('amazon');
    }

    // ---------- Pegar texto de otra IA o de Word ----------
    public static function dividir(string $texto): array
    {
        $texto = str_replace(["\r\n", "\r"], "\n", $texto);
        // Marcas fuertes: «Capítulo 3: …» o «# Título». Si las hay, «## » queda como subtítulo dentro del capítulo.
        $fuerte = '/^\s*(?:#\s+(.+)|(?:cap[ií]tulo|chapter)\s+(?:\d+|[ivxlcdm]+|[a-záéíóúñ]+)\b\s*[.:\-–—]?\s*(.*))\s*$/iu';
        $debil = '/^\s*(?:#{1,2}\s+(.+)|(?:cap[ií]tulo|chapter)\s+(?:\d+|[ivxlcdm]+|[a-záéíóúñ]+)\b\s*[.:\-–—]?\s*(.*))\s*$/iu';
        $patron = preg_match('/^\s*(?:#\s+\S|(?:cap[ií]tulo|chapter)\s+\S)/imu', $texto) ? $fuerte : $debil;
        $partes = []; $actual = null;
        foreach (explode("\n", $texto) as $linea) {
            if (preg_match($patron, $linea, $m) && mb_strlen(trim($linea)) <= 160) {
                if ($actual) $partes[] = $actual;
                $titulo = trim($m[1] !== '' ? $m[1] : ($m[2] ?? ''));
                $actual = ['titulo' => $titulo !== '' ? $titulo : trim(preg_replace('/^#+\s*/', '', $linea)), 'contenido' => ''];
                continue;
            }
            $actual ??= ['titulo' => '', 'contenido' => ''];
            $actual['contenido'] .= $linea."\n";
        }
        if ($actual) $partes[] = $actual;
        $partes = array_values(array_filter(array_map(fn ($p) => ['titulo' => mb_substr($p['titulo'], 0, 200), 'contenido' => trim($p['contenido'])], $partes), fn ($p) => $p['contenido'] !== '' || $p['titulo'] !== ''));
        foreach ($partes as $i => &$p) if ($p['titulo'] === '') $p['titulo'] = $i === 0 && count($partes) > 1 ? 'Introducción' : 'Capítulo '.($i + 1);

        return $partes;
    }

    public function pegar(Request $r, Libro $libro)
    {
        $d = $r->validate(['texto' => 'required|string|max:2000000', 'modo' => 'required|in:agregar,reemplazar']);
        $partes = self::dividir($d['texto']);
        if (!$partes) return back()->with('error', 'No se encontró texto para agregar.');
        if ($d['modo'] === 'reemplazar') $libro->capitulos()->delete();
        $orden = (int) $libro->capitulos()->max('orden');
        foreach ($partes as $p) {
            LibroCapitulo::create(['libro_id' => $libro->id, 'orden' => ++$orden, 'titulo' => $p['titulo'], 'contenido' => $p['contenido']]);
        }

        return back()->with('mensaje', 'Se agregaron '.count($partes).' capítulo(s) desde el texto pegado.');
    }

    // ---------- Archivos ----------
    public function armar(Libro $libro)
    {
        if (!$libro->capitulos()->whereNotNull('contenido')->where('contenido', '!=', '')->exists()) {
            return back()->with('error', 'Todavía no hay capítulos con texto.');
        }
        if ($libro->capitulos()->where('estado', 'generando')->exists()) {
            return back()->with('error', 'Espere a que la IA termine de escribir los capítulos.');
        }
        // Antes de armar, que el título no lleve faltas de ortografía (sale en la portada y en Amazon).
        if ($sug = self::revisarTitulo($libro->titulo)) {
            return redirect()->route('libros.ver', $libro)->with('titulo_sugerido', $sug);
        }
        $libro->forceFill(['estado' => 'armando', 'error' => null])->save();
        ArmarLibro::dispatch($libro->id);

        return back()->with('mensaje', 'Armando los archivos (1 a 3 minutos). La pantalla se actualiza sola.')->withFragment('archivos');
    }

    public function descargar(Libro $libro, string $archivo)
    {
        $ruta = $libro->archivo($archivo);
        abort_unless($ruta && Storage::disk('local')->exists($ruta), 404);

        return Storage::disk('local')->download($ruta, basename($ruta));
    }

    /** Vista previa de la portada (sin armar todo). */
    public function vistaPortada(Request $r, Libro $libro)
    {
        $paginas = $libro->paginas ?: max(Kdp::MIN_PAGINAS, 12 + (int) ceil($libro->capitulos()->sum('palabras') / 330));
        $html = (new Portada)->html($libro, $paginas, 'ebook', 240 / Kdp::tamano($libro->tamano)['ancho']); // cabe justo en 240 px

        return response($html)->header('Content-Security-Policy', "default-src 'none'; img-src data:; style-src 'unsafe-inline'; font-src data:; script-src 'unsafe-inline'")->header('X-Frame-Options', 'SAMEORIGIN');
    }
}
