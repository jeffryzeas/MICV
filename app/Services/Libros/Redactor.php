<?php

namespace App\Services\Libros;

use App\Models\Libros\Libro;
use App\Models\Libros\LibroCapitulo;

/** Lo que se le pide a la IA para armar un libro: índice, capítulos y textos para Amazon. */
class Redactor
{
    public function __construct(private Gemini $ia) {}

    private function base(Libro $l): string
    {
        $tipo = Libro::TIPOS[$l->tipo] ?? $l->tipo;

        return "Eres un escritor y editor profesional que escribe en español neutro, claro y cálido, para lectores de Latinoamérica.\n"
            ."Escribes contenido 100 % original: nunca copias textos existentes ni imitas a un autor concreto.\n"
            ."Libro: «{$l->tituloCompleto()}». Tipo: {$tipo}.".($l->publico ? " Público: {$l->publico}." : '').($l->tono ? " Tono: {$l->tono}." : '')
            .($l->tema ? "\nIdea del autor: {$l->tema}" : '')
            .($l->tipo === 'espiritual' ? "\nEn temas de fe, misterio o vida después de la muerte, presenta creencias, tradiciones y testimonios como lo que son, con respeto y sin afirmar como hecho comprobado lo que no lo es. No des consejos médicos." : '')
            .($l->tipo === 'guia' ? "\nDa consejos prácticos y ejemplos concretos; no inventes estadísticas ni citas atribuidas a personas reales." : '');
    }

    /** Propone el índice: [['titulo' => ..., 'resumen' => ...], ...] */
    public function indice(Libro $l, int $capitulos = 10): array
    {
        $capitulos = max(3, min(40, $capitulos));
        $d = $this->ia->json($this->base($l),
            "Propón el índice del libro con exactamente {$capitulos} capítulos en un orden lógico que enganche al lector.\n"
            .'Responde solo JSON: {"capitulos":[{"titulo":"…","resumen":"2 o 3 frases de lo que trata"}]}. Títulos cortos y atractivos, sin numerar.');
        $lista = array_values(array_filter(array_map(fn ($c) => [
            'titulo' => mb_substr(trim((string) ($c['titulo'] ?? '')), 0, 200), 'resumen' => mb_substr(trim((string) ($c['resumen'] ?? '')), 0, 1000),
        ], $d['capitulos'] ?? []), fn ($c) => $c['titulo'] !== ''));
        if (!$lista) throw new \RuntimeException('La IA no propuso capítulos. Intente de nuevo o escriba la idea con más detalle.');

        return $lista;
    }

    /** Palabras sugeridas por capítulo según el tipo de libro. */
    public static function largo(string $tipo): int
    {
        return ['novela' => 3000, 'cuentos' => 1800, 'infantil' => 150, 'cuaderno' => 200, 'espiritual' => 2200][$tipo] ?? 2200;
    }

    public function capitulo(Libro $l, LibroCapitulo $c): string
    {
        $indice = $l->capitulos->map(fn ($x) => ($x->orden).'. '.$x->titulo)->implode("\n");
        $palabras = self::largo($l->tipo);

        return trim($this->ia->texto($this->base($l)
            ."\nFormato: texto en Markdown sencillo. Usa «## » para subtítulos, **negrita** con moderación, listas con «- » solo si ayudan y «> » para citas o reflexiones."
            ."\nNo pongas el título del capítulo al inicio (el sistema lo agrega). No uses tablas, enlaces ni emojis. Párrafos de 3 a 6 líneas.",
            "Índice completo del libro:\n{$indice}\n\nEscribe ahora el capítulo {$c->orden}: «{$c->titulo}».".($c->resumen ? "\nDe qué trata: {$c->resumen}" : '')
            ."\nLargo aproximado: {$palabras} palabras. Que se lea fluido, con ejemplos y una transición natural hacia el siguiente capítulo.", 0.85, 12000));
    }

    /**
     * Revisa la ortografía del título que escribió el autor (tildes, letras, signos).
     * Devuelve el título corregido, o null si está bien. No cambia palabras ni el estilo.
     */
    public function ortografiaTitulo(string $titulo): ?string
    {
        $titulo = trim($titulo);
        if ($titulo === '') return null;
        $d = $this->ia->json(
            'Eres un corrector ortográfico profesional del español (normas de la RAE). Solo corriges ortografía: tildes, letras equivocadas, '
            .'signos de apertura (¿ ¡) y errores de tipeo evidentes. No cambias palabras por sinónimos, no reordenas, no traduces, '
            .'no agregas ni quitas palabras y respetas las mayúsculas que usó el autor. Los nombres propios se dejan como están.',
            "Revisa este título de libro:
«{$titulo}»
"
            .'Responde solo JSON: {"corregido":"el título con la ortografía corregida (igual si está bien)"}', 0.0, 512);
        $c = trim((string) ($d['corregido'] ?? ''), " \t\n«»\"");
        if ($c === '' || $c === $titulo) return null;
        // Seguridad: si la IA cambió demasiado (no es solo ortografía), no se propone.
        $plano = fn ($t) => mb_strtolower(preg_replace('/[^\p{L}\p{N}]/u', '', \Illuminate\Support\Str::ascii($t)));
        similar_text($plano($titulo), $plano($c), $pct);

        return $pct >= 80 ? mb_substr($c, 0, 200) : null;
    }

    /** Datos para llenar Amazon: subtítulo, descripción, 7 palabras clave, 3 categorías y texto de contraportada. */
    public function ficha(Libro $l): array
    {
        $indice = $l->capitulos->pluck('titulo')->implode('; ');
        $d = $this->ia->json($this->base($l),
            "Prepara los textos para publicar en Amazon KDP. Capítulos: {$indice}.\n"
            .'Responde solo JSON: {"subtitulo":"…","descripcion":"…","contraportada":"…","palabras_clave":["…"],"categorias":["…"]}.'
            ."\n- descripcion: 150 a 300 palabras que vendan el libro; puede usar <b>, <i>, <br> y <ul><li> (HTML que acepta Amazon)."
            ."\n- contraportada: 60 a 110 palabras en texto plano para la tapa trasera."
            ."\n- palabras_clave: exactamente 7 frases cortas (máx. 50 caracteres) que la gente escribiría en el buscador de Amazon, sin repetir el título."
            ."\n- categorias: 3 categorías de libros de Amazon que encajen (ruta tipo «Religión y espiritualidad > New Age»).", 0.7);

        return [
            'subtitulo' => mb_substr(trim((string) ($d['subtitulo'] ?? '')), 0, 200),
            'descripcion' => mb_substr(trim((string) ($d['descripcion'] ?? '')), 0, 4000),
            'contraportada' => mb_substr(trim((string) ($d['contraportada'] ?? '')), 0, 1200),
            'palabras_clave' => array_slice(array_values(array_filter(array_map(fn ($p) => mb_substr(trim((string) $p), 0, 50), (array) ($d['palabras_clave'] ?? [])))), 0, 7),
            'categorias' => array_slice(array_values(array_filter(array_map(fn ($p) => mb_substr(trim((string) $p), 0, 150), (array) ($d['categorias'] ?? [])))), 0, 3),
        ];
    }
}
