<?php

namespace Tests\Feature;

use App\Http\Middleware\AceptaTerminos;
use App\Http\Middleware\CorreoVerificado;
use App\Models\User;
use App\Services\MonitoreoSistema;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class MonitoreoSistemaTest extends TestCase
{
    use RefreshDatabase;

    public function test_solo_admin_ve_estado_sin_secretos_ni_redirecciones_remotas(): void
    {
        Http::fake(['*' => Http::response(['labels' => ['time', 'idle'], 'data' => [[100, 25], [99, 50]]])]);
        $u = User::create(['usuario' => 'monitor', 'name' => 'Monitor', 'email' => 'monitor@example.test', 'password' => 'prueba-segura', 'rol' => 'admin', 'activo' => true]);
        $this->actingAs($u)->get(route('admin.monitoreo.index'))->assertOk()->assertSee('Monitoreo del VPS');
        $this->getJson(route('admin.monitoreo.estado'))->assertOk()->assertJsonPath('netdata.cpu', 75)->assertJsonMissingPath('APP_KEY');
        $this->otroAdmin();$u->update(['rol' => 'cliente', 'email_verified_at' => now(), 'terminos_version' => '1.0']);
        $this->withoutMiddleware([CorreoVerificado::class, AceptaTerminos::class]);
        $this->actingAs($u->refresh())->getJson(route('admin.monitoreo.estado'))->assertForbidden();
    }

    public function test_netdata_usa_solo_loopback_y_rechaza_html_redireccion_y_json_invalido(): void
    {
        foreach ([Http::response('<html>error</html>', 200), Http::response([], 302, ['Location' => 'https://remoto.test']), Http::response(['data' => []], 200)] as $r) {
            Http::fake(['*' => $r]);
            $this->assertFalse(app(MonitoreoSistema::class)->netdata()['activo']);
        }
        Http::assertSent(fn ($r) => str_starts_with($r->url(), 'http://127.0.0.1:19999/api/v1/data?'));
    }

    public function test_memoria_y_cpu_tienen_limites_y_series_en_orden_cronologico(): void
    {
        $m = new class extends MonitoreoSistema
        {
            protected function leer(string $p): string
            {
                return "MemTotal: 1000 kB\nMemAvailable: 250 kB\nSwapTotal: 200 kB\nSwapFree: 50 kB\n";
            }
        };
        $this->assertSame(75.0, $m->memoria()['porcentaje']);
        $this->assertSame(150 * 1024, $m->memoria()['swap_usada']);
        Http::fake(['*' => Http::response(['labels' => ['time', 'user', 'system'], 'data' => [[3, 90, 20], [2, 20, 30], [1, -5, 0]]])]);
        $d = $m->netdata();
        $this->assertSame([0.0, 50.0, 100.0], array_column($d['serie'], 'cpu'));
        $this->assertSame(100.0, $d['cpu']);
    }
}
