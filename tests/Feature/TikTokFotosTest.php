<?php

namespace Tests\Feature;

use App\Jobs\GuardarTikTokAvatar;
use App\Models\TikTokAdjunto;
use App\Models\TikTokComentario;
use App\Models\TikTokCuenta;
use App\Models\TikTokLive;
use App\Services\TikTokConsulta;
use App\Services\TikTokFotos;
use App\Services\TikTokRegistro;
use App\Services\TikTokVideo;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

/** Una sola foto por usuario: no se acumulan copias aunque TikTok cambie la dirección firmada. */
class TikTokFotosTest extends TestCase
{
    use RefreshDatabase;

    private const PNG = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+aR1sAAAAASUVORK5CYII=';

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        Queue::fake([GuardarTikTokAvatar::class]);
        $this->app->instance(TikTokVideo::class, new class extends TikTokVideo {
            protected function resolver(string $host): array
            {
                return [['ip' => '8.8.8.8']];
            }
        });
        Http::preventStrayRequests();
    }

    private function foto(string $imagen, string $firma, int $lado = 100): string
    {
        return "https://p16-common-sign.tiktokcdn.com/tos-alisg-avt-0068/{$imagen}~tplv-tiktokx-cropcenter:{$lado}:{$lado}.webp?x-expires=1&x-signature={$firma}";
    }

    private function comentar(TikTokCuenta $c, string $sala, string $id, string $avatar, string $uid = '7390075777344209925'): void
    {
        app(TikTokRegistro::class)->registrar($c, [
            ['v' => 1, 'tipo' => 'inicio', 'capturado_ms' => TikTokConsulta::ahora(), 'sala' => $sala, 'titulo' => 'LIVE'],
            ['v' => 1, 'tipo' => 'comentario', 'capturado_ms' => TikTokConsulta::ahora(), 'sala' => $sala, 'id' => $id, 'autor' => 'yaneysitacruz',
                'nombre' => 'Yaneysita', 'texto' => 'hola ' . $id, 'ocurrido_ms' => TikTokConsulta::ahora(),
                'publico' => ['id_usuario' => $uid, 'usuario' => 'yaneysitacruz', 'avatar' => $avatar, 'id_evento_fuente' => 'tiktok']],
        ]);
    }

    private function cuenta(): TikTokCuenta
    {
        return TikTokCuenta::create(['usuario' => 'demo_' . Str::lower(Str::random(6)), 'monitorear' => true, 'estado' => 'pendiente']);
    }

    private function descargar(string $id): void
    {
        Http::fake(['*' => Http::response(base64_decode(self::PNG), 200, ['Content-Type' => 'image/png'])]);
        (new GuardarTikTokAvatar($id))->handle(app(TikTokVideo::class));
    }

    public function test_la_huella_ignora_firma_servidor_y_tamano(): void
    {
        $a = TikTokFotos::imagenClave($this->foto('1fe33779d2ea', 'AAA', 100));
        $b = TikTokFotos::imagenClave(str_replace('p16-', 'p19-', $this->foto('1fe33779d2ea', 'ZZZ', 1080)));
        $this->assertSame($a, $b);
        $this->assertNotSame($a, TikTokFotos::imagenClave($this->foto('99aa00bbccdd', 'AAA')));
        $this->assertSame(TikTokFotos::SIN_FOTO, TikTokFotos::imagenClave('https://p16-sign-va.tiktokcdn.com/musically-maliva-obj/1594805258216454~c5_100x100.jpeg'));
    }

    public function test_mismo_usuario_en_varios_lives_con_firmas_distintas_tiene_una_sola_foto(): void
    {
        $c = $this->cuenta();
        $this->comentar($c, '7300000000000000001', '1', $this->foto('1fe33779d2ea', 'AAA'));
        $this->comentar($c, '7300000000000000002', '2', $this->foto('1fe33779d2ea', 'BBB'));
        $this->comentar($c, '7300000000000000003', '3', $this->foto('1fe33779d2ea', 'CCC', 720));

        $this->assertSame(1, TikTokAdjunto::count());
        $this->assertSame(1, TikTokComentario::distinct()->count('avatar_id'));
        Queue::assertPushed(GuardarTikTokAvatar::class, 1);
    }

    public function test_si_cambia_la_foto_se_reemplaza_sin_acumular(): void
    {
        $c = $this->cuenta();
        $this->comentar($c, '7300000000000000001', '1', $this->foto('1fe33779d2ea', 'AAA'));
        $a = TikTokAdjunto::sole();
        $this->descargar($a->id);
        $this->assertSame('listo', $a->fresh()->estado);

        $this->comentar($c, '7300000000000000002', '2', $this->foto('nuevafoto123', 'BBB'));
        $a->refresh();
        $this->assertSame(1, TikTokAdjunto::count());
        $this->assertTrue($a->actualizar);
        $this->assertSame('listo', $a->estado, 'Mientras llega la nueva, se sigue mostrando la anterior.');
        Queue::assertPushed(GuardarTikTokAvatar::class, 2);

        $this->descargar($a->id);
        $a->refresh();
        $this->assertFalse($a->actualizar);
        $this->assertSame(TikTokFotos::imagenClave($this->foto('nuevafoto123', 'x')), $a->imagen_clave);
        $this->assertCount(2, Storage::disk('local')->files('tiktok/avatares/' . $a->id), 'Solo original y vista.');
        $this->assertCount(1, Storage::disk('local')->directories('tiktok/avatares'));
        $this->assertSame(2, TikTokComentario::where('avatar_id', $a->id)->count());
    }

    public function test_si_quita_la_foto_se_borra_la_guardada(): void
    {
        $c = $this->cuenta();
        $this->comentar($c, '7300000000000000001', '1', $this->foto('1fe33779d2ea', 'AAA'));
        $a = TikTokAdjunto::sole();
        $this->descargar($a->id);
        Storage::disk('local')->assertExists($a->fresh()->archivo);

        $this->comentar($c, '7300000000000000002', '2', 'https://p16-sign-va.tiktokcdn.com/musically-maliva-obj/1594805258216454~c5_100x100.jpeg?x=1');
        $a->refresh();
        $this->assertSame(TikTokFotos::SIN_FOTO, $a->estado);
        $this->assertNull($a->archivo);
        $this->assertFalse(Storage::disk('local')->exists('tiktok/avatares/' . $a->id));
        $this->assertNull(TikTokComentario::where('texto', 'hola 2')->value('avatar_id'));
    }

    public function test_si_falla_el_reemplazo_se_conserva_la_foto_anterior(): void
    {
        $c = $this->cuenta();
        $this->comentar($c, '7300000000000000001', '1', $this->foto('1fe33779d2ea', 'AAA'));
        $a = TikTokAdjunto::sole();
        $this->descargar($a->id);
        $archivo = $a->fresh()->archivo;

        $this->comentar($c, '7300000000000000002', '2', $this->foto('nuevafoto123', 'BBB'));
        Http::fake(['*' => Http::response('', 500)]);
        (new GuardarTikTokAvatar($a->id))->handle(app(TikTokVideo::class));

        $a->refresh();
        $this->assertSame('listo', $a->estado);
        $this->assertNotNull($a->error);
        Storage::disk('local')->assertExists($archivo);
    }

    public function test_usuarios_distintos_tienen_fotos_distintas(): void
    {
        $c = $this->cuenta();
        $this->comentar($c, '7300000000000000001', '1', $this->foto('aaaa1111', 'AAA'), '111');
        $this->comentar($c, '7300000000000000001', '2', $this->foto('bbbb2222', 'BBB'), '222');
        $this->assertSame(2, TikTokAdjunto::count());
    }

    public function test_unificar_limpia_las_copias_repetidas_de_antes(): void
    {
        $c = $this->cuenta();
        $disk = Storage::disk('local');
        $clave = hash('sha256', 'id:7390075777344209925');
        $ids = [];
        // Tres copias antiguas de la misma persona (una por LIVE) y una foto sin uso.
        foreach ([1, 2, 3, 4] as $n) {
            $live = TikTokLive::create(['cuenta_id' => $c->id, 'sala' => '73000000000000000' . $n, 'estado' => 'terminado', 'iniciado_ms' => $n, 'ultimo_ms' => $n]);
            $id = (string) Str::uuid();
            TikTokAdjunto::create(['id' => $id, 'cuenta_id' => $c->id, 'live_id' => $live->id, 'origen_url' => $this->foto('1fe33779d2ea', 'F' . $n),
                'url_sha256' => hash('sha256', 'u' . $n), 'estado' => 'listo', 'archivo' => "tiktok/avatares/$id/original.png", 'sha256' => str_repeat('a', 64),
                'mime' => 'image/png', 'bytes' => 1000, 'observado_ms' => $n, 'descargado_ms' => $n]);
            $disk->put("tiktok/avatares/$id/original.png", 'x');
            if ($n < 4) {
                TikTokComentario::create(['cuenta_id' => $c->id, 'live_id' => $live->id, 'clave' => hash('sha256', 'c' . $n), 'autor' => 'yaneysitacruz', 'autor_clave' => $clave,
                    'nombre' => 'Y', 'texto' => 't', 'origen' => 'live_publico', 'ocurrido_ms' => $n, 'capturado_ms' => $n, 'avatar_id' => $id]);
            }
            $ids[] = $id;
        }

        $sim = app(TikTokFotos::class)->unificar(true);
        $this->assertSame(['usuarios' => 1, 'conservadas' => 1, 'borradas' => 2, 'huerfanas' => 1, 'bytes_liberados' => 3000], $sim);
        $this->assertSame(4, TikTokAdjunto::count(), 'La simulación no borra nada.');

        $this->artisan('micv:tiktok-fotos-unificar')->assertSuccessful();
        $queda = TikTokAdjunto::sole();
        $this->assertSame($ids[2], $queda->id, 'Se conserva la más reciente.');
        $this->assertSame($clave, $queda->usuario_clave);
        $this->assertSame(3, TikTokComentario::where('avatar_id', $queda->id)->count());
        $this->assertCount(1, $disk->directories('tiktok/avatares'));

        // Desde ahora, un comentario nuevo de esa persona reutiliza la misma foto.
        Queue::fake([GuardarTikTokAvatar::class]);
        $this->comentar($c, '7300000000000000009', '9', $this->foto('1fe33779d2ea', 'NUEVA'));
        $this->assertSame(1, TikTokAdjunto::count());
        Queue::assertNothingPushed();
    }

    public function test_borrar_un_live_no_borra_la_foto_que_usan_otros(): void
    {
        $c = $this->cuenta();
        $this->comentar($c, '7300000000000000001', '1', $this->foto('1fe33779d2ea', 'AAA'));
        $this->comentar($c, '7300000000000000002', '2', $this->foto('1fe33779d2ea', 'BBB'));
        TikTokLive::where('sala', '7300000000000000001')->first()->delete();
        $this->assertSame(1, TikTokAdjunto::count());
        $this->assertNotNull(TikTokComentario::where('texto', 'hola 2')->value('avatar_id'));
    }
}
