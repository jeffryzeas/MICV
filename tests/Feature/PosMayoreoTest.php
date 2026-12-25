<?php

namespace Tests\Feature;

use App\Models\Cliente;
use App\Models\Cyber;
use App\Models\Pos\PosCaja;
use App\Models\Pos\PosConfig;
use App\Models\Pos\PosProducto;
use App\Models\Pos\PosVenta;
use App\Models\User;
use App\Support\Negocios;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PosMayoreoTest extends TestCase
{
    use RefreshDatabase;

    private Cyber $cy;

    private User $jefe;

    private User $cajero;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware([\App\Http\Middleware\CorreoVerificado::class, \App\Http\Middleware\AceptaTerminos::class]);
        $this->cy = Cyber::create(['codigo' => 'PULP', 'nombre' => 'Pulpería', 'pais' => 'NI', 'perfil_uso' => 'pos', 'modulos' => Negocios::modulos('pos'), 'activo' => true]);
        $u = fn ($n, $x = []) => User::forceCreate($x + ['name' => $n, 'usuario' => $n, 'email' => strtolower($n).'@x.test', 'password' => 'Prueba12345678', 'rol' => 'cyber', 'cyber_id' => $this->cy->id, 'activo' => true, 'email_verified_at' => now()]);
        $this->jefe = $u('JEFE');
        $this->cajero = $u('CAJERO', ['encargado_id' => $this->jefe->id, 'permisos' => ['pos.vender', 'pos.caja', 'pos.ventas']]);
        PosConfig::para($this->cy);
        PosCaja::create(['cyber_id' => $this->cy->id, 'user_id' => $this->jefe->id, 'estado' => 'abierta', 'abierta_en' => now(), 'monto_inicial' => 0]);
    }

    private function vender(PosProducto $p, float $cant, float $precio, ?User $u = null)
    {
        return $this->actingAs($u ?? $this->cajero)->postJson(route('pos.ventas.guardar'), ['items' => [['producto_id' => $p->id, 'descripcion' => $p->nombre, 'cantidad' => $cant, 'precio' => $precio]], 'pagos' => [['metodo' => 'efectivo', 'monto' => 100000]]]);
    }

    public function test_precio_por_mayor_solo_desde_la_cantidad(): void
    {
        $datos = ['tipo' => 'producto', 'nombre' => 'Arroz', 'precio' => 20, 'controla_stock' => 1, 'stock_inicial' => 100, 'mayor_desde' => 12, 'precio_mayor' => 17];
        $this->actingAs($this->jefe)->post(route('pos.productos.guardar'), ['precio_mayor' => 25] + $datos)->assertSessionHasErrors('precio_mayor');
        $this->actingAs($this->jefe)->post(route('pos.productos.guardar'), ['precio_mayor' => ''] + $datos)->assertSessionHasErrors('precio_mayor');
        $this->actingAs($this->jefe)->post(route('pos.productos.guardar'), $datos)->assertSessionHasNoErrors();
        $p = PosProducto::first();
        // El cajero sin permiso de precios puede cobrar el mayoreo solo si llega a la cantidad.
        $this->vender($p, 11, 17)->assertStatus(422);
        $this->vender($p, 12, 17)->assertOk();
        $this->assertSame(204.0, round((float) PosVenta::first()->total, 2));
        $this->vender($p, 12, 16)->assertStatus(422);
        $this->actingAs($this->jefe)->get(route('pos.vender'))->assertOk()->assertSee('Nuevo cliente');
    }

    public function test_vencimientos_en_la_lista_y_el_panel(): void
    {
        foreach ([['Leche', -2, 5], ['Yogur', 10, 5], ['Atún', 400, 5], ['Pan', -5, 0]] as [$n, $dias, $stock]) {
            PosProducto::create(['cyber_id' => $this->cy->id, 'tipo' => 'producto', 'nombre' => $n, 'precio' => 10, 'controla_stock' => true, 'stock' => $stock, 'unidad' => 'unid.', 'activo' => true, 'vence_en' => today()->addDays($dias)]);
        }
        $this->actingAs($this->jefe)->get(route('pos.productos', ['ver' => 'vence']))->assertOk()->assertSeeInOrder(['Leche', 'Yogur'])->assertDontSee('Atún')->assertDontSee('>Pan<', false);
        $this->actingAs($this->jefe)->get(route('pos.panel'))->assertOk()->assertSee('Vencidos o por vencer');
    }

    public function test_cliente_nuevo_sin_salir_de_la_venta(): void
    {
        $this->actingAs($this->cajero)->postJson(route('pos.vender.cliente'), ['primer_nombre' => 'Luis'])->assertForbidden();
        $r = $this->actingAs($this->jefe)->postJson(route('pos.vender.cliente'), ['primer_nombre' => 'Luis', 'primer_apellido' => 'Mora', 'telefono' => '88889999', 'tipo_documento' => 'cedula', 'numero_documento' => ''])->assertOk()->json('cliente');
        $this->assertSame('Luis Mora', $r['texto']);
        $this->assertTrue(Cliente::find($r['id'])->cybers()->whereKey($this->cy->id)->exists());
        $this->actingAs($this->jefe)->postJson(route('pos.vender.cliente'), ['primer_nombre' => 'X', 'tipo_documento' => 'cedula', 'numero_documento' => '001-999990-0001A'])->assertStatus(422);
    }
}
