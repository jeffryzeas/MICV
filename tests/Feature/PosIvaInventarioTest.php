<?php

namespace Tests\Feature;

use App\Http\Middleware\AceptaTerminos;
use App\Http\Middleware\CorreoVerificado;
use App\Models\Cyber;
use App\Models\Pos\PosCaja;
use App\Models\Pos\PosConfig;
use App\Models\Pos\PosProducto;
use App\Models\User;
use App\Services\Pos\ValorInventario;
use App\Services\Pos\Ventas;
use App\Support\Negocios;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

/** IVA opcional (apagado salvo que se active) e inventario valorizado con ficha de producto. */
class PosIvaInventarioTest extends TestCase
{
    use RefreshDatabase;

    private Cyber $cy;
    private User $u;
    private PosConfig $cfg;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware([CorreoVerificado::class, AceptaTerminos::class]);
        $this->cy = Cyber::create(['codigo' => 'TIENDA', 'nombre' => 'Pulpería', 'pais' => 'CR', 'perfil_uso' => 'pos', 'modulos' => Negocios::modulos('pos'), 'activo' => true]);
        $this->u = User::create(['usuario' => 'TIENDA', 'name' => 'Marta', 'email' => 't@example.test', 'password' => 'Prueba12345678', 'rol' => 'cyber', 'activo' => true]);
        $this->u->forceFill(['cyber_id' => $this->cy->id])->save();
        $this->cfg = PosConfig::para($this->cy);
        $this->cfg->update(['impuesto_nombre' => 'IVA', 'impuesto_tasa' => 13, 'precios_con_impuesto' => true]);
    }

    private function vender(PosProducto $p, float $precio): \App\Models\Pos\PosVenta
    {
        $caja = PosCaja::firstOrCreate(['cyber_id' => $this->cy->id, 'user_id' => $this->u->id], ['abierta_en' => now(), 'monto_inicial' => 0]);

        return Ventas::registrar(['clave_operacion' => (string) Str::uuid(), 'items' => [['producto_id' => $p->id, 'cantidad' => 1, 'precio' => $precio]],
            'pagos' => [['metodo' => 'efectivo', 'monto' => $precio]]], $this->cfg->fresh(), $caja, $this->u);
    }

    public function test_iva_apagado_por_defecto_y_se_puede_activar(): void
    {
        $p = PosProducto::create(['cyber_id' => $this->cy->id, 'nombre' => 'Arroz 1 kg', 'precio' => 1130, 'costo' => 700, 'stock' => 10, 'controla_stock' => true, 'activo' => true]);
        $this->assertFalse($this->cfg->fresh()->usaImpuesto());

        // Sin IVA: no se cobra ni aparece.
        $v = $this->vender($p, 1130);
        $this->assertEquals(0, (float) $v->impuesto);
        $this->assertEquals(1130, (float) $v->total);
        $this->actingAs($this->u)->get(route('pos.ventas.tiquete', $v))->assertOk()->assertDontSee('IVA');
        $this->actingAs($this->u)->get(route('pos.ventas.show', $v))->assertOk()->assertDontSee('>IVA<', false);
        $this->actingAs($this->u)->get(route('pos.productos.editar', $p))->assertOk()->assertDontSee('La tasa general');
        $this->actingAs($this->u)->get(route('pos.vender'))->assertOk()->assertSee('"usa_impuesto":false', false);
        // Guardar el producto sin los campos de IVA no rompe nada.
        $this->actingAs($this->u)->put(route('pos.productos.actualizar', $p), ['tipo' => 'producto', 'nombre' => 'Arroz 1 kg', 'precio' => 1130, 'costo' => 700, 'controla_stock' => 1])->assertSessionHasNoErrors();

        // El dueño lo activa en Configuración.
        $this->actingAs($this->u)->get(route('pos.config'))->assertOk()->assertSee('Trabajo con IVA');
        $cfg = $this->cfg->fresh();
        $this->actingAs($this->u)->put(route('pos.config.actualizar'), array_merge($cfg->only(['pais', 'moneda', 'simbolo', 'decimales', 'locale', 'impuesto_nombre', 'impuesto_tasa', 'ancho_tiquete', 'prefijo', 'siguiente_numero']),
            ['usa_impuesto' => '1', 'precios_con_impuesto' => '1', 'metodos' => collect($cfg->metodos)->keyBy('clave')->map(fn ($m) => ['nombre' => $m['nombre'], 'activo' => 1])->all()]))->assertSessionHasNoErrors();
        $this->assertTrue($this->cfg->fresh()->usaImpuesto());
        $v2 = $this->vender($p, 1130);
        $this->assertEquals(130, (float) $v2->impuesto); // 1130 con 13 % incluido
        $this->actingAs($this->u)->get(route('pos.ventas.tiquete', $v2))->assertOk()->assertSee('IVA');
        // La venta vieja sin IVA sigue sin mostrarlo.
        $this->actingAs($this->u)->get(route('pos.ventas.tiquete', $v))->assertOk()->assertDontSee('IVA');
    }

    public function test_inventario_valorizado_y_ficha(): void
    {
        $a = PosProducto::create(['cyber_id' => $this->cy->id, 'nombre' => 'Arroz 1 kg', 'codigo' => '7441001000011', 'precio' => 1000, 'costo' => 600, 'stock' => 10, 'stock_minimo' => 2, 'controla_stock' => true, 'activo' => true]);
        PosProducto::create(['cyber_id' => $this->cy->id, 'nombre' => 'Frijoles', 'precio' => 1500, 'costo' => 0, 'stock' => 4, 'stock_minimo' => 5, 'controla_stock' => true, 'activo' => true]);
        PosProducto::create(['cyber_id' => $this->cy->id, 'nombre' => 'Recarga', 'tipo' => 'servicio', 'precio' => 1000, 'activo' => true]);

        $t = ValorInventario::calcular($this->cfg)['totales'];
        $this->assertEquals(6000, $t['valor_costo']);          // 10 × 600
        $this->assertEquals(16000, $t['valor_venta']);         // 10 × 1000 + 4 × 1500
        $this->assertEquals(10000, $t['ganancia']);            // 4000 + 6000 (frijoles sin costo)
        $this->assertSame(1, $t['sin_costo']);
        $this->assertSame(1, $t['bajos']);

        // Con IVA incluido en el precio, la ganancia se calcula sin el impuesto.
        $this->cfg->update(['usa_impuesto' => true]);
        $g = ValorInventario::calcular($this->cfg->fresh())['totales']['ganancia'];
        $this->assertEqualsWithDelta(10 * (1000 / 1.13 - 600) + 4 * (1500 / 1.13), $g, 0.05);
        $this->cfg->update(['usa_impuesto' => false]);

        $this->actingAs($this->u)->get(route('pos.inventario'))->assertOk()
            ->assertSee('Ganancia del inventario')->assertSee("₡10\u{00A0}000", false)->assertSee('Sin costo registrado')->assertDontSee('Recarga');
        $this->actingAs($this->u)->get(route('pos.inventario', ['ver' => 'sin_costo']))->assertOk()->assertSee('Frijoles')->assertDontSee('Arroz 1 kg')->assertSee('Todo el inventario');
        $this->actingAs($this->u)->get(route('pos.productos'))->assertOk()->assertSee('Ganancia del inventario')->assertSee(route('pos.productos.ficha', $a))->assertDontSee('servicios de cyber');
        $this->actingAs($this->u)->get(route('pos.panel'))->assertOk()->assertSee('Inventario de hoy');

        $this->vender($a, 1000);
        $this->actingAs($this->u)->get(route('pos.productos.ficha', $a))->assertOk()
            ->assertSee('Arroz 1 kg')->assertSee('Gana por unidad')->assertSee('₡400', false)->assertSee('<svg', false)->assertSee('Vendidas (30 días)');

        // Otro negocio no ve la ficha.
        $otro = Cyber::create(['codigo' => 'OTRO', 'nombre' => 'Otro', 'perfil_uso' => 'pos', 'modulos' => Negocios::modulos('pos'), 'activo' => true]);
        $u2 = User::create(['usuario' => 'OTRO', 'name' => 'Otro', 'email' => 'o@example.test', 'password' => 'Prueba12345678', 'rol' => 'cyber', 'activo' => true]);
        $u2->forceFill(['cyber_id' => $otro->id])->save();
        $this->actingAs($u2)->get(route('pos.productos.ficha', $a))->assertStatus(404);
    }
}
