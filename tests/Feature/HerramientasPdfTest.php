<?php

namespace Tests\Feature;

use App\Http\Middleware\AceptaTerminos;
use App\Http\Middleware\CorreoVerificado;
use App\Models\Configuracion;
use App\Models\Cyber;
use App\Models\User;
use App\Services\MotorPdf;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Tests\TestCase;

class HerramientasPdfTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware([CorreoVerificado::class, AceptaTerminos::class]);
        $this->admin = $this->usuario('admin');
    }

    protected function tearDown(): void
    {
        File::deleteDirectory(app(MotorPdf::class)->raiz());
        parent::tearDown();
    }

    private function usuario(string $rol, ?Cyber $cy = null, ?array $permisos = null, ?int $encargado = null): User
    {
        $s = Str::random(8);

        return User::create(['usuario' => $s, 'email' => $s.'@example.test', 'name' => 'Prueba', 'password' => 'Prueba12345678', 'rol' => $rol, 'cyber_id' => $cy?->id, 'activo' => true, 'permisos' => $permisos, 'encargado_id' => $encargado]);
    }

    private function negocio(): Cyber
    {
        return Cyber::create(['codigo' => Str::upper(Str::random(8)), 'nombre' => 'Negocio', 'activo' => true]);
    }

    private function pdfFalso(string $nombre = 'doc.pdf', int $paginas = 2): UploadedFile
    {
        $contenido = "%PDF-1.4\n";
        $objs = ["<< /Type /Catalog /Pages 2 0 R >>"];
        $kids = [];
        for ($i = 0; $i < $paginas; $i++) {
            $kids[] = (3 + $i).' 0 R';
        }
        $objs[] = '<< /Type /Pages /Kids ['.implode(' ', $kids).'] /Count '.$paginas.' >>';
        for ($i = 0; $i < $paginas; $i++) {
            $objs[] = '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 595 842] >>';
        }
        $offsets = [];
        foreach ($objs as $k => $o) {
            $offsets[] = strlen($contenido);
            $contenido .= ($k + 1)." 0 obj\n{$o}\nendobj\n";
        }
        $xref = strlen($contenido);
        $contenido .= "xref\n0 ".(count($objs) + 1)."\n0000000000 65535 f \n";
        foreach ($offsets as $off) {
            $contenido .= sprintf("%010d 00000 n \n", $off);
        }
        $contenido .= "trailer\n<< /Size ".(count($objs) + 1)." /Root 1 0 R >>\nstartxref\n{$xref}\n%%EOF";

        return UploadedFile::fake()->createWithContent($nombre, $contenido);
    }

    private function motorInstalado(): void
    {
        if (!is_executable((string) config('pdf.python'))) {
            $this->markTestSkipped('El motor PDF (storage/app/pdf-venv) no está instalado.');
        }
    }

    // ───────── acceso ─────────

    public function test_solo_admin_por_defecto_y_el_admin_decide_para_negocios_y_clientes(): void
    {
        $cy = $this->negocio();
        $encargado = $this->usuario('cyber', $cy);
        $cajero = $this->usuario('cyber', $cy, ['pos.vender'], $encargado->id);
        $cliente = $this->usuario('cliente');

        $this->actingAs($this->admin)->get(route('pdf.index'))->assertOk()->assertSee('¿Quién puede usar las herramientas PDF?');
        foreach ([$encargado, $cajero, $cliente] as $u) {
            $this->actingAs($u)->get(route('pdf.index'))->assertForbidden();
        }

        $this->actingAs($encargado)->post(route('pdf.acceso'), ['pdf_negocios' => 1])->assertForbidden();
        $this->actingAs($this->admin)->post(route('pdf.acceso'), ['pdf_negocios' => 1])->assertRedirect();
        $this->assertTrue(Configuracion::actual()->pdf_negocios);
        $this->assertFalse(Configuracion::actual()->pdf_clientes);

        $this->actingAs($encargado)->get(route('pdf.index'))->assertOk()->assertDontSee('¿Quién puede usar las herramientas PDF?');
        $this->actingAs($cajero)->get(route('pdf.index'))->assertForbidden(); // sin el permiso «pdf»
        $this->actingAs($cliente)->get(route('pdf.index'))->assertForbidden();

        $cajero->update(['permisos' => ['pos.vender', 'pdf']]);
        $this->actingAs($cajero->fresh())->get(route('pdf.herramienta', 'unir'))->assertOk();

        $this->actingAs($this->admin)->post(route('pdf.acceso'), ['pdf_clientes' => 1]);
        $this->actingAs($cliente)->get(route('pdf.editor'))->assertOk();
        $this->actingAs($encargado)->get(route('pdf.index'))->assertForbidden(); // se desmarcó negocios
    }

    public function test_menu_muestra_la_entrada_solo_a_quien_tiene_acceso(): void
    {
        $cliente = $this->usuario('cliente');
        $ids = fn (User $u) => collect(\App\Support\Menu::para($u))->pluck('id')->all();
        $this->assertContains('pdf', $ids($this->admin));
        $this->assertNotContains('pdf', $ids($cliente));
        Configuracion::actual()->update(['pdf_clientes' => true]);
        $this->assertContains('pdf', $ids($cliente));
    }

    public function test_todas_las_herramientas_tienen_pagina(): void
    {
        foreach (array_keys(\App\Support\HerramientasPdf::LISTA) as $clave) {
            $r = $this->actingAs($this->admin)->get(route('pdf.herramienta', $clave));
            if ($clave === 'editor') {
                $r->assertOk()->assertSee('Escribir y firmar'); // /herramientas-pdf/editor es el editor mismo
            } elseif (str_starts_with(\App\Support\HerramientasPdf::LISTA[$clave][7], 'editor:')) {
                $r->assertRedirect();
            } else {
                $r->assertOk()->assertSee(\App\Support\HerramientasPdf::LISTA[$clave][0]);
            }
        }
        $this->get(route('pdf.herramienta', 'no-existe'))->assertNotFound();
        $this->get(route('pdf.editor', ['modo' => 'firmar']))->assertOk()->assertSee('Su firma');
    }

    // ───────── trabajos ─────────

    public function test_rechaza_archivos_disfrazados(): void
    {
        $t = $this->actingAs($this->admin)->postJson(route('pdf.crear'))->assertOk()->json('trabajo');
        $this->postJson(route('pdf.subir', $t), ['archivo' => UploadedFile::fake()->createWithContent('virus.pdf', 'MZ ejecutable')])
            ->assertStatus(422)->assertJsonFragment(['message' => '«virus.pdf» no es un PDF, imagen o documento válido.']);
        $this->postJson(route('pdf.subir', $t), ['archivo' => UploadedFile::fake()->createWithContent('foto.jpg', 'no es imagen')])->assertStatus(422);
        $this->postJson(route('pdf.subir', $t), ['archivo' => UploadedFile::fake()->createWithContent('script.php', '<?php echo 1;')])->assertStatus(422);
        $this->postJson(route('pdf.subir', $t), ['archivo' => UploadedFile::fake()->createWithContent('carta.docx', "PK\x03\x04resto")])->assertOk()->assertJsonPath('archivo.familia', 'office');
        $this->assertCount(1, app(MotorPdf::class)->meta($t, $this->admin)['archivos']);
    }

    public function test_trabajo_ajeno_no_se_puede_ver_ni_usar(): void
    {
        $t = $this->actingAs($this->admin)->postJson(route('pdf.crear'))->json('trabajo');
        $otro = $this->usuario('admin');
        $this->actingAs($otro)->getJson(route('pdf.estado', $t))->assertNotFound();
        $this->postJson(route('pdf.subir', $t), ['archivo' => $this->pdfFalso()])->assertNotFound();
        $this->postJson(route('pdf.procesar', $t), ['herramienta' => 'unir', 'archivos' => ['x']])->assertNotFound();
        $this->get(route('pdf.descargar', [$t, 'abcdefghij', 'x.pdf']))->assertNotFound();
        $this->getJson(route('pdf.estado', 'no-es-uuid'))->assertNotFound();
    }

    public function test_descarga_no_permite_salir_de_la_carpeta(): void
    {
        $motor = app(MotorPdf::class);
        $t = $motor->crear($this->admin);
        File::put($motor->dir($t).'/meta-secreto.txt', 'secreto');
        $this->assertNull($motor->resultado($t, '../../..', 'meta.json'));
        $this->assertNull($motor->resultado($t, 'abcdefghij', '../meta.json'));
        $this->assertNull($motor->resultado($t, 'abcdefghij', '.htaccess'));
        $this->assertNull($motor->vista($t, '../meta.json'));
        $this->actingAs($this->admin)->get(url('herramientas-pdf/trabajos/'.$t.'/resultado/abcdefghij/..%2Fmeta.json'))->assertNotFound();
    }

    public function test_limpieza_borra_trabajos_viejos(): void
    {
        $motor = app(MotorPdf::class);
        $viejo = $motor->crear($this->admin);
        $nuevo = $motor->crear($this->admin);
        $meta = json_decode(File::get($motor->dir($viejo).'/meta.json'), true);
        $meta['creado'] = now()->subHours(5)->timestamp;
        File::put($motor->dir($viejo).'/meta.json', json_encode($meta));
        $this->artisan('pdf:limpiar')->assertSuccessful();
        $this->assertDirectoryDoesNotExist($motor->dir($viejo));
        $this->assertDirectoryExists($motor->dir($nuevo));
    }

    // ───────── con el motor instalado ─────────

    public function test_unir_de_punta_a_punta(): void
    {
        $this->motorInstalado();
        $t = $this->actingAs($this->admin)->postJson(route('pdf.crear'))->json('trabajo');
        $a = $this->postJson(route('pdf.subir', $t), ['archivo' => $this->pdfFalso('a.pdf', 2), 'vista' => 'primera'])->assertOk()->json('archivo');
        $this->assertSame(2, $a['paginas']['total']);
        $this->assertCount(1, $a['paginas']['lista']);
        $this->get($a['paginas']['lista'][0]['url'])->assertOk()->assertHeader('Content-Type', 'image/png');
        $b = $this->postJson(route('pdf.subir', $t), ['archivo' => $this->pdfFalso('b.pdf', 3)])->json('archivo');

        $this->postJson(route('pdf.procesar', $t), ['herramienta' => 'unir', 'archivos' => [$a['id']]])->assertStatus(422);
        $r = $this->postJson(route('pdf.procesar', $t), ['herramienta' => 'unir', 'archivos' => [$b['id'], $a['id']]])->assertOk()->assertJsonPath('paginas', 5);
        $this->assertSame('b-unido.pdf', $r->json('archivos.0.nombre'));
        $this->get($r->json('archivos.0.url'))->assertOk()->assertDownload('b-unido.pdf');
        $this->assertDatabaseHas('actividad', ['accion' => 'pdf.unir']);

        $seguir = $this->postJson($r->json('archivos.0.editar'))->assertOk()->json('url');
        $this->assertStringContainsString('editor?trabajo=', $seguir);
    }

    public function test_editor_organiza_y_coloca_firma_desde_recurso(): void
    {
        $this->motorInstalado();
        $t = $this->actingAs($this->admin)->postJson(route('pdf.crear'))->json('trabajo');
        $a = $this->postJson(route('pdf.subir', $t), ['archivo' => $this->pdfFalso('contrato.pdf', 3), 'vista' => 'todas'])->json('archivo');
        $this->assertCount(3, $a['paginas']['lista']);
        $png = 'data:image/png;base64,'.base64_encode(base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg=='));
        $r = $this->postJson(route('pdf.procesar', $t), [
            'herramienta' => 'editor', 'archivos' => [$a['id']],
            'paginas' => [['archivo' => 0, 'pagina' => 2, 'giro' => 90], ['archivo' => 0, 'pagina' => 0]],
            'elementos' => [
                ['pagina' => 0, 'tipo' => 'firma', 'recurso' => 'f1', 'x' => 0.5, 'y' => 0.8, 'w' => 0.3, 'h' => 0.1],
                ['pagina' => 1, 'tipo' => 'firma', 'recurso' => 'f1', 'x' => 0.5, 'y' => 0.8, 'w' => 0.3, 'h' => 0.1],
                ['pagina' => 1, 'tipo' => 'texto', 'texto' => 'Aprobado', 'x' => 0.1, 'y' => 0.1, 'w' => 0.4, 'h' => 0.05, 'tamano' => 16],
            ],
            'recursos' => ['f1' => $png],
        ])->assertOk()->assertJsonPath('paginas', 2);
        $this->assertSame('contrato-editado.pdf', $r->json('archivos.0.nombre'));
        $this->assertCount(1, File::files(app(MotorPdf::class)->dir($t).'/firmas')); // la firma se guardó una sola vez

        $this->postJson(route('pdf.procesar', $t), ['herramienta' => 'editor', 'archivos' => [$a['id']], 'paginas' => [['archivo' => 0, 'pagina' => 0]], 'recursos' => ['f' => 'data:image/svg+xml;base64,PHN2Zz4=']])->assertStatus(422);
        $this->postJson(route('pdf.procesar', $t), ['herramienta' => 'editor', 'archivos' => [$a['id']], 'paginas' => []])->assertStatus(422);
    }

    public function test_herramienta_no_acepta_archivos_de_otro_tipo(): void
    {
        $this->motorInstalado();
        $t = $this->actingAs($this->admin)->postJson(route('pdf.crear'))->json('trabajo');
        $doc = $this->postJson(route('pdf.subir', $t), ['archivo' => UploadedFile::fake()->createWithContent('nota.txt', 'hola')])->json('archivo');
        $this->postJson(route('pdf.procesar', $t), ['herramienta' => 'comprimir', 'archivos' => [$doc['id']]])
            ->assertStatus(422)->assertJsonFragment(['message' => '«nota.txt» no sirve para esta herramienta.']);
    }
}
