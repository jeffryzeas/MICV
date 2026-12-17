<?php

namespace Tests\Feature;

use App\Models\Cyber;
use App\Models\Pos\PosCaja;
use App\Models\Pos\PosConfig;
use App\Models\Pos\PosProducto;
use App\Models\Pos\PosVenta;
use App\Models\User;
use App\Services\Pos\Ventas;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/** Cobro en dólares con tipo de cambio: el resto y el cambio siempre en moneda local. */
class PosDolaresTest extends TestCase
{
    use RefreshDatabase;

    private function contexto(?float $tasa = 505): array
    {
        $cy = Cyber::create(['codigo' => 'PRUEBA', 'nombre' => 'Prueba']);
        $u = User::create(['usuario' => 'prueba', 'name' => 'Prueba', 'email' => 'prueba@example.test', 'password' => 'prueba-segura', 'rol' => 'admin', 'cyber_id' => $cy->id, 'activo' => true]);
        $cfg = PosConfig::create(['cyber_id' => $cy->id, 'pais' => 'CR', 'moneda' => 'CRC', 'simbolo' => '₡', 'decimales' => 0, 'locale' => 'es-CR', 'impuesto_nombre' => 'IVA', 'impuesto_tasa' => 0, 'precios_con_impuesto' => true,
            'metodos' => [['clave' => 'efectivo', 'nombre' => 'Efectivo', 'activo' => true], ['clave' => 'tarjeta', 'nombre' => 'Tarjeta', 'activo' => true]], 'tasa_usd' => $tasa, 'usd_activo' => true]);
        $caja = PosCaja::create(['cyber_id' => $cy->id, 'user_id' => $u->id, 'abierta_en' => now(), 'monto_inicial' => 20000]);
        $p = PosProducto::create(['cyber_id' => $cy->id, 'nombre' => 'Impresión', 'codigo' => '7441001234567', 'precio' => 7500, 'costo' => 1000, 'activo' => true]);

        return [$cfg, $caja, $u, $p];
    }

    private function venta(PosProducto $p, array $pagos): array
    {
        return ['clave_operacion' => (string) Str::uuid(), 'items' => [['producto_id' => $p->id, 'cantidad' => 1, 'precio' => 7500]], 'pagos' => $pagos];
    }

    public function test_paga_en_dolares_y_recibe_el_cambio_en_moneda_local(): void
    {
        [$cfg, $caja, $u, $p] = $this->contexto();
        // El navegador manda un «monto» falso: el servidor convierte con su propia tasa.
        $v = Ventas::registrar($this->venta($p, [['metodo' => 'dolares', 'usd' => 20, 'monto' => 999999]]), $cfg, $caja, $u);
        $this->assertEquals(10100, (float) $v->pagado);
        $this->assertEquals(2600, (float) $v->cambio);   // 10 100 − 7 500, en colones
        $this->assertEquals(505, (float) $v->tasa_usd);
        $pago = $v->pagos->first();
        $this->assertSame(['dolares', 'USD'], [$pago->metodo, $pago->moneda]);
        $this->assertEquals(20, (float) $pago->monto_moneda);
        $this->assertEquals(10100, (float) $pago->monto);

        // Caja: los dólares van aparte y el cambio sale del efectivo local.
        $r = $caja->resumen();
        $this->assertEquals(20, $r['usd']);
        $this->assertEquals(20000 - 2600, $r['esperado']);
    }

    public function test_parte_en_dolares_y_el_resto_en_colones(): void
    {
        [$cfg, $caja, $u, $p] = $this->contexto();
        $v = Ventas::registrar($this->venta($p, [['metodo' => 'dolares', 'usd' => 10], ['metodo' => 'efectivo', 'monto' => 3000]]), $cfg, $caja, $u);
        $this->assertEquals(8050, (float) $v->pagado);
        $this->assertEquals(550, (float) $v->cambio);
        $this->expectException(ValidationException::class);
        Ventas::registrar($this->venta($p, [['metodo' => 'dolares', 'usd' => 10]]), $cfg, $caja, $u); // falta
    }

    public function test_sin_tasa_no_se_cobra_en_dolares_y_la_caja_la_puede_poner(): void
    {
        [$cfg, $caja, $u, $p] = $this->contexto(null);
        $this->actingAs($u)->postJson(route('pos.ventas.guardar'), $this->venta($p, [['metodo' => 'dolares', 'usd' => 20, 'monto' => 0]]))
            ->assertStatus(422)->assertJsonPath('errors.pagos.0', 'Ponga el tipo de cambio del dólar antes de cobrar en dólares.');
        $this->actingAs($u)->postJson(route('pos.config.tasa'), ['tasa_usd' => 510.5])->assertOk()->assertJsonPath('texto', '₡510.50');
        $this->actingAs($u)->postJson(route('pos.ventas.guardar'), $this->venta($p, [['metodo' => 'dolares', 'usd' => 15]]))->assertOk();
        $this->assertEquals(7657.5, (float) PosVenta::firstOrFail()->pagado);

        // La pantalla de venta muestra la tasa y el botón de la cámara.
        $this->actingAs($u)->get(route('pos.vender'))->assertOk()->assertSee('US$1 = ₡510.50')->assertSee('btnCamara', false)->assertSee('js/escaner.js', false);
    }

    public function test_tiquete_cierre_y_configuracion(): void
    {
        [$cfg, $caja, $u, $p] = $this->contexto();
        $v = Ventas::registrar($this->venta($p, [['metodo' => 'dolares', 'usd' => 20]]), $cfg, $caja, $u);
        $this->actingAs($u)->get(route('pos.ventas.tiquete', $v))->assertOk()
            ->assertSee('Recibido US$20.00 × T.C. ₡505')->assertSee('Compra de dólares a T.C. ₡505')->assertSee('El cambio se entrega en CRC');
        $this->actingAs($u)->get(route('pos.caja'))->assertOk()->assertSee('Dólares esperados')->assertSee('US$20.00');
        $this->actingAs($u)->post(route('pos.caja.cerrar'), ['efectivo_contado' => 17400, 'usd_contado' => 19])->assertRedirect();
        $c = $caja->fresh();
        $this->assertEquals([20.0, 19.0], [(float) $c->usd_esperado, (float) $c->usd_contado]);
        $this->assertEquals(0, (float) $c->diferencia);
        $this->actingAs($u)->get(route('pos.cajas.ver', $c))->assertOk()->assertSee('Faltante US$1.00');
        $this->actingAs($u)->get(route('pos.config'))->assertOk()->assertSee('Dólares (US$)')->assertSee('name="tasa_usd"', false);

        // Si la moneda local es el dólar, no hay pago «en dólares» aparte.
        $cfg->update(['moneda' => 'USD']);
        $this->assertNull($cfg->fresh()->paraJs()['usd']);
    }
}
