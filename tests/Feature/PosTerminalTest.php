<?php

namespace Tests\Feature;

use App\Http\Middleware\AceptaTerminos;
use App\Http\Middleware\CorreoVerificado;
use App\Models\Cyber;
use App\Models\Pos\PosCaja;
use App\Models\Pos\PosConfig;
use App\Models\Pos\PosProducto;
use App\Models\User;
use App\Support\Ejemplos;
use App\Support\Negocios;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Terminal de venta liviana: no carga todo el catálogo, busca en el servidor y da ejemplos del país. */
class PosTerminalTest extends TestCase
{
    use RefreshDatabase;

    private Cyber $cy;
    private User $u;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware([CorreoVerificado::class, AceptaTerminos::class]);
        $this->cy = Cyber::create(['codigo' => 'TIENDA', 'nombre' => 'Pulpería', 'pais' => 'NI', 'perfil_uso' => 'pos', 'modulos' => Negocios::modulos('pos'), 'activo' => true]);
        $this->u = User::create(['usuario' => 'TIENDA', 'name' => 'Marta', 'email' => 't@example.test', 'password' => 'Prueba12345678', 'rol' => 'cyber', 'activo' => true]);
        $this->u->forceFill(['cyber_id' => $this->cy->id])->save();
        PosConfig::para($this->cy);
        PosCaja::create(['cyber_id' => $this->cy->id, 'user_id' => $this->u->id, 'abierta_en' => now(), 'monto_inicial' => 0]);
        for ($i = 1; $i <= 80; $i++) {
            PosProducto::create(['cyber_id' => $this->cy->id, 'nombre' => sprintf('Producto %03d', $i), 'codigo' => 'C'.str_pad($i, 5, '0', STR_PAD_LEFT), 'precio' => 100 + $i, 'costo' => 50, 'stock' => 5, 'controla_stock' => true, 'activo' => true, 'favorito' => $i === 77]);
        }
    }

    public function test_la_terminal_no_carga_todo_el_catalogo(): void
    {
        $r = $this->actingAs($this->u)->get(route('pos.vender'))->assertOk();
        $r->assertSee('Producto 077');      // favorito, siempre a mano
        $r->assertDontSee('Producto 060');  // el resto se busca
        $r->assertSee('"servicio":', false); // ejemplos del país para «Otro artículo o servicio»
    }

    public function test_busca_por_nombre_y_por_codigo_en_el_servidor(): void
    {
        $this->actingAs($this->u)->getJson(route('pos.vender.buscar', ['q' => 'producto 06']))->assertOk()
            ->assertJsonCount(11, 'productos')->assertJsonPath('productos.0.n', 'Producto 006')->assertJsonMissingPath('productos.0.k');
        $this->actingAs($this->u)->getJson(route('pos.vender.buscar', ['codigo' => 'C00060']))->assertOk()
            ->assertJsonCount(1, 'productos')->assertJsonPath('productos.0.c', 'C00060');
        $this->actingAs($this->u)->getJson(route('pos.vender.buscar', ['codigo' => 'NOEXISTE']))->assertJsonCount(0, 'productos');
        // Para compras trae el costo.
        $this->actingAs($this->u)->getJson(route('pos.vender.buscar', ['codigo' => 'C00060', 'para' => 'compra']))->assertJsonPath('productos.0.k', 50);
        // Sin pedir nada: máximo 60.
        $this->actingAs($this->u)->getJson(route('pos.vender.buscar'))->assertJsonCount(60, 'productos');
    }

    public function test_un_cajero_no_ve_costos_y_otro_negocio_no_ve_mis_productos(): void
    {
        $cajero = User::create(['usuario' => 'CAJ', 'name' => 'Cajero', 'email' => 'caj@example.test', 'password' => 'clave-segura', 'rol' => 'cyber', 'cyber_id' => $this->cy->id, 'activo' => true, 'permisos' => ['pos.vender']]);
        $this->actingAs($cajero)->getJson(route('pos.vender.buscar', ['codigo' => 'C00060', 'para' => 'compra']))->assertOk()->assertJsonMissingPath('productos.0.k');

        $otro = Cyber::create(['codigo' => 'OTRA', 'nombre' => 'Otra', 'pais' => 'CR', 'perfil_uso' => 'pos', 'modulos' => Negocios::modulos('pos'), 'activo' => true]);
        $u2 = User::create(['usuario' => 'OTRA', 'name' => 'Otra', 'email' => 'o@example.test', 'password' => 'Prueba12345678', 'rol' => 'cyber', 'activo' => true]);
        $u2->forceFill(['cyber_id' => $otro->id])->save();
        PosConfig::para($otro);
        $this->actingAs($u2)->getJson(route('pos.vender.buscar', ['codigo' => 'C00060']))->assertOk()->assertJsonCount(0, 'productos');
    }

    public function test_ejemplos_segun_el_pais_del_negocio(): void
    {
        $this->assertSame('8888 7777', Ejemplos::de('NI')['telefono']);
        $this->assertStringContainsString('Ciudad de México', Ejemplos::de('MX')['direccion']);
        $this->assertSame(Ejemplos::de('CR'), Ejemplos::de('ZZ'));
        $this->actingAs($this->u)->get(route('pos.productos.crear'))->assertOk()->assertSee('Ej: 65');
        $this->actingAs($this->u)->get(route('pos.compras.crear'))->assertOk()->assertDontSee('Producto 050');
    }
}
