<?php

namespace Tests\Feature;

use App\Http\Middleware\AceptaTerminos;
use App\Http\Middleware\CorreoVerificado;
use App\Models\Cyber;
use App\Models\Pos\PosConfig;
use App\Models\Pos\PosMovimiento;
use App\Models\Pos\PosProducto;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PosAmpliacionTest extends TestCase
{
    use RefreshDatabase;

    private function contexto(): array
    {
        $cy = Cyber::create(['codigo' => 'PRUEBA', 'nombre' => 'Prueba']);
        $u = User::create(['usuario' => 'prueba', 'name' => 'Prueba', 'email' => 'prueba@example.test', 'password' => 'prueba-segura', 'rol' => 'admin', 'cyber_id' => $cy->id, 'activo' => true]);
        PosConfig::para($cy);
        $this->actingAs($u);
        $p = PosProducto::create(['cyber_id' => $cy->id, 'nombre' => 'Papel', 'codigo' => 'ABC-001', 'precio' => 10, 'stock' => 4, 'controla_stock' => true, 'activo' => true]);

        return [$cy, $u, $p];
    }

    private function token(): string
    {
        $r = $this->get(route('pos.conteos.crear'))->assertOk();

        return $r->viewData('token');
    }

    public function test_conteo_guarda_cero_y_reintento_no_ajusta_dos_veces(): void
    {
        [,, $p] = $this->contexto();
        $d = ['token' => $this->token(), 'motivo' => 'Conteo semanal', 'cantidades' => [$p->id => 0]];
        $this->post(route('pos.conteos.guardar'), $d)->assertRedirect(route('pos.conteos.index', ['cyber' => $p->cyber_id]));
        $this->post(route('pos.conteos.guardar'), $d)->assertRedirect();
        $this->assertSame('0.00', $p->fresh()->stock);
        $this->assertDatabaseCount('pos_conteos', 1);
        $this->assertDatabaseCount('pos_movimientos', 1);
        $this->assertEquals(-4, PosMovimiento::first()->cantidad);
        $this->get(route('pos.conteos.index'))->assertOk()->assertSee('Conteo semanal')->assertSee('Papel');
    }

    public function test_stock_modificado_despues_de_abrir_formulario_revierte_todo_el_conteo(): void
    {
        [$cy,,$p] = $this->contexto();
        $p2 = PosProducto::create(['cyber_id' => $cy->id, 'nombre' => 'Tinta', 'precio' => 20, 'stock' => 5, 'controla_stock' => true, 'activo' => true]);
        $t = $this->token();
        $p2->update(['stock' => 6]);
        $this->post(route('pos.conteos.guardar'), ['token' => $t, 'motivo' => 'Prueba', 'cantidades' => [$p->id => 2, $p2->id => 3]])->assertSessionHasErrors('cantidades');
        $this->assertSame('4.00', $p->fresh()->stock);
        $this->assertSame('6.00', $p2->fresh()->stock);
        $this->assertDatabaseCount('pos_conteos', 0);
        $this->assertDatabaseCount('pos_movimientos', 0);
    }

    public function test_rechaza_token_expirado_y_producto_fuera_del_formulario(): void
    {
        [,, $p] = $this->contexto();
        $t = $this->token();
        $this->travel(31)->minutes();
        $this->post(route('pos.conteos.guardar'), ['token' => $t, 'motivo' => 'Prueba', 'cantidades' => [$p->id => 2]])->assertSessionHasErrors('token');
        $this->travelBack();
        $t = $this->token();
        $this->post(route('pos.conteos.guardar'), ['token' => $t, 'motivo' => 'Prueba', 'cantidades' => [9999 => 2]])->assertStatus(422);
        $this->assertDatabaseCount('pos_conteos', 0);
    }

    public function test_otro_negocio_o_usuario_no_puede_reusar_token(): void
    {
        [$cy,$u,$p] = $this->contexto();
        $t = $this->token();
        $otro = Cyber::create(['codigo' => 'OTRO', 'nombre' => 'Otro']);
        $this->post(route('pos.conteos.guardar', ['cyber' => $otro->id]), ['token' => $t, 'motivo' => 'Prueba', 'cantidades' => [$p->id => 2]])->assertForbidden();
        $this->assertDatabaseCount('pos_movimientos', 0);
    }

    public function test_etiquetas_genera_svg_escapa_nombre_y_conserva_codigo(): void
    {
        [,, $p] = $this->contexto();
        $p->update(['nombre' => 'Papel <script>alert(1)</script>']);
        $this->get(route('pos.etiquetas', ['copias' => 2]))->assertOk()->assertSee('<svg', false)->assertSee('ABC-001')->assertDontSee('<script>alert(1)</script>', false)->assertSee('Papel &lt;script&gt;', false);
        $this->get(route('pos.etiquetas', ['copias' => 21]))->assertSessionHasErrors('copias');
        $p->update(['codigo' => 'Código-no-ASCII']);
        $this->get(route('pos.etiquetas'))->assertOk()->assertSee('caracteres ASCII imprimibles');
    }

    public function test_ver_productos_no_autoriza_ajustar_inventario_y_no_filtra_etiquetas_de_otro_negocio(): void
    {
        [$cy,$u,$p] = $this->contexto();
        $otro = Cyber::create(['codigo' => 'OTRO', 'nombre' => 'Otro']);
        PosProducto::create(['cyber_id' => $otro->id, 'nombre' => 'Producto reservado de otro negocio', 'codigo' => 'AJENO', 'precio' => 10, 'activo' => true]);
        $this->withoutMiddleware([CorreoVerificado::class, AceptaTerminos::class]);
        $this->otroAdmin();$u->update(['rol' => 'cyber', 'permisos' => ['pos.productos']]);
        $this->actingAs($u->refresh());
        $this->get(route('pos.etiquetas', ['cyber' => $otro->id]))->assertOk()->assertSee('Papel')->assertDontSee('Producto reservado de otro negocio');
        $this->get(route('pos.conteos.crear'))->assertForbidden();
        $this->postJson(route('pos.conteos.guardar'), [])->assertForbidden();
    }
}
