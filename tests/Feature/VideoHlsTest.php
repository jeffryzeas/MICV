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

    public function test_partir_en_varias_calidades_para_internet_lento(): void
    {
        $dir = sys_get_temp_dir().'/hls-dir-'.Str::random(6);
        $this->tmp[] = $dir;
        $video = $this->video(30, ['-s', '960x540']);
        $vars = VideoHls::generar($video, $dir, ChatAdjunto::probar($video), 300);
        // 540p de origen: 240p, 360p y 480p (nunca más grande que el original).
        $this->assertSame([240, 360, 480], array_map(fn ($v) => min($v['ancho'], $v['alto']), $vars));
        $this->assertSame([426, 240], [$vars[0]['ancho'], $vars[0]['alto']]);
        $this->assertLessThan($vars[2]['banda'], $vars[0]['banda']);
        foreach ($vars as $k => $v) {
            $this->assertGreaterThanOrEqual(5, count($v['seg']));
            $this->assertEqualsWithDelta(30, array_sum(array_column($v['seg'], 0)), 1.5);
            $this->assertSame("\x47", file_get_contents($dir.'/v'.$k.'/'.$v['seg'][0][1], false, null, 0, 1)); // MPEG-TS
        }
        $master = VideoHls::maestra($vars, fn ($k) => '/l/'.$k);
        $this->assertStringStartsWith("#EXTM3U\n", $master);
        $this->assertSame(3, substr_count($master, '#EXT-X-STREAM-INF:'));
        $this->assertStringContainsString('RESOLUTION=426x240,CODECS="avc1.4d4028,mp4a.40.2"', $master);
        $this->assertLessThan(strpos($master, '/l/2'), strpos($master, '/l/0')); // la más liviana primero
        $lista = VideoHls::lista(array_column($vars[0]['seg'], 0), fn ($n) => '/p/'.$n);
        $this->assertStringContainsString("#EXT-X-PLAYLIST-TYPE:VOD", $lista);
        $this->assertStringEndsWith("#EXT-X-ENDLIST\n", $lista);

        // Video vertical del celular: la calidad se mide por el lado corto.
        $this->assertSame([240, 360, 480, 720], VideoHls::escalera(1080));
        $this->assertSame([158], VideoHls::escalera(159));
        $this->assertFalse(VideoHls::copiable(['codec_name' => 'h264', 'pix_fmt' => 'yuv420p', 'side_data_list' => [['rotation' => -90]]], null));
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
        $this->assertCount(1, $hls['var']); // 160x120: una sola calidad, del tamaño original
        $this->assertGreaterThanOrEqual(11, count($hls['var'][0]['seg']));
        $this->assertTrue(Storage::disk('local')->exists($hls['archivo']));
        // En disco los pedacitos están cifrados (no empiezan con el byte de MPEG-TS) y la llave no queda a la vista.
        $this->assertNotSame("\x47", Storage::disk('local')->get($hls['archivo'])[0] ?? '');
        $this->assertStringNotContainsString('"k"', $hls['llave']);

        $url = collect($this->actingAs($admin)->getJson(route('chat.historial', $chat))->assertOk()->json('mensajes'))->firstWhere('id', $m->id)['hls'] ?? null;
        $this->assertSame(route('chat.archivo', [$m, 'hls' => 'lista']), $url);

        $master = $this->actingAs($admin)->get($url)->assertOk()->assertHeader('Content-Type', 'application/vnd.apple.mpegurl')->getContent();
        $this->assertStringContainsString(route('chat.archivo', [$m, 'hls' => 'l0']), $master);
        $lista = $this->actingAs($admin)->get(route('chat.archivo', [$m, 'hls' => 'l0']))->assertOk()->getContent();
        $this->assertStringContainsString(route('chat.archivo', [$m, 'hls' => '0-1']), $lista);
        $r = $this->actingAs($admin)->get(route('chat.archivo', [$m, 'hls' => '0-1']))->assertOk()->assertHeader('Content-Type', 'video/mp2t');
        $cuerpo = $r->streamedContent();
        $this->assertSame((int) $hls['var'][0]['seg'][1][2], strlen($cuerpo));
        $this->assertSame("\x47", $cuerpo[0]);
        $this->actingAs($admin)->get(route('chat.archivo', [$m, 'hls' => '0-999']))->assertNotFound();
        $this->actingAs($admin)->get(route('chat.archivo', [$m, 'hls' => 'l7']))->assertNotFound();
        $this->actingAs($admin)->get(route('chat.archivo', [$m, 'hls' => '../x']))->assertNotFound();

        // Al eliminarlo para todos, también se borran los pedacitos.
        $pack = $hls['archivo'];
        $this->actingAs($cl)->deleteJson(route('chat.mensaje.eliminar', $m), ['para' => 'todos'])->assertOk();
        $this->assertFalse(Storage::disk('local')->exists($pack));
    }

    public function test_video_muy_corto_no_se_parte_y_el_completo_se_entrega_por_partes_de_8mb(): void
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

    public function test_video_danado_de_paginas_de_novelas_se_repara_y_se_parte(): void
    {
        // El MP4 dice que cada cuadro empieza con un largo de 2 bytes pero usa 4: ffmpeg y el navegador dicen
        // «Invalid NAL unit size» y no lo pueden ver. Python averigua el formato real y se parte el video reparado.
        $video = $this->video(30);
        $b = file_get_contents($video);
        $p = strpos($b, 'avcC') + 8;
        $b[$p] = chr((ord($b[$p]) & 0xFC) | 1);
        file_put_contents($video, $b);
        $error = (new Process([(string) config('driver.ffmpeg'), '-v', 'error', '-nostdin', '-i', $video, '-f', 'null', '-']));
        $error->run();
        $this->assertStringContainsString('Invalid NAL unit size', $error->getErrorOutput());

        $dir = sys_get_temp_dir().'/hls-danado-'.Str::random(6);
        $this->tmp[] = $dir;
        $vars = VideoHls::generar($video, $dir, ChatAdjunto::probar($video), 300);
        $this->assertCount(1, $vars);
        $this->assertEqualsWithDelta(30, array_sum(array_column($vars[0]['seg'], 0)), 1.5);
        $this->assertFileDoesNotExist($dir.'-sano.mp4');
    }

    public function test_video_con_indice_corrido_se_repara_imagen_y_audio(): void
    {
        // Se meten bytes al inicio sin corregir el índice: imagen y audio salen rotos («Invalid NAL unit size»,
        // «channel element is not allocated», «Reserved bit set»), como los videos bajados de páginas de novelas.
        $video = $this->video(30);
        $b = file_get_contents($video);
        $ftyp = unpack('N', substr($b, 0, 4))[1];
        file_put_contents($video, substr($b, 0, $ftyp).pack('N', 1234).'free'.str_repeat("\0", 1226).substr($b, $ftyp));

        $dir = sys_get_temp_dir().'/hls-corrido-'.Str::random(6);
        $this->tmp[] = $dir;
        $vars = VideoHls::generar($video, $dir, ChatAdjunto::probar($video), 300);
        $this->assertEqualsWithDelta(30, array_sum(array_column($vars[0]['seg'], 0)), 1.5);
        $p = new Process([(string) config('driver.ffmpeg'), '-v', 'error', '-nostdin', '-i', $dir.'/v0/index.m3u8', '-f', 'null', '-']);
        $p->run();
        $this->assertSame('', trim($p->getErrorOutput())); // imagen y sonido sanos
        $this->assertSame(['video', 'audio'], array_column(ChatAdjunto::probar($dir.'/v0/'.$vars[0]['seg'][0][1])['streams'], 'codec_type'));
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
