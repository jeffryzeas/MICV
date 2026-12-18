<?php

namespace Tests\Feature;

use App\Http\Middleware\AceptaTerminos;
use App\Http\Middleware\CorreoVerificado;
use App\Jobs\ProcesarVistaDriver;
use App\Models\Cyber;
use App\Models\Driver\Enlace;
use App\Models\Driver\Item;
use App\Models\Driver\Permiso;
use App\Models\JzMensaje;
use App\Models\User;
use App\Services\Driver\Almacen;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Tests\TestCase;
use ZipArchive;

class DriverTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private string $almacen;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware([CorreoVerificado::class, AceptaTerminos::class]);
        $this->almacen = sys_get_temp_dir().'/micv-driver-test-'.Str::random(8);
        File::ensureDirectoryExists($this->almacen.'/app/private', 0700);
        $this->app->useStoragePath($this->almacen);
        Queue::fake();
        $this->admin = $this->usuario('admin');
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->almacen);
        parent::tearDown();
    }

    private function usuario(string $rol, ?Cyber $cy = null): User
    {
        $s = Str::random(8);

        return User::create(['usuario' => $s, 'email' => $s.'@example.test', 'name' => 'Persona '.$s, 'password' => 'Prueba12345678', 'rol' => $rol, 'cyber_id' => $cy?->id, 'activo' => true]);
    }

    /** Sube un archivo por partes, como lo hace el navegador. */
    private function subir(User $u, string $nombre, string $contenido, ?string $carpeta = null, array $extra = [], int $trozo = 5): \Illuminate\Testing\TestResponse
    {
        $ini = $this->actingAs($u)->postJson(route('driver.subida'), ['nombre' => $nombre, 'tamano' => strlen($contenido), 'carpeta' => $carpeta] + $extra);
        if ($ini->status() !== 200) {
            return $ini;
        }
        $id = $ini->json('subida');
        foreach (str_split($contenido, $trozo) ?: [''] as $k => $parte) {
            if ($parte === '') {
                break;
            }
            $this->postJson(route('driver.subida.trozo', $id), ['indice' => $k, 'trozo' => UploadedFile::fake()->createWithContent('trozo', $parte)])->assertOk();
        }

        return $this->postJson(route('driver.subida.terminar', $id));
    }

    private function carpeta(string $nombre, ?string $dentro = null): string
    {
        return $this->actingAs($this->admin)->postJson(route('driver.carpeta'), ['nombre' => $nombre, 'carpeta' => $dentro])->assertOk()->json('item.id');
    }

    private function item(string $uuid): Item
    {
        return Item::where('uuid', $uuid)->firstOrFail();
    }

    // ───────── subidas y versiones ─────────

    public function test_subida_por_partes_guarda_el_archivo_completo(): void
    {
        $contenido = str_repeat('Hola Driver ', 20);
        $r = $this->subir($this->admin, 'nota.txt', $contenido)->assertOk();
        $i = $this->item($r->json('item.id'));
        $this->assertSame('texto', $i->clase);
        $this->assertSame(strlen($contenido), $i->tamano);
        $this->assertSame($contenido, File::get(app(Almacen::class)->absoluta($i->version->ruta)));
        $this->assertSame(hash('sha256', $contenido), $i->version->hash);
        $this->assertStringEndsWith('.bin', $i->version->ruta); // nunca con extensión ejecutable
        Queue::assertPushedOn('driver', ProcesarVistaDriver::class);
        $this->assertDatabaseHas('driver_eventos', ['item_id' => $i->id, 'accion' => 'subir']);
    }

    public function test_partes_fuera_de_orden_o_incompletas_se_rechazan(): void
    {
        $id = $this->actingAs($this->admin)->postJson(route('driver.subida'), ['nombre' => 'a.txt', 'tamano' => 10])->json('subida');
        $this->postJson(route('driver.subida.trozo', $id), ['indice' => 1, 'trozo' => UploadedFile::fake()->createWithContent('t', '12345')])->assertStatus(409);
        $this->postJson(route('driver.subida.trozo', $id), ['indice' => 0, 'trozo' => UploadedFile::fake()->createWithContent('t', '12345')])->assertOk();
        $this->postJson(route('driver.subida.trozo', $id), ['indice' => 0, 'trozo' => UploadedFile::fake()->createWithContent('t', '12345')])->assertOk()->assertJsonPath('recibido', 5); // reintento: no duplica
        $this->postJson(route('driver.subida.terminar', $id))->assertStatus(422);
        $this->postJson(route('driver.subida.trozo', $id), ['indice' => 1, 'trozo' => UploadedFile::fake()->createWithContent('t', '123456')])->assertStatus(409); // se pasa del tamaño
        $otro = $this->usuario('admin');
        $this->actingAs($otro)->postJson(route('driver.subida.terminar', $id))->assertNotFound(); // subida ajena
    }

    public function test_nombre_repetido_pregunta_y_permite_version_o_copia(): void
    {
        $this->subir($this->admin, 'informe.txt', 'uno')->assertOk();
        $this->subir($this->admin, 'informe.txt', 'dos')->assertStatus(409)->assertJsonPath('existente', 'informe.txt');
        $v = $this->subir($this->admin, 'informe.txt', 'dos', null, ['conflicto' => 'version'])->assertOk();
        $i = $this->item($v->json('item.id'));
        $this->assertSame(2, $i->versiones()->count());
        $this->assertSame('dos', File::get(app(Almacen::class)->absoluta($i->version->ruta)));
        $c = $this->subir($this->admin, 'informe.txt', 'tres', null, ['conflicto' => 'copia'])->assertOk();
        $this->assertSame('informe (2).txt', $c->json('item.nombre'));

        $viejo = $i->versiones()->where('numero', 1)->first();
        $this->postJson(route('driver.version.restaurar', [$i->uuid, $viejo->id]))->assertOk();
        $this->assertSame('uno', File::get(app(Almacen::class)->absoluta($i->fresh()->version->ruta)));
        $this->assertSame(3, $i->versiones()->count());
    }

    public function test_subir_una_carpeta_completa_recrea_sus_carpetas(): void
    {
        $this->subir($this->admin, 'foto.txt', 'x', null, ['ruta' => 'Viaje/Día 1/foto.txt'])->assertOk();
        $this->subir($this->admin, 'otra.txt', 'y', null, ['ruta' => 'Viaje/Día 1/otra.txt'])->assertOk();
        $viaje = Item::where('nombre', 'Viaje')->whereNull('parent_id')->firstOrFail();
        $dia = Item::where('nombre', 'Día 1')->where('parent_id', $viaje->id)->firstOrFail();
        $this->assertSame(2, $dia->hijos()->count());
        $this->assertSame(1, Item::where('nombre', 'Viaje')->count());
    }

    // ───────── organizar ─────────

    public function test_mover_copiar_renombrar_y_papelera(): void
    {
        $a = $this->carpeta('A');
        $b = $this->carpeta('B', $a);
        $f = $this->subir($this->admin, 'doc.txt', 'contenido', $b)->json('item.id');

        $this->postJson(route('driver.mover'), ['items' => [$a], 'destino' => $b])->assertStatus(422); // carpeta dentro de sí misma
        $this->postJson(route('driver.mover'), ['items' => [$f], 'destino' => $a])->assertOk();
        $this->assertSame($this->item($a)->id, $this->item($f)->parent_id);

        $this->patchJson(route('driver.actualizar', $f), ['nombre' => 'informe'])->assertOk()->assertJsonPath('item.nombre', 'informe.txt'); // conserva la extensión
        $copia = $this->postJson(route('driver.copiar'), ['items' => [$a], 'destino' => null])->assertOk()->json('items.0.id');
        $this->assertSame(2, Item::where('parent_id', $this->item($copia)->id)->count()); // B + informe.txt

        $this->postJson(route('driver.papelera'), ['items' => [$a]])->assertOk();
        $this->getJson(route('driver.lista', ['vista' => 'unidad']))->assertJsonMissing(['id' => $a]);
        $this->getJson(route('driver.lista', ['vista' => 'papelera']))->assertJsonFragment(['id' => $a])->assertJsonMissing(['id' => $f]); // solo la raíz de lo eliminado
        $this->postJson(route('driver.restaurar'), ['items' => [$a]])->assertOk();
        $this->assertNull($this->item($f)->eliminado_en);

        $ruta = app(Almacen::class)->absoluta($this->item($f)->version->ruta);
        $this->postJson(route('driver.eliminar'), ['items' => [$a]])->assertStatus(422); // primero a la papelera
        $this->postJson(route('driver.papelera'), ['items' => [$a]]);
        $this->postJson(route('driver.eliminar'), ['items' => [$a]])->assertOk();
        $this->assertFileDoesNotExist($ruta);
        $this->assertNull(Item::where('uuid', $f)->first());
    }

    public function test_limpieza_borra_la_papelera_vieja(): void
    {
        $f = $this->subir($this->admin, 'viejo.txt', 'x')->json('item.id');
        $this->postJson(route('driver.papelera'), ['items' => [$f]]);
        Item::where('uuid', $f)->update(['eliminado_en' => now()->subDays(31)]);
        $this->artisan('driver:limpiar')->assertSuccessful();
        $this->assertNull(Item::where('uuid', $f)->first());
    }

    // ───────── compartir ─────────

    public function test_solo_el_admin_tiene_unidad_y_los_demas_ven_lo_compartido(): void
    {
        $cliente = $this->usuario('cliente');
        $this->actingAs($cliente)->get(route('driver.index'))->assertForbidden();
        $this->assertNotContains('driver', collect(\App\Support\Menu::para($cliente))->pluck('id')->all());

        $c = $this->carpeta('Contratos');
        $f = $this->subir($this->admin, 'contrato.txt', 'privado', $c)->json('item.id');
        $suelto = $this->subir($this->admin, 'secreto.txt', 'no compartido')->json('item.id');
        $this->postJson(route('driver.compartir', $c), ['personas' => [['tipo' => 'usuario', 'id' => $cliente->id]], 'rol' => 'ver', 'descargar' => true, 'avisar' => true])
            ->assertOk()->assertJsonPath('avisados', 1);
        $this->assertStringContainsString('Contratos', (string) JzMensaje::where('sistema', true)->latest('id')->first()?->texto); // aviso en la campanita

        $this->actingAs($cliente)->get(route('driver.index'))->assertOk();
        $this->assertContains('driver', collect(\App\Support\Menu::para($cliente))->pluck('id')->all());
        $this->getJson(route('driver.lista'))->assertOk()->assertJsonFragment(['id' => $c])->assertJsonMissing(['id' => $suelto]);
        $this->getJson(route('driver.lista', ['carpeta' => $c]))->assertOk()->assertJsonFragment(['id' => $f])->assertJsonPath('rol', 'ver');
        $this->get(route('driver.archivo', [$f, 'descargar']))->assertOk();
        $this->get(route('driver.archivo', [$suelto, 'descargar']))->assertNotFound();
        $this->getJson(route('driver.lista', ['vista' => 'unidad']))->assertForbidden();
        $this->patchJson(route('driver.actualizar', $f), ['nombre' => 'x'])->assertForbidden();
        $this->postJson(route('driver.subida'), ['nombre' => 'a.txt', 'tamano' => 1, 'carpeta' => $c])->assertForbidden();
        $this->postJson(route('driver.compartir', $c), ['personas' => [['tipo' => 'usuario', 'id' => $cliente->id]], 'rol' => 'editar'])->assertForbidden();
        $this->postJson(route('driver.enlace.crear', $f))->assertForbidden();
    }

    public function test_permiso_de_edicion_negocio_y_vencimiento(): void
    {
        $cy = Cyber::create(['codigo' => 'SUC1', 'nombre' => 'Sucursal Centro', 'activo' => true]);
        $cajero = $this->usuario('cyber', $cy);
        $c = $this->carpeta('Facturas');
        $this->postJson(route('driver.compartir', $c), ['personas' => [['tipo' => 'negocio', 'id' => $cy->id]], 'rol' => 'editar', 'avisar' => false])->assertOk();

        $this->subir($cajero, 'factura.txt', 'abc', $c)->assertOk();
        $this->subir($cajero, 'raiz.txt', 'abc')->assertForbidden(); // fuera de lo compartido no
        $this->actingAs($cajero)->postJson(route('driver.carpeta'), ['nombre' => 'Enero', 'carpeta' => $c])->assertOk();

        $sinDescarga = $this->subir($this->admin, 'ver.txt', 'solo ver', $c)->json('item.id');
        Permiso::where('cyber_id', $cy->id)->update(['descargar' => false]);
        $this->actingAs($cajero)->get(route('driver.archivo', [$sinDescarga, 'descargar']))->assertForbidden();

        Permiso::where('cyber_id', $cy->id)->update(['vence_en' => now()->subMinute()]);
        $this->actingAs($cajero)->getJson(route('driver.lista', ['carpeta' => $c]))->assertForbidden(); // sin acceso al Driver
    }

    // ───────── enlaces públicos ─────────

    public function test_enlace_publico_de_carpeta_con_clave_y_limites(): void
    {
        $c = $this->carpeta('Para el contador');
        $dentro = $this->subir($this->admin, 'balance.txt', 'saldo', $c)->json('item.id');
        $fuera = $this->subir($this->admin, 'personal.txt', 'privado')->json('item.id');
        $e = $this->postJson(route('driver.enlace.crear', $c), ['clave' => 'secreta1', 'max_descargas' => 2, 'descargar' => true])->assertOk()->json('enlace');
        $this->assertSame(0, $e['visitas']);
        $token = basename($e['url']);
        auth()->logout();

        $this->get('/d/'.$token)->assertOk()->assertSee('Este enlace tiene contraseña');
        $this->get(route('driver.publico.archivo', [$token, $dentro, 'descargar']))->assertForbidden();
        $this->post(route('driver.publico.clave', $token), ['clave' => 'mala'])->assertStatus(422);
        $this->post(route('driver.publico.clave', $token), ['clave' => 'secreta1'])->assertRedirect('/d/'.$token);
        $this->get('/d/'.$token)->assertOk()->assertSee('Para el contador');
        $this->getJson(route('driver.publico.lista', $token))->assertOk()->assertJsonFragment(['nombre' => 'balance.txt']);
        $this->get(route('driver.publico.archivo', [$token, $fuera, 'descargar']))->assertNotFound(); // fuera de la carpeta compartida
        $this->get(route('driver.publico.archivo', [$token, $dentro, 'descargar']))->assertOk();
        $this->get(route('driver.publico.zip', $token))->assertOk()->assertHeader('content-type', 'application/zip');
        $this->get(route('driver.publico.archivo', [$token, $dentro, 'descargar']))->assertStatus(410); // máximo de descargas
        $enlace = Enlace::where('token', $token)->first();
        $this->assertSame(2, $enlace->descargas);
        $this->assertSame(1, $enlace->visitas);
        $this->assertDatabaseHas('driver_eventos', ['enlace_id' => $enlace->id, 'accion' => 'enlace_descarga']);

        $enlace->update(['vence_en' => now()->subDay()]);
        $this->get('/d/'.$token)->assertStatus(410)->assertSee('venció');
        $enlace->update(['vence_en' => null, 'activo' => false]);
        $this->get('/d/'.$token)->assertStatus(410)->assertSee('desactivado');
        $this->get('/d/'.Str::random(32))->assertNotFound();
    }

    public function test_enlace_sin_descarga_permite_ver_imagenes_pero_no_bajar(): void
    {
        $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg==');
        $f = $this->subir($this->admin, 'logo.png', $png, null, [], 1000)->json('item.id');
        $token = basename($this->postJson(route('driver.enlace.crear', $f), ['descargar' => false])->json('enlace.url'));
        auth()->logout();
        $this->get(route('driver.publico.archivo', [$token, $f, 'ver']))->assertOk()->assertHeader('content-type', 'image/png');
        $this->get(route('driver.publico.archivo', [$token, $f, 'descargar']))->assertForbidden();
    }

    // ───────── entrega segura ─────────

    public function test_html_y_svg_nunca_se_ejecutan_en_el_navegador(): void
    {
        $html = $this->subir($this->admin, 'pagina.html', '<script>alert(1)</script>')->json('item.id');
        $this->get(route('driver.archivo', [$html, 'ver']))->assertOk()->assertHeader('content-type', 'text/plain; charset=utf-8')->assertHeader('x-content-type-options', 'nosniff');
        $svg = $this->subir($this->admin, 'dibujo.svg', '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>', null, [], 200)->json('item.id');
        $r = $this->get(route('driver.archivo', [$svg, 'ver']))->assertOk();
        $this->assertStringContainsString('sandbox', $r->headers->get('content-security-policy'));
        $exe = $this->subir($this->admin, 'programa.exe', "MZ\x90\x00\x03\x00\x00\x00\x04\x00")->json('item.id');
        $r = $this->get(route('driver.archivo', [$exe, 'ver']));
        $this->assertStringContainsString('attachment', (string) $r->headers->get('content-disposition')); // binario: se descarga, nunca se abre
    }

    public function test_descarga_con_saltos_para_video(): void
    {
        $f = $this->subir($this->admin, 'nota.txt', str_repeat('0123456789', 10), null, [], 100)->json('item.id');
        $this->get(route('driver.archivo', [$f, 'ver']), ['Range' => 'bytes=10-19'])->assertStatus(206)->assertHeader('content-range', 'bytes 10-19/100');
    }

    public function test_zip_conserva_las_carpetas(): void
    {
        $c = $this->carpeta('Proyecto');
        $sub = $this->carpeta('Planos', $c);
        $this->subir($this->admin, 'a.txt', 'A', $c);
        $this->subir($this->admin, 'b.txt', 'B', $sub);
        $r = $this->post(route('driver.zip'), ['items' => [$c]])->assertOk();
        $ruta = $r->baseResponse->getFile()->getPathname();
        $z = new ZipArchive();
        $this->assertTrue($z->open($ruta));
        $nombres = [];
        for ($k = 0; $k < $z->numFiles; $k++) {
            $nombres[] = $z->getNameIndex($k);
        }
        $this->assertContains('Proyecto/a.txt', $nombres);
        $this->assertContains('Proyecto/Planos/b.txt', $nombres);
    }

    // ───────── vistas previas (si el motor está instalado) ─────────

    public function test_vista_previa_de_imagen(): void
    {
        if (!is_executable((string) config('driver.python'))) {
            $this->markTestSkipped('Motor de vistas no instalado.');
        }
        $im = imagecreatetruecolor(1200, 800);
        ob_start();
        imagepng($im);
        $png = ob_get_clean();
        $f = $this->subir($this->admin, 'foto.png', $png, null, [], 1024 * 1024)->json('item.id');
        app(\App\Services\Driver\Vistas::class)->procesar($this->item($f));
        $i = $this->item($f);
        $this->assertSame('lista', $i->vista_estado);
        $this->assertSame(1200, $i->meta('ancho'));
        $this->get(route('driver.archivo', [$f, 'mini']))->assertOk()->assertHeader('content-type', 'image/webp');
    }

    public function test_video_largo_del_driver_se_ve_por_pedacitos_y_el_completo_por_partes(): void
    {
        if (!is_executable((string) config('driver.ffmpeg')) || !is_executable((string) config('driver.ffprobe'))) {
            $this->markTestSkipped('Requiere ffmpeg y ffprobe.');
        }
        $tmp = sys_get_temp_dir().'/drv-hls-'.Str::random(6).'.mp4';
        (new \Symfony\Component\Process\Process([(string) config('driver.ffmpeg'), '-v', 'error', '-y', '-f', 'lavfi', '-i', 'testsrc=size=160x120:rate=10:duration=65',
            '-f', 'lavfi', '-i', 'sine=frequency=500:duration=65', '-c:v', 'libx264', '-preset', 'ultrafast', '-g', '20', '-pix_fmt', 'yuv420p', '-c:a', 'aac', '-b:a', '32k', '-shortest', $tmp], null, null, null, 120))->mustRun();
        $id = $this->subir($this->admin, 'clase.mp4', file_get_contents($tmp), null, [], 4 * 1024 * 1024)->assertOk()->json('item.id');
        @unlink($tmp);
        (new ProcesarVistaDriver($this->item($id)->id))->handle(app(\App\Services\Driver\Vistas::class));
        $i = $this->item($id);
        $this->assertSame('lista', $i->vista_estado);
        $this->assertSame(1, (int) $i->meta('hls')); // 160x120: una calidad
        $this->assertSame([120], $i->meta('calidades'));

        $hls = $this->actingAs($this->admin)->getJson(route('driver.detalle', $id))->assertOk()->json('item.hls');
        $this->assertNotNull($hls);
        $master = $this->actingAs($this->admin)->get($hls)->assertOk()->assertHeader('Content-Type', 'application/vnd.apple.mpegurl')->getContent();
        $this->assertStringContainsString('#EXT-X-STREAM-INF:', $master);
        preg_match('/^(http\S+)$/m', $master, $l);
        $lista = $this->actingAs($this->admin)->get($l[1])->assertOk()->getContent();
        preg_match_all('/^(http\S+)$/m', $lista, $m);
        $this->assertGreaterThanOrEqual(10, count($m[1]));
        $seg = $this->actingAs($this->admin)->get($m[1][2])->assertOk()->assertHeader('Content-Type', 'video/mp2t');
        $this->assertSame("\x47", substr((string) $seg->getFile()->getContent(), 0, 1));
        $this->actingAs($this->admin)->get(route('driver.archivo', ['item' => $id, 'accion' => 'hls', 'n' => '0-99999']))->assertNotFound();

        // Un pedido «desde aquí hasta el final» se responde por partes (máximo 8 MB).
        $r = $this->actingAs($this->admin)->get(route('driver.archivo', ['item' => $id, 'accion' => 'medio']), ['Range' => 'bytes=100-']);
        $r->assertStatus(206);
        $this->assertStringStartsWith('bytes 100-', $r->headers->get('Content-Range'));
        $this->assertLessThanOrEqual(\App\Services\ChatCifrado::PARTE_MEDIO, (int) $r->headers->get('Content-Length'));
    }
}
