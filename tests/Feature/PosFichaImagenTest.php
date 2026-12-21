<?php

namespace Tests\Feature;

use App\Http\Middleware\AceptaTerminos;
use App\Http\Middleware\CorreoVerificado;
use App\Models\Cyber;
use App\Models\Pos\PosConfig;
use App\Models\Pos\PosProducto;
use App\Models\User;
use App\Services\Exportar\Exportar;
use App\Support\Negocios;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Ficha del producto como imagen para WhatsApp y botones de imagen HD. */
class PosFichaImagenTest extends TestCase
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
    }

    public function test_la_ficha_lleva_precio_codigo_y_como_pedir(): void
    {
        $this->cfg->update(['whatsapp' => '8888 7777', 'correo' => 'ventas@tienda.test']);
        $p = PosProducto::create(['cyber_id' => $this->cy->id, 'nombre' => 'Arroz 1 kg', 'codigo' => '7441234567890', 'precio' => 1250, 'costo' => 800, 'stock' => 5, 'controla_stock' => true, 'activo' => true]);
        $html = view('pos.producto-ficha-imagen', ['p' => $p, 'cfg' => $this->cfg->fresh(), 'marca' => Exportar::marca($this->cy), 'negocio' => 'Pulpería',
            'foto' => null, 'barras' => null, 'whatsapp' => '8888 7777', 'enlaceWa' => 'https://wa.me/50688887777?text=x', 'fuentesCss' => '', 'qrJs' => ''])->render();
        $this->assertStringContainsString('Arroz 1 kg', $html);
        $this->assertStringContainsString("₡1\u{00A0}250", $html);
        $this->assertStringContainsString('7441234567890', $html);
        $this->assertStringContainsString('8888 7777', $html);
        $this->assertStringContainsString('ventas@tienda.test', $html);
        $this->assertStringContainsString('#0B3C74', $html); // colores MiCV, no el verde de reciclaje

        $this->actingAs($this->u)->get(route('pos.productos.ficha', $p))->assertOk()
            ->assertSee('Compartir por WhatsApp')->assertSee(route('pos.productos.ficha.imagen', [$p, 'descargar' => 1]), false);
        $this->actingAs($this->u)->get(route('pos.productos'))->assertOk()->assertSee(route('pos.productos.ficha.imagen', $p), false);
    }

    public function test_whatsapp_del_negocio_se_guarda_y_otro_negocio_no_ve_la_ficha(): void
    {
        $this->actingAs($this->u)->get(route('pos.config'))->assertOk()->assertSee('WhatsApp para pedidos')->assertSee('+506');
        $otro = Cyber::create(['codigo' => 'OTRA', 'nombre' => 'Otra', 'pais' => 'CR', 'perfil_uso' => 'pos', 'modulos' => Negocios::modulos('pos'), 'activo' => true]);
        $p = PosProducto::create(['cyber_id' => $otro->id, 'nombre' => 'Ajeno', 'precio' => 1, 'activo' => true]);
        $this->actingAs($this->u)->get(route('pos.productos.ficha.imagen', $p))->assertStatus(404);
    }

    public function test_formulario_acepta_fotos_de_cualquier_tamano(): void
    {
        $this->actingAs($this->u)->get(route('pos.productos.crear'))->assertOk()
            ->assertSee('data-reducir-foto', false)->assertSee('accept="image/*"', false)->assertSee('se ajustan solas')->assertSee('name="fotos[]" multiple', false);
    }
}
