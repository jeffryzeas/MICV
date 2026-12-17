<?php

namespace Tests\Feature;

use App\Http\Middleware\AceptaTerminos;
use App\Http\Middleware\CorreoVerificado;
use App\Jobs\ConvertirVideoChat;
use App\Models\Cliente;
use App\Models\JzChat;
use App\Models\JzMensaje;
use App\Models\User;
use App\Services\ChatAdjunto;
use App\Services\ChatCifrado;
use App\Services\VideoHls;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\Process\Process;
use Tests\TestCase;

/** Videos largos por pedacitos (HLS, como Netflix) en el chat, y respuestas parciales cortas para los videos completos. */
class VideoHlsTest extends TestCase
{
    use RefreshDatabase;

    private array $tmp = [];

    protected function setUp(): void
    {
        parent::setUp();
        config(['app.key' => 'base64:'.base64_encode(str_repeat('x', 32)), 'chat.antivirus' => '/usr/bin/true']);
        $this->withoutMiddleware([CorreoVerificado::class, AceptaTerminos::class]);
        Storage::fake('local');
        if (!is_executable((string) config('driver.ffmpeg')) || !is_executable((string) config('driver.ffprobe'))) {
            $this->markTestSkipped('Requiere ffmpeg y ffprobe.');
        }
    }

    protected function tearDown(): void
    {
        foreach ($this->tmp as $f) {
            is_dir($f) ? File::deleteDirectory($f) : @unlink($f);
        }
        parent::tearDown();
    }

    /** Video de prueba chiquito pero largo (por defecto 70 s). */
    private function video(int $segundos = 70, array $extra = []): string
    {
        $f = sys_get_temp_dir().'/hls-'.Str::random(8).'.mp4';
        $this->tmp[] = $f;
        (new Process(array_merge([(string) config('driver.ffmpeg'), '-v', 'error', '-y', '-f', 'lavfi', '-i', "testsrc=size=160x120:rate=10:duration=$segundos",
            '-f', 'lavfi', '-i', "sine=frequency=500:duration=$segundos", '-c:v', 'libx264', '-preset', 'ultrafast', '-g', '20', '-pix_fmt', 'yuv420p',
            '-c:a', 'aac', '-b:a', '32k', '-shortest'], $extra, [$f]), null, null, null, 120))->mustRun();

        return $f;
    }

    private function chat(): array
    {
        $a = User::create(['usuario' => 'ADM'.Str::random(4), 'name' => 'Admin', 'email' => Str::random(6).'@example.test', 'password' => 'ClaveLarga12345', 'rol' => 'admin', 'activo' => true]);
        $b = User::create(['usuario' => 'CLI'.Str::random(4), 'name' => 'Cliente', 'email' => Str::random(6).'@example.test', 'password' => 'ClaveLarga12345', 'rol' => 'cliente', 'activo' => true]);
        Cliente::create(['primer_nombre' => 'Ana', 'primer_apellido' => 'Prueba', 'user_id' => $b->id, 'activo' => true]);
        $ids = [$a->id, $b->id];
        sort($ids);

        return [$a, $b, JzChat::create(['uno_id' => $ids[0], 'dos_id' => $ids[1]])];
    }

    public function test_partir_un_video_en_pedacitos_de_seis_segundos(): void
    {
        $dir = sys_get_temp_dir().'/hls-dir-'.Str::random(6);
        $this->tmp[] = $dir;
        $segs = VideoHls::generar($this->video(), $dir, true, 120);
        $this->assertGreaterThanOrEqual(11, count($segs));
        $this->assertEqualsWithDelta(70, array_sum(array_column($segs, 0)), 1.5);
        $this->assertSame("\x47", file_get_contents($dir.'/'.$segs[0][1], false, null, 0, 1)); // MPEG-TS
        $lista = VideoHls::lista(array_column($segs, 0), fn ($n) => '/p/'.$n);
        $this->assertStringStartsWith("#EXTM3U\n", $lista);
        $this->assertStringContainsString("#EXT-X-PLAYLIST-TYPE:VOD", $lista);
        $this->assertStringContainsString("\n/p/0\n", $lista);
        $this->assertStringEndsWith("#EXT-X-ENDLIST\n", $lista);

        // Copiar solo si es H.264 4:2:0 sin girar; un video girado se recodifica.
        $this->assertTrue(VideoHls::copiable(['codec_name' => 'h264', 'pix_fmt' => 'yuv420p'], ['codec_name' => 'aac']));
        $this->assertFalse(VideoHls::copiable(['codec_name' => 'h264', 'pix_fmt' => 'yuv420p', 'side_data_list' => [['rotation' => -90]]], null));
        $this->assertFalse(VideoHls::copiable(['codec_name' => 'hevc', 'pix_fmt' => 'yuv420p'], null));
    }

    public function test_video_largo_del_chat_se_ve_por_pedacitos_cifrados(): void
    {
        [$admin, $cl, $chat] = $this->chat();
        $video = $this->video();
        $this->actingAs($cl)->post(route('chat.enviar', $chat), ['clave' => (string) Str::uuid(), 'archivo' => new \Illuminate\Http\UploadedFile($video, 'paseo.mp4', 'video/mp4', null, true)], ['Accept' => 'application/json'])->assertCreated();
        $m = JzMensaje::firstOrFail();
        // La cola en pruebas es inmediata: ya quedó partido.
        $this->assertArrayNotHasKey('hls_pendiente', $m->meta);
        $hls = $m->meta['hls'];
        $this->assertGreaterThanOrEqual(11, count($hls['seg']));
        $this->assertTrue(Storage::disk('local')->exists($hls['archivo']));
        // En disco los pedacitos están cifrados (no empiezan con el byte de MPEG-TS) y la llave no queda a la vista.
        $this->assertNotSame("\x47", Storage::disk('local')->get($hls['archivo'])[0] ?? '');
        $this->assertStringNotContainsString('"k"', $hls['llave']);

        $url = collect($this->actingAs($admin)->getJson(route('chat.historial', $chat))->assertOk()->json('mensajes'))->firstWhere('id', $m->id)['hls'] ?? null;
        $this->assertSame(route('chat.archivo', [$m, 'hls' => 'lista']), $url);

        $lista = $this->actingAs($admin)->get($url)->assertOk()->assertHeader('Content-Type', 'application/vnd.apple.mpegurl')->getContent();
        $this->assertStringContainsString(route('chat.archivo', [$m, 'hls' => 0]), $lista);
        $r = $this->actingAs($admin)->get(route('chat.archivo', [$m, 'hls' => 1]))->assertOk()->assertHeader('Content-Type', 'video/mp2t');
        $cuerpo = $r->streamedContent();
        $this->assertSame((int) $hls['seg'][1][2], strlen($cuerpo));
        $this->assertSame("\x47", $cuerpo[0]);
        $this->actingAs($admin)->get(route('chat.archivo', [$m, 'hls' => 999]))->assertNotFound();
        $this->actingAs($admin)->get(route('chat.archivo', [$m, 'hls' => '../x']))->assertNotFound();

        // Al eliminarlo para todos, también se borran los pedacitos.
        $pack = $hls['archivo'];
        $this->actingAs($cl)->deleteJson(route('chat.mensaje.eliminar', $m), ['para' => 'todos'])->assertOk();
        $this->assertFalse(Storage::disk('local')->exists($pack));
    }

    public function test_video_corto_no_se_parte_y_el_completo_se_entrega_por_partes_de_8mb(): void
    {
        [$admin, $cl, $chat] = $this->chat();
        $this->actingAs($cl)->post(route('chat.enviar', $chat), ['clave' => (string) Str::uuid(), 'archivo' => new \Illuminate\Http\UploadedFile($this->video(5), 'corto.mp4', 'video/mp4', null, true)], ['Accept' => 'application/json'])->assertCreated();
        $m = JzMensaje::firstOrFail();
        $this->assertArrayNotHasKey('hls', $m->meta);
        $this->assertArrayNotHasKey('hls_pendiente', $m->meta);

        // Un archivo grande (10 MB): «desde 0 hasta el final» se responde con 8 MB y el navegador pide el resto.
        $plano = sys_get_temp_dir().'/hls-grande-'.Str::random(6);
        $this->tmp[] = $plano;
        file_put_contents($plano, random_bytes(10 * 1024 * 1024));
        $llave = ChatCifrado::cifrar($plano, ChatAdjunto::ruta($m->archivo));
        $m->update(['llave' => $llave, 'bytes' => 10 * 1024 * 1024]);
        $r = $this->actingAs($admin)->get(route('chat.archivo', $m), ['Range' => 'bytes=0-'])->assertStatus(206);
        $this->assertSame((string) ChatCifrado::PARTE_MEDIO, $r->headers->get('Content-Length'));
        $this->assertSame('bytes 0-'.(ChatCifrado::PARTE_MEDIO - 1).'/'.(10 * 1024 * 1024), $r->headers->get('Content-Range'));
        $this->assertSame(substr(file_get_contents($plano), 0, 4096), substr($r->streamedContent(), 0, 4096));
        $r = $this->actingAs($admin)->get(route('chat.archivo', $m), ['Range' => 'bytes='.ChatCifrado::PARTE_MEDIO.'-'])->assertStatus(206);
        $this->assertSame('bytes '.ChatCifrado::PARTE_MEDIO.'-'.(10 * 1024 * 1024 - 1).'/'.(10 * 1024 * 1024), $r->headers->get('Content-Range'));
    }

    public function test_si_partir_falla_se_sigue_viendo_completo(): void
    {
        [, $cl, $chat] = $this->chat();
        $this->actingAs($cl)->post(route('chat.enviar', $chat), ['clave' => (string) Str::uuid(), 'archivo' => new \Illuminate\Http\UploadedFile($this->video(5), 'corto.mp4', 'video/mp4', null, true)], ['Accept' => 'application/json'])->assertCreated();
        $m = JzMensaje::firstOrFail();
        $m->update(['meta' => $m->meta + ['hls_pendiente' => true]]);
        config(['driver.ffmpeg' => '/usr/bin/false']);
        (new ConvertirVideoChat($m->id))->handle();
        $m->refresh();
        $this->assertArrayNotHasKey('hls_pendiente', $m->meta);
        $this->assertArrayNotHasKey('hls', $m->meta);
        $this->assertArrayNotHasKey('error_video', $m->meta);
    }
}
