<?php

namespace Tests\Feature;

use App\Http\Middleware\AceptaTerminos;
use App\Http\Middleware\CorreoVerificado;
use App\Models\Cyber;
use App\Models\Reciclaje\Carga;
use App\Models\Reciclaje\CargaBloqueItem;
use App\Models\User;
use App\Support\Reciclaje;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

/** Carga de viajes: pantalla en pasos (productos → registrar → bloques), registro único con «Deshacer» y PDF con los productos. */
class ReciclajeCargaTest extends TestCase
{
    use RefreshDatabase;

    private User $jefe;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware([CorreoVerificado::class, AceptaTerminos::class]);
        $rec = Cyber::create(['codigo' => 'REI', 'nombre' => 'Reciclaje de Envases Industriales', 'modulos' => array_keys(Reciclaje::MODULOS)]);
        $s = Str::random(8);
        $this->jefe = User::create(['usuario' => 'BERNY'.$s, 'email' => $s.'@example.test', 'name' => 'Berny Rodríguez', 'password' => 'Prueba12345678', 'rol' => 'cyber', 'activo' => true]);
        $this->jefe->forceFill(['cyber_id' => $rec->id])->save();
    }

    protected function tearDown(): void
    {
        Reciclaje::usar(null);
        parent::tearDown();
    }

    public function test_registrar_en_pasos_con_deshacer(): void
    {
        $this->actingAs($this->jefe);
        $this->post(route('reciclaje.cargas.store'), ['titulo' => 'Viaje a Limón', 'fecha' => now()->toDateString()])->assertSessionHasNoErrors();
        $carga = Carga::withoutGlobalScopes()->firstOrFail();

        // Sin productos: el paso 2 avisa que primero hay que agregarlos.
        $this->get(route('reciclaje.cargas.show', $carga))->assertOk()
            ->assertSee('Productos del viaje')->assertSee('Primero agregue los productos')->assertSee('Disponible cuando agregue al menos un producto');

        $this->post(route('reciclaje.cargas.productos.store', $carga), ['nombre' => 'Estañón azul', 'descripcion' => '200 L'])->assertSessionHasNoErrors();
        $this->post(route('reciclaje.cargas.productos.store', $carga), ['nombre' => 'Pichinga 5 gl'])->assertSessionHasNoErrors();
        [$estanon, $pichinga] = $carga->productos()->withoutGlobalScopes()->orderBy('id')->get()->all();

        // Sin bloques: «Nuevo bloque» se crea solo al registrar.
        $this->post(route('reciclaje.cargas.registrar', $carga), ['bloque' => 'nuevo', 'carga_producto_id' => $estanon->id, 'cantidad' => 40])
            ->assertSessionHasNoErrors()->assertSessionHas('carga_ultimo')->assertSessionMissing('ok');
        $b1 = $carga->bloques()->withoutGlobalScopes()->firstOrFail();
        $this->post(route('reciclaje.cargas.registrar', $carga), ['bloque' => (string) $b1->id, 'carga_producto_id' => $pichinga->id, 'cantidad' => 12, 'comentario' => 'Con tapa'])->assertSessionHasNoErrors();
        $this->post(route('reciclaje.cargas.registrar', $carga), ['bloque' => 'nuevo', 'carga_producto_id' => $estanon->id, 'cantidad' => 5])->assertSessionHasNoErrors();
        $this->assertSame(2, $carga->bloques()->withoutGlobalScopes()->count());

        // Un error al escribir: «Deshacer» quita solo el último registro.
        $this->post(route('reciclaje.cargas.registrar', $carga), ['bloque' => (string) $b1->id, 'carga_producto_id' => $estanon->id, 'cantidad' => 999]);
        $ultimo = CargaBloqueItem::withoutGlobalScopes()->latest('id')->firstOrFail();
        $this->get(route('reciclaje.cargas.show', $carga))->assertSee('Registrado:')->assertSee('999 × Estañón azul', false)->assertSee('Deshacer');
        $this->delete(route('reciclaje.cargas.items.destroy', [$carga, $ultimo->bloque_id, $ultimo]))->assertSessionHasNoErrors();
        $this->assertSame(57, (int) CargaBloqueItem::withoutGlobalScopes()->sum('cantidad'));

        // Validaciones claras.
        $this->post(route('reciclaje.cargas.registrar', $carga), ['bloque' => (string) $b1->id, 'cantidad' => 3])->assertSessionHasErrors(['carga_producto_id' => 'Toque el producto que está cargando.']);
        $this->post(route('reciclaje.cargas.registrar', $carga), ['bloque' => '999999', 'carga_producto_id' => $estanon->id, 'cantidad' => 3])->assertNotFound();

        $this->get(route('reciclaje.cargas.show', $carga))->assertOk()
            ->assertSeeInOrder(['Productos del viaje', 'Registrar lo que se carga', 'Bloques de estiba', 'Total del viaje'])
            ->assertSee('Bloque 02 (actual)')->assertSee('Nuevo bloque 03');

        // El PDF lleva los productos cargados (vista que arma Chromium).
        Reciclaje::usar($this->jefe->cyber);
        $carga = Carga::firstOrFail();
        $carga->load(['productos', 'bloques.items.producto', 'bloques.items.creador', 'bloques.creador', 'creador', 'finalizador', 'restaurador']);
        $html = view('reciclaje.pdf.carga', ['carga' => $carga, 'totales' => $carga->resumenProductos(), 'perfil' => \App\Models\Reciclaje\PerfilNegocio::actual(), 'modo' => 'general'])->render();
        $this->assertStringContainsString('Estañón azul', $html);
        $this->assertStringContainsString('Pichinga 5 gl', $html);
        $this->assertStringContainsString('TOTAL CARGADO', $html);
        $this->assertMatchesRegularExpression('/>\s*45\s*</', $html); // 40 + 5 de estañón
        $this->assertStringContainsString('Con tapa', $html);

        // Cerrada: sin formulario de registro.
        Reciclaje::usar(null);
        $this->post(route('reciclaje.cargas.finalizar', $carga));
        $this->get(route('reciclaje.cargas.show', $carga))->assertOk()->assertDontSee('Registrar lo que se carga')->assertSee('Carga cerrada');
        $this->post(route('reciclaje.cargas.registrar', $carga), ['bloque' => (string) $b1->id, 'carga_producto_id' => $estanon->id, 'cantidad' => 1])->assertSessionHasErrors();
    }
}
