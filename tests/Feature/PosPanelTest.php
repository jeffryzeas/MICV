<?php

namespace Tests\Feature;

use App\Models\Cyber;
use App\Models\Pos\PosCaja;
use App\Models\Pos\PosConfig;
use App\Models\Pos\PosProducto;
use App\Models\User;
use App\Services\Pos\Ventas;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class PosPanelTest extends TestCase
{
    use RefreshDatabase;

    private function contexto(): array
    {
        $cy = Cyber::create(['codigo' => 'PAN', 'nombre' => 'Cyber Panel']);
        $u = User::create(['usuario' => 'PANEL', 'name' => 'Dueña Panel', 'email' => 'panel@example.test', 'password' => 'clave-segura', 'rol' => 'admin', 'cyber_id' => $cy->id, 'activo' => true]);
        $cfg = PosConfig::para($cy);
        $cfg->update(['impuesto_tasa' => 13, 'usa_impuesto' => true, 'precios_con_impuesto' => true]);
        $caja = PosCaja::create(['cyber_id' => $cy->id, 'user_id' => $u->id, 'abierta_en' => now()->subHours(3), 'monto_inicial' => 5000]);
        $agua = PosProducto::create(['cyber_id' => $cy->id, 'nombre' => 'Agua 500 ml', 'codigo' => 'AGUA', 'precio' => 600, 'costo' => 300, 'stock' => 50, 'stock_minimo' => 5, 'controla_stock' => true, 'activo' => true]);
        $chicle = PosProducto::create(['cyber_id' => $cy->id, 'nombre' => 'Chicle menta', 'codigo' => 'CHI', 'precio' => 100, 'costo' => 40, 'stock' => 3, 'stock_minimo' => 5, 'controla_stock' => true, 'activo' => true]);
        $this->actingAs($u)->withSession(['pos_cyber' => $cy->id]);

        return [$cy, $u, $cfg, $caja, $agua, $chicle];
    }

    private function vender(PosConfig $cfg, PosCaja $caja, User $u, PosProducto $p, int $cant, Carbon $cuando): void
    {
        $v = Ventas::registrar(['items' => [['producto_id' => $p->id, 'cantidad' => $cant, 'precio' => (float) $p->precio]],
            'pagos' => [['metodo' => 'efectivo', 'monto' => 100000]]], $cfg, $caja, $u);
        DB::table('pos_ventas')->where('id', $v->id)->update(['created_at' => $cuando, 'updated_at' => $cuando]);
    }

    public function test_panel_compara_hoy_con_ayer_a_la_misma_hora(): void
    {
        Carbon::setTestNow(Carbon::today()->setTime(15, 0));
        [, $u, $cfg, $caja, $agua] = $this->contexto();
        $this->vender($cfg, $caja, $u, $agua, 2, Carbon::today()->setTime(10, 0));      // hoy: 1 200
        $this->vender($cfg, $caja, $u, $agua, 1, Carbon::yesterday()->setTime(9, 0));   // ayer antes de las 15:00: 600
        $this->vender($cfg, $caja, $u, $agua, 5, Carbon::yesterday()->setTime(18, 0));  // ayer después: no cuenta en la comparación

        $r = $this->get(route('pos.panel'))->assertOk();
        $hoy = $r->viewData('hoy');
        $ayer = $r->viewData('ayer');
        $this->assertSame(1200.0, $hoy['total']);
        $this->assertSame(600.0, $ayer['total']);
        $this->assertSame(100.0, $r->viewData('variacion')['total']);
        $this->assertSame(1200.0, $r->viewData('horasHoy')[10]);
        $this->assertSame(3000.0, $r->viewData('horasAyer')[18]);
        $r->assertSee('Vendido hoy')->assertSee('+100 %');
        Carbon::setTestNow();
    }

    public function test_panel_muestra_caja_y_productos_por_agotarse(): void
    {
        [, $u, $cfg, $caja, $agua] = $this->contexto();
        $this->vender($cfg, $caja, $u, $agua, 1, now());

        $this->get(route('pos.panel'))->assertOk()
            ->assertSee('Efectivo que debería haber')
            ->assertSee('Chicle menta')->assertSee('Quedan 3')
            ->assertDontSee('Agua 500 ml</span><span', false);
    }

    public function test_el_refresco_devuelve_solo_el_contenido(): void
    {
        $this->contexto();
        $this->get(route('pos.panel', ['parcial' => 1]))->assertOk()
            ->assertSee('Ventas por hora')->assertDontSee('<html', false)
            ->assertHeader('Cache-Control', 'no-store, private');
    }

    public function test_sin_permiso_de_reportes_no_ve_el_panel(): void
    {
        [$cy] = $this->contexto();
        $cajero = User::create(['usuario' => 'CAJERO', 'name' => 'Cajero', 'email' => 'cajero@example.test', 'password' => 'clave-segura', 'rol' => 'cyber', 'cyber_id' => $cy->id, 'activo' => true, 'permisos' => ['pos.vender']]);
        $this->actingAs($cajero)->get(route('pos.panel'))->assertForbidden();
    }
}
