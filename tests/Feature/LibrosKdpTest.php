<?php

namespace Tests\Feature;

use App\Http\Controllers\Libros\LibroController;
use App\Http\Middleware\AceptaTerminos;
use App\Http\Middleware\CorreoVerificado;
use App\Jobs\ArmarLibro;
use App\Jobs\EscribirCapituloLibro;
use App\Models\Configuracion;
use App\Models\Libros\Libro;
use App\Models\Libros\LibroCapitulo;
use App\Models\User;
use App\Services\Libros\Kdp;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class LibrosKdpTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware([CorreoVerificado::class, AceptaTerminos::class]);
        $this->admin = User::create(['usuario' => 'ADMIN', 'email' => 'a@example.test', 'name' => 'Jeffry', 'password' => 'Prueba12345678', 'rol' => 'admin', 'activo' => true]);
    }

    private function libro(array $extra = []): Libro
    {
        return Libro::create($extra + ['user_id' => $this->admin->id, 'titulo' => 'Más allá de la luz', 'autor_nombre' => 'Jeffry', 'autor_apellidos' => 'Zeas', 'tipo' => 'espiritual']);
    }

    private function gemini(array|string $respuesta, int $status = 200): void
    {
        Configuracion::actual()->update(['gemini_api_key' => 'AIzaPrueba1234567890abcdef']);
        $texto = is_array($respuesta) ? json_encode($respuesta) : $respuesta;
        Http::clearResolvedInstances();
        $this->app->forgetInstance(\Illuminate\Http\Client\Factory::class);
        Http::fake(['generativelanguage.googleapis.com/*' => $status === 200
            ? Http::response(['candidates' => [['content' => ['parts' => [['text' => $texto]]]]]])
            : Http::response(['error' => ['message' => 'Resource exhausted']], $status)]);
    }

    public function test_solo_el_admin_y_crear_libro(): void
    {
        $u = User::create(['usuario' => 'X', 'email' => 'x@example.test', 'name' => 'X', 'password' => 'Prueba12345678', 'rol' => 'cyber', 'activo' => true]);
        $this->actingAs($u)->get(route('libros.index'))->assertRedirect();

        $this->actingAs($this->admin)->get(route('libros.index'))->assertOk()->assertSee('Conectar Gemini');
        $this->actingAs($this->admin)->get(route('libros.crear'))->assertOk()->assertSee('Ej: Más allá de la luz');
        $this->actingAs($this->admin)->post(route('libros.guardar'), ['titulo' => 'Mi libro', 'autor_nombre' => 'Jeffry', 'tipo' => 'guia', 'idioma' => 'es', 'tamano' => '6x9', 'papel' => 'crema',
            'tipografia' => 'garamond', 'portada_plantilla' => 'mistico', 'portada_color1' => '#3b2a7a', 'portada_color2' => '#e8c26a', 'palabras_clave' => ['uno', '', 'dos']])->assertRedirect();
        $l = Libro::firstOrFail();
        $this->assertSame(['uno', 'dos'], $l->palabras_clave);
        $this->actingAs($this->admin)->get(route('libros.ver', $l))->assertOk()->assertSee('Datos para llenar Amazon')->assertSee('Pegar texto');
        $this->actingAs($this->admin)->get(route('libros.vista-portada', $l))->assertOk()->assertSee('Mi libro');
    }

    public function test_pegar_texto_separa_capitulos(): void
    {
        $partes = LibroController::dividir("Prólogo suelto.\n\nCapítulo 1: El inicio\nTexto uno.\n\n## Un subtítulo dentro\nmás\n\n# Segundo\nTexto dos.\nCAPÍTULO III — Final\nTexto tres.");
        $this->assertSame(['Introducción', 'El inicio', 'Segundo', 'Final'], array_column($partes, 'titulo'));
        $this->assertStringContainsString('## Un subtítulo dentro', $partes[1]['contenido']);
        // Sin marcas fuertes, «## » sí separa capítulos
        $this->assertSame(['A', 'B'], array_column(LibroController::dividir("## A\nuno\n## B\ndos"), 'titulo'));

        $l = $this->libro();
        $this->actingAs($this->admin)->post(route('libros.pegar', $l), ['texto' => "Capítulo 1: Uno\nHola mundo.\n\nCapítulo 2: Dos\nAdiós.", 'modo' => 'agregar'])->assertSessionHas('mensaje');
        $this->assertSame(['Uno', 'Dos'], $l->capitulos()->pluck('titulo')->all());
        $this->assertSame(2, $l->capitulos()->first()->palabras);
    }

    public function test_ia_propone_indice_y_escribe_capitulos(): void
    {
        $l = $this->libro();
        $this->actingAs($this->admin)->post(route('libros.indice-ia', $l), ['capitulos' => 6])->assertSessionHas('error'); // sin llave

        $this->gemini(['capitulos' => [['titulo' => 'El misterio', 'resumen' => 'Inicio'], ['titulo' => 'Testimonios', 'resumen' => 'Relatos'], ['titulo' => 'La ciencia', 'resumen' => 'Estudios']]]);
        $this->actingAs($this->admin)->post(route('libros.indice-ia', $l), ['capitulos' => 6])->assertSessionHas('mensaje');
        $this->assertSame(['El misterio', 'Testimonios', 'La ciencia'], $l->capitulos()->pluck('titulo')->all());
        Http::assertSent(fn ($r) => $r->hasHeader('x-goog-api-key', 'AIzaPrueba1234567890abcdef') && str_contains($r->url(), 'gemini-flash-lite-latest:generateContent'));

        Queue::fake();
        $this->actingAs($this->admin)->post(route('libros.escribir-todo', $l))->assertSessionHas('mensaje');
        Queue::assertPushed(EscribirCapituloLibro::class, 3);
        $this->assertSame(3, $l->capitulos()->where('estado', 'generando')->count());

        $this->gemini("Hace miles de años…\n\n## Una pregunta\n\nTexto del capítulo.");
        $c = $l->capitulos()->first();
        (new EscribirCapituloLibro($c->id))->handle(app(\App\Services\Libros\Redactor::class));
        $c->refresh();
        $this->assertSame('listo', $c->estado);
        $this->assertTrue($c->ia);
        $this->assertStringContainsString('## Una pregunta', $c->contenido);
        $this->assertTrue($l->fresh()->ia_texto);
    }

    public function test_limite_gratis_de_gemini_reintenta_solo(): void
    {
        $l = $this->libro();
        $c = LibroCapitulo::create(['libro_id' => $l->id, 'orden' => 1, 'titulo' => 'Uno']);
        $c->forceFill(['estado' => 'generando'])->saveQuietly();
        $this->gemini('', 429);
        $job = new EscribirCapituloLibro($c->id);
        $job->withFakeQueueInteractions();
        $job->handle(app(\App\Services\Libros\Redactor::class));
        $job->assertReleased(70);
        $this->assertSame('generando', $c->fresh()->estado);
        $this->assertStringContainsString('límite gratis', $c->fresh()->error);
    }

    public function test_ficha_para_amazon_con_ia(): void
    {
        $l = $this->libro();
        LibroCapitulo::create(['libro_id' => $l->id, 'orden' => 1, 'titulo' => 'Uno', 'contenido' => 'Texto']);
        $this->gemini(['subtitulo' => 'Un viaje', 'descripcion' => '<b>Gran</b> libro', 'contraportada' => 'Atrás', 'palabras_clave' => ['a', 'b', 'c', 'd', 'e', 'f', 'g', 'h'], 'categorias' => ['X > Y']]);
        $this->actingAs($this->admin)->post(route('libros.ficha-ia', $l))->assertSessionHas('mensaje');
        $l->refresh();
        $this->assertSame('Un viaje', $l->subtitulo);
        $this->assertCount(7, $l->palabras_clave);
        $this->actingAs($this->admin)->get(route('libros.ver', $l))->assertSee('Gran libro')->assertSee('Contenido generado por IA');
    }

    public function test_medidas_de_kdp(): void
    {
        $this->assertSame(0.375, Kdp::medianil(120));
        $this->assertSame(0.5, Kdp::medianil(151));
        $this->assertSame(0.625, Kdp::medianil(301));
        $this->assertSame(0.5, Kdp::lomo(200, 'crema'));
        $this->assertSame(0.4504, Kdp::lomo(200, 'blanco'));
        $p = Kdp::portada(200, '6x9', 'crema');
        $this->assertSame(12.75, $p['ancho']);  // 0.125 + 6 + 0.5 + 6 + 0.125
        $this->assertSame(9.25, $p['alto']);
        $this->assertFalse(Kdp::lomoConTexto(79));
        $this->assertTrue(Kdp::lomoConTexto(80));
    }

    public function test_arma_interior_portada_y_epub(): void
    {
        Storage::fake('local');
        $l = $this->libro(['dedicatoria' => 'A mi familia', 'sobre_autor' => 'Escritor.', 'contraportada' => 'Un viaje.', 'isbn' => '9798156283194']);
        $par = str_repeat('La pregunta sobre lo que ocurre después de la muerte acompaña a la humanidad. ', 30);
        foreach (['Uno', 'Dos', 'Tres'] as $i => $t) {
            LibroCapitulo::create(['libro_id' => $l->id, 'orden' => $i + 1, 'titulo' => $t, 'contenido' => implode("\n\n", array_fill(0, 8, $par))]);
        }
        $info = ArmarLibro::ejecutar($l->load('capitulos'));
        $l->refresh();
        $this->assertSame('listo', $l->estado);
        $this->assertGreaterThanOrEqual(24, $info['paginas']);
        $this->assertSame(0, $info['paginas'] % 2);
        $this->assertSame(0, $info['capitulos_en_par'], 'Todos los capítulos empiezan en página derecha');
        foreach (['interior', 'portada', 'portada_jpg', 'epub', 'lectura'] as $k) Storage::disk('local')->assertExists($l->archivo($k));
        // PDF para leer: portada + interior + contraportada, todo en 6 × 9
        $lectura = (string) shell_exec('pdfinfo '.escapeshellarg(Storage::disk('local')->path($l->archivo('lectura'))));
        $this->assertMatchesRegularExpression('/Pages:\s+'.($info['paginas'] + 2).'\b/', $lectura);
        $this->assertMatchesRegularExpression('/Page size:\s+432 x 648 pts/', $lectura);
        $this->actingAs($this->admin)->get(route('libros.ver', $l))->assertSee('Libro completo (PDF para leer)');
        // El ISBN solo va en el PDF para leer (página legal y código de barras); en lo de Amazon no.
        $txt = fn ($k) => (string) shell_exec('pdftotext '.escapeshellarg(Storage::disk('local')->path($l->archivo($k))).' - 2>/dev/null');
        $this->assertStringContainsString('ISBN: 9798156283194', $txt('lectura'));
        $this->assertStringContainsString('ISBN 9798156283194', $txt('lectura'));
        $this->assertStringNotContainsString('9798156283194', $txt('interior'));
        $this->assertStringNotContainsString('9798156283194', $txt('portada'));
        $ep = new \ZipArchive; $ep->open(Storage::disk('local')->path($l->archivo('epub')));
        $this->assertStringNotContainsString('9798156283194', $ep->getFromName('OEBPS/legal.xhtml'));

        $pdf = (string) shell_exec('pdfinfo '.escapeshellarg(Storage::disk('local')->path($l->archivo('interior'))));
        $this->assertMatchesRegularExpression('/Page size:\s+432 x 648 pts/', $pdf); // 6 × 9 in
        $z = new \ZipArchive; $z->open(Storage::disk('local')->path($l->archivo('epub')));
        $this->assertSame('mimetype', $z->getNameIndex(0));
        $this->assertStringContainsString('<dc:title>Más allá de la luz</dc:title>', $z->getFromName('OEBPS/content.opf'));
        $this->assertNotFalse($z->getFromName('OEBPS/cap3.xhtml'));
        // Índice como página (en el recorrido), NCX y guía para Kindle
        $opf = $z->getFromName('OEBPS/content.opf');
        $this->assertStringContainsString('href="indice.xhtml"', $opf);
        $this->assertStringContainsString('<spine toc="ncx">', $opf);
        $this->assertStringContainsString('<reference type="toc"', $opf);
        $this->assertStringContainsString('Tres', $z->getFromName('OEBPS/indice.xhtml'));
        $this->assertNotFalse($z->getFromName('OEBPS/toc.ncx'));
        foreach (['titulo', 'legal', 'dedicatoria', 'indice', 'cap1'] as $f) {
            $this->assertNotFalse(simplexml_load_string($z->getFromName("OEBPS/$f.xhtml")), "$f.xhtml es XHTML válido");
        }
        // Validación oficial si EPUBCheck está instalado (pip install epubcheck)
        $jar = trim((string) shell_exec('python3 -c "import epubcheck,os,glob;print((glob.glob(os.path.dirname(epubcheck.__file__)+\'/**/*.jar\',recursive=True) or [\'\'])[0])" 2>/dev/null'));
        if ($jar !== '' && trim((string) shell_exec('command -v java'))) {
            $salida = (string) shell_exec('java -jar '.escapeshellarg($jar).' '.escapeshellarg(Storage::disk('local')->path($l->archivo('epub'))).' 2>&1');
            $this->assertStringContainsString('No errors or warnings detected', $salida, $salida);
        }

        $this->actingAs($this->admin)->get(route('libros.descargar', [$l, 'epub']))->assertOk()->assertDownload();
    }

    public function test_isbn_se_limpia_y_se_valida(): void
    {
        $this->assertSame('9798156283194', LibroController::isbnLimpio('ISBN: 979-8-15628-319-4'));
        $this->assertTrue(LibroController::isbnValido('979-8156283194'));
        $this->assertFalse(LibroController::isbnValido('9798156283195'));
        $l = $this->libro();
        $base = ['titulo' => 'X', 'autor_nombre' => 'J', 'tipo' => 'guia', 'idioma' => 'es', 'tamano' => '6x9', 'papel' => 'crema', 'tipografia' => 'garamond', 'portada_plantilla' => 'mistico', 'portada_color1' => '#3b2a7a', 'portada_color2' => '#e8c26a'];
        $this->actingAs($this->admin)->put(route('libros.actualizar', $l), $base + ['isbn' => '123'])->assertSessionHasErrors('isbn');
        $this->actingAs($this->admin)->put(route('libros.actualizar', $l), $base + ['isbn' => 'ISBN 979-8-15628-319-4'])->assertSessionHasNoErrors();
        $this->assertSame('9798156283194', $l->fresh()->isbn);
    }

    public function test_la_ia_revisa_la_ortografia_del_titulo(): void
    {
        \Illuminate\Support\Facades\Cache::flush();
        $l = $this->libro(['titulo' => 'Mas alla de la luz']);
        LibroCapitulo::create(['libro_id' => $l->id, 'orden' => 1, 'titulo' => 'Uno', 'contenido' => 'Texto.']);
        $this->gemini(['corregido' => 'Más allá de la luz']);
        $base = ['titulo' => 'Mas alla de la luz', 'autor_nombre' => 'J', 'tipo' => 'guia', 'idioma' => 'es', 'tamano' => '6x9', 'papel' => 'crema', 'tipografia' => 'garamond', 'portada_plantilla' => 'mistico', 'portada_color1' => '#3b2a7a', 'portada_color2' => '#e8c26a'];

        // Al guardar avisa y propone la corrección
        $this->actingAs($this->admin)->put(route('libros.actualizar', $l), $base)->assertSessionHas('titulo_sugerido', 'Más allá de la luz');
        $this->actingAs($this->admin)->withSession(['titulo_sugerido' => 'Más allá de la luz'])->get(route('libros.ver', $l))
            ->assertSee('Revise la ortografía del título')->assertSee('Usar la corrección');

        // No deja armar con la falta
        $this->actingAs($this->admin)->post(route('libros.armar', $l))->assertSessionHas('titulo_sugerido');
        $this->assertNotSame('armando', $l->fresh()->estado);

        // Usar la corrección
        $this->actingAs($this->admin)->post(route('libros.titulo.corregir', $l), ['titulo' => 'Más allá de la luz'])->assertRedirect();
        $this->assertSame('Más allá de la luz', $l->fresh()->titulo);

        // Título bien escrito: no molesta
        $this->gemini(['corregido' => 'Más allá de la luz']);
        $this->assertNull(LibroController::revisarTitulo('Más allá de la luz'));

        // Si la IA cambia el título entero, no se propone (solo ortografía)
        $this->gemini(['corregido' => 'El misterio de la eternidad']);
        $this->assertNull(LibroController::revisarTitulo('La vida despues'));

        // «Está bien así» deja armar con el título tal cual
        $this->gemini(['corregido' => 'Más allá de la luz']);
        $l->refresh()->update(['titulo' => 'Mas alla de la luz']);
        $this->actingAs($this->admin)->post(route('libros.titulo.bien', $l));
        $this->assertNull(LibroController::revisarTitulo('Mas alla de la luz'));
    }
}
