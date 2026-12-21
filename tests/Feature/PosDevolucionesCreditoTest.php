<?php

namespace Tests\Feature;

use App\Models\Cliente;
use App\Models\Cyber;
use App\Models\Pos\PosCaja;
use App\Models\Pos\PosConfig;
use App\Models\Pos\PosCuenta;
use App\Models\Pos\PosDevolucion;
use App\Models\Pos\PosProducto;
use App\Models\Pos\PosVenta;
use App\Models\User;
use App\Services\Pos\Credito;
use App\Services\Pos\Devoluciones;
use App\Services\Pos\Ventas;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class PosDevolucionesCreditoTest extends TestCase
{
    use RefreshDatabase;

    private Cyber $cy;
    private User $u;
    private PosConfig $cfg;
    private PosCaja $caja;
    private PosProducto $agua;
    private PosProducto $memoria;
    private Cliente $cliente;

    protected function setUp(): void
    {
        parent::setUp();
        $this->cy = Cyber::create(['codigo' => 'DEV', 'nombre' => 'Cyber Devoluciones']);
        $this->u = User::create(['usuario' => 'DUENA', 'name' => 'Dueña', 'email' => 'duena@example.test', 'password' => 'clave-segura', 'rol' => 'admin', 'cyber_id' => $this->cy->id, 'activo' => true]);
        $this->cfg = PosConfig::para($this->cy);
        $this->cfg->update(['impuesto_tasa' => 13, 'usa_impuesto' => true, 'precios_con_impuesto' => true, 'credito_activo' => true, 'credito_limite' => 10000,
            'metodos' => [['clave' => 'efectivo', 'nombre' => 'Efectivo', 'activo' => true], ['clave' => 'tarjeta', 'nombre' => 'Tarjeta', 'activo' => true]]]);
        $this->caja = PosCaja::create(['cyber_id' => $this->cy->id, 'user_id' => $this->u->id, 'abierta_en' => now(), 'monto_inicial' => 5000]);
        $this->agua = PosProducto::create(['cyber_id' => $this->cy->id, 'nombre' => 'Agua', 'codigo' => 'AGUA', 'precio' => 600, 'costo' => 300, 'stock' => 20, 'stock_minimo' => 2, 'controla_stock' => true, 'activo' => true]);
        $this->memoria = PosProducto::create(['cyber_id' => $this->cy->id, 'nombre' => 'Memoria USB', 'codigo' => 'USB', 'precio' => 6500, 'costo' => 4000, 'stock' => 5, 'stock_minimo' => 1, 'controla_stock' => true, 'activo' => true]);
        $this->cliente = Cliente::create(['user_id' => $this->u->id, 'primer_nombre' => 'Ana', 'primer_apellido' => 'Mora', 'numero_documento' => '301230456', 'pais' => 'CR', 'activo' => true]);
        $this->actingAs($this->u)->withSession(['pos_cyber' => $this->cy->id]);
    }

    private function vender(array $items, array $pagos, ?int $cliente = null): PosVenta
    {
        return Ventas::registrar(['items' => array_map(fn ($p) => ['producto_id' => $p[0]->id, 'cantidad' => $p[1], 'precio' => (float) $p[0]->precio], $items),
            'pagos' => $pagos, 'cliente_id' => $cliente], $this->cfg->fresh(), $this->caja, $this->u);
    }

    private function devolver(PosVenta $v, array $lineas, string $reembolso = 'efectivo', array $extra = []): PosDevolucion
    {
        $items = $v->items()->get();
        $filas = [];
        foreach ($lineas as $i => [$cant, $repone]) {
            $filas[] = ['venta_item_id' => $items[$i]->id, 'cantidad' => $cant, 'repone' => $repone];
        }

        return Devoluciones::registrar($v, ['items' => $filas, 'reembolso' => $reembolso, 'motivo' => 'Producto defectuoso'] + $extra, $this->cfg->fresh(), $this->u);
    }

    public function test_devolucion_parcial_repone_stock_saca_efectivo_y_numera_la_nota(): void
    {
        $v = $this->vender([[$this->agua, 3], [$this->memoria, 1]], [['metodo' => 'efectivo', 'monto' => 10000]]);
        $this->assertSame(17.0, (float) $this->agua->fresh()->stock);

        $d = $this->devolver($v, [[2, true], [0, true]]);

        $this->assertSame('NC-000001', $d->numero);
        $this->assertSame(1200.0, (float) $d->total);
        $this->assertSame(19.0, (float) $this->agua->fresh()->stock);
        $this->assertSame(1200.0, (float) $v->fresh()->devuelto);
        $this->assertSame('pagada', $v->fresh()->estado);
        // La caja descuenta el efectivo devuelto.
        $r = $this->caja->fresh()->resumen();
        $this->assertSame(1200.0, $r['devoluciones']);
        $this->assertSame(round(5000 + 8300 - 1200, 2), $r['esperado']);
    }

    public function test_no_se_devuelve_mas_de_lo_vendido_y_la_ultima_unidad_cuadra_los_centavos(): void
    {
        // 3 unidades a 333.33: el total de la línea no se divide exacto.
        $p = PosProducto::create(['cyber_id' => $this->cy->id, 'nombre' => 'Lápiz', 'codigo' => 'LAP', 'precio' => 333.33, 'costo' => 100, 'stock' => 10, 'controla_stock' => true, 'activo' => true]);
        $v = $this->vender([[$p, 3]], [['metodo' => 'efectivo', 'monto' => 1000]]);
        $totalLinea = (float) $v->items()->first()->total;

        $this->devolver($v, [[1, true]]);
        $this->devolver($v->fresh(), [[1, true]]);
        $ultima = $this->devolver($v->fresh(), [[1, true]]);

        $this->assertEqualsWithDelta($totalLinea, (float) PosDevolucion::sum('total'), 0.001);
        $this->assertSame(0.0, $v->fresh()->devolvible());
        $this->assertGreaterThan(0, (float) $ultima->total);

        $this->expectException(ValidationException::class);
        $this->devolver($v->fresh(), [[1, true]]);
    }

    public function test_articulo_danado_no_vuelve_al_inventario(): void
    {
        $v = $this->vender([[$this->memoria, 1]], [['metodo' => 'efectivo', 'monto' => 6500]]);
        $this->devolver($v, [[1, false]]);
        $this->assertSame(4.0, (float) $this->memoria->fresh()->stock);
    }

    public function test_venta_a_credito_carga_la_cuenta_y_respeta_el_limite(): void
    {
        $v = $this->vender([[$this->memoria, 1]], [['metodo' => 'credito', 'monto' => 6500]], $this->cliente->id);
        $cuenta = PosCuenta::sole();
        $this->assertSame(6500.0, (float) $cuenta->saldo);
        $this->assertSame(10000.0, (float) $cuenta->limite, 'Toma el límite por defecto de la configuración.');
        $this->assertSame(3500.0, $cuenta->disponible());
        $this->assertSame('cargo', $cuenta->movimientos()->first()->tipo);
        // El crédito no es efectivo: no cambia lo esperado en caja.
        $this->assertSame(5000.0, $this->caja->fresh()->resumen()['esperado']);

        try {
            $this->vender([[$this->memoria, 1]], [['metodo' => 'credito', 'monto' => 6500]], $this->cliente->id);
            $this->fail('Debía superar el límite.');
        } catch (ValidationException $e) {
            $this->assertStringContainsString('límite', $e->getMessage());
        }
        $this->assertSame(1, PosVenta::count());
    }

    public function test_credito_exige_cliente_y_que_este_activo_en_la_configuracion(): void
    {
        try {
            $this->vender([[$this->agua, 1]], [['metodo' => 'credito', 'monto' => 600]]);
            $this->fail('Sin cliente no debía permitir crédito.');
        } catch (ValidationException $e) {
            $this->assertStringContainsString('cliente', $e->getMessage());
        }
        $this->cfg->update(['credito_activo' => false]);
        $this->expectException(ValidationException::class);
        $this->vender([[$this->agua, 1]], [['metodo' => 'credito', 'monto' => 600]], $this->cliente->id);
    }

    public function test_abono_en_efectivo_baja_el_saldo_entra_a_la_caja_y_emite_recibo(): void
    {
        $this->vender([[$this->memoria, 1]], [['metodo' => 'credito', 'monto' => 6500]], $this->cliente->id);
        $cuenta = PosCuenta::sole();

        $m = Credito::abonar($this->cfg->fresh(), $cuenta, ['monto' => 4000, 'metodo' => 'efectivo', 'clave_operacion' => (string) Str::uuid()], $this->u);

        $this->assertSame('RA-000001', $m->numero);
        $this->assertSame(2500.0, (float) $cuenta->fresh()->saldo);
        $this->assertSame(9000.0, $this->caja->fresh()->resumen()['esperado']);
        $this->assertSame(4000.0, $this->caja->fresh()->resumen()['abonos']);

        $this->expectException(ValidationException::class);
        Credito::abonar($this->cfg->fresh(), $cuenta, ['monto' => 3000, 'metodo' => 'efectivo'], $this->u);
    }

    public function test_abono_repetido_con_la_misma_clave_no_se_duplica(): void
    {
        $this->vender([[$this->memoria, 1]], [['metodo' => 'credito', 'monto' => 6500]], $this->cliente->id);
        $cuenta = PosCuenta::sole();
        $clave = (string) Str::uuid();
        Credito::abonar($this->cfg->fresh(), $cuenta, ['monto' => 1000, 'metodo' => 'tarjeta', 'clave_operacion' => $clave], $this->u);
        Credito::abonar($this->cfg->fresh(), $cuenta, ['monto' => 1000, 'metodo' => 'tarjeta', 'clave_operacion' => $clave], $this->u);
        $this->assertSame(5500.0, (float) $cuenta->fresh()->saldo);
    }

    public function test_devolucion_de_venta_a_credito_solo_va_al_saldo(): void
    {
        $v = $this->vender([[$this->agua, 2]], [['metodo' => 'credito', 'monto' => 1200]], $this->cliente->id);
        try {
            $this->devolver($v, [[1, true]], 'efectivo');
            $this->fail('No debía entregar efectivo por una venta a crédito.');
        } catch (ValidationException $e) {
            $this->assertStringContainsString('crédito', $e->getMessage());
        }
        $this->devolver($v->fresh(), [[1, true]], 'saldo');
        $this->assertSame(600.0, (float) PosCuenta::sole()->saldo);
        $this->assertSame('nota_credito', PosCuenta::sole()->movimientos()->latest('id')->first()->tipo);
    }

    public function test_devolucion_a_saldo_deja_saldo_a_favor_que_sirve_para_comprar(): void
    {
        $v = $this->vender([[$this->memoria, 1]], [['metodo' => 'efectivo', 'monto' => 6500]], $this->cliente->id);
        $this->devolver($v, [[1, true]], 'saldo');
        $cuenta = PosCuenta::sole();
        $this->assertSame(-6500.0, (float) $cuenta->saldo);

        // Con saldo a favor puede llevarse otra cosa a "crédito" sin quedar debiendo.
        $this->cfg->update(['credito_limite' => 0]);
        $cuenta->update(['limite' => 0]);
        $this->vender([[$this->agua, 2]], [['metodo' => 'credito', 'monto' => 1200]], $this->cliente->id);
        $this->assertSame(-5300.0, (float) $cuenta->fresh()->saldo);
    }

    public function test_anular_venta_a_credito_revierte_el_cargo_y_no_se_anula_si_tiene_devoluciones(): void
    {
        $v = $this->vender([[$this->agua, 2]], [['metodo' => 'credito', 'monto' => 1200]], $this->cliente->id);
        Ventas::anular($v, $this->u, 'Error de cobro');
        $this->assertSame(0.0, (float) PosCuenta::sole()->saldo);
        $this->assertSame('anulacion', PosCuenta::sole()->movimientos()->latest('id')->first()->tipo);

        $otra = $this->vender([[$this->agua, 2]], [['metodo' => 'efectivo', 'monto' => 1200]]);
        $this->devolver($otra, [[1, true]]);
        $this->expectException(ValidationException::class);
        Ventas::anular($otra->fresh(), $this->u, 'Intento');
    }

    public function test_reintegro_por_el_mismo_medio_solo_con_medios_usados(): void
    {
        $v = $this->vender([[$this->agua, 1]], [['metodo' => 'tarjeta', 'monto' => 600]]);
        $d = $this->devolver($v, [[1, true]], 'metodo', ['metodo' => 'tarjeta']);
        $this->assertSame('tarjeta', $d->metodo);
        $this->assertSame(5000.0, $this->caja->fresh()->resumen()['esperado'], 'No toca el efectivo.');

        $v2 = $this->vender([[$this->agua, 1]], [['metodo' => 'efectivo', 'monto' => 600]]);
        $this->expectException(ValidationException::class);
        $this->devolver($v2, [[1, true]], 'metodo', ['metodo' => 'tarjeta']);
    }

    public function test_pantallas_y_permisos(): void
    {
        $v = $this->vender([[$this->agua, 2]], [['metodo' => 'credito', 'monto' => 1200]], $this->cliente->id);
        $this->get(route('pos.ventas.show', $v))->assertOk()->assertSee('Devolver artículos');
        $this->get(route('pos.devoluciones.crear', $v))->assertOk()->assertSee('Esta venta fue a crédito');

        $this->post(route('pos.devoluciones.guardar', $v), [
            'items' => [['venta_item_id' => $v->items()->first()->id, 'cantidad' => 1, 'repone' => 1]],
            'reembolso' => 'saldo', 'motivo' => 'Producto equivocado', 'clave_operacion' => (string) Str::uuid(),
        ])->assertRedirect();
        $d = PosDevolucion::sole();
        $this->get(route('pos.devoluciones.show', $d))->assertOk()->assertSee($d->numero);
        $this->get(route('pos.devoluciones.tiquete', $d))->assertOk()->assertSee('NOTA DE CRÉDITO');
        $this->get(route('pos.devoluciones.index'))->assertOk()->assertSee($d->numero);

        $cuenta = PosCuenta::sole();
        $this->get(route('pos.cuentas.index'))->assertOk()->assertSee('Ana');
        $this->get(route('pos.cuentas.show', $cuenta))->assertOk()->assertSee('Recibir abono');
        $this->post(route('pos.cuentas.abonar', $cuenta), ['monto' => 600, 'metodo' => 'efectivo', 'clave_operacion' => (string) Str::uuid()])->assertRedirect();
        $this->assertSame(0.0, (float) $cuenta->fresh()->saldo);
        $recibo = $cuenta->movimientos()->where('tipo', 'abono')->sole();
        $this->get(route('pos.cuentas.recibo', $recibo))->assertOk()->assertSee('RECIBO DE ABONO');
        $this->getJson(route('pos.cuentas.saldo', ['cliente_id' => $this->cliente->id]))->assertOk()->assertJsonPath('cuenta.saldo', 0);

        // Un cajero sin permisos de devolución ni crédito no entra.
        $cajero = User::create(['usuario' => 'CAJ', 'name' => 'Cajero', 'email' => 'caj@example.test', 'password' => 'clave-segura', 'rol' => 'cyber', 'cyber_id' => $this->cy->id, 'activo' => true, 'permisos' => ['pos.vender']]);
        $this->actingAs($cajero);
        $this->get(route('pos.devoluciones.crear', $v))->assertForbidden();
        $this->get(route('pos.cuentas.index'))->assertForbidden();
        // Para vender sí puede consultar el saldo del cliente (la caja lo muestra).
        $cajero->forceFill(['terminos_version' => config('legal.version', '1.0'), 'terminos_aceptados_en' => now(), 'email_verified_at' => now()])->save();
        $this->getJson(route('pos.cuentas.saldo', ['cliente_id' => $this->cliente->id]))->assertOk()->assertJsonPath('cuenta.saldo', 0);
    }
}
