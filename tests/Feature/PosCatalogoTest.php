<?php

namespace Tests\Feature;

use App\Http\Middleware\AceptaTerminos;
use App\Http\Middleware\CorreoVerificado;
use App\Models\Cyber;
use App\Models\Pos\PosConfig;
use App\Models\Pos\PosProducto;
use App\Models\Pos\PosProductoFoto;
use App\Models\User;
use App\Support\Archivos;
use App\Support\Negocios;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** Catálogo en línea (enlace fijo, pedido por WhatsApp), varias fotos por producto y SKU. */
class PosCatalogoTest extends TestCase
{
    use RefreshDatabase;

    private Cyber $cy;
    private User $u;
    private PosConfig $cfg;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware([CorreoVerificado::class, AceptaTerminos::class]);
        $this->cy = Cyber::create(['codigo' => 'TIENDA', 'nombre' => 'Pulpería La Esquina', 'pais' => 'CR', 'perfil_uso' => 'pos', 'modulos' => Negocios::modulos('pos'), 'activo' => true]);
        $this->u = User::create(['usuario' => 'TIENDA', 'name' => 'Marta', 'email' => 't@example.test', 'password' => 'Prueba12345678', 'rol' => 'cyber', 'activo' => true]);
        $this->u->forceFill(['cyber_id' => $this->cy->id])->save();
        $this->cfg = PosConfig::para($this->cy);
    }

    private function publicar(array $extra = []): void
    {
        $this->cfg->update(array_merge(['whatsapp' => '8888 7777', 'catalogo_activo' => true, 'catalogo_slug' => 'pulperia-la-esquina'], $extra));
    }

    public function test_catalogo_publico_muestra_solo_lo_publicado_y_arma_pedido_por_whatsapp(): void
    {
        $this->publicar();
        $a = PosProducto::create(['cyber_id' => $this->cy->id, 'nombre' => 'Arroz 1 kg', 'codigo' => '744100', 'precio' => 1250, 'activo' => true, 'descripcion' => 'Grano entero']);
        PosProducto::create(['cyber_id' => $this->cy->id, 'nombre' => 'Oculto', 'precio' => 1, 'activo' => true, 'en_catalogo' => false]);
        PosProducto::create(['cyber_id' => $this->cy->id, 'nombre' => 'Inactivo', 'precio' => 1, 'activo' => false]);

        $this->get('/tienda/pulperia-la-esquina')->assertOk()->assertSee('Arroz 1 kg')->assertDontSee('Oculto')->assertDontSee('Inactivo')
            ->assertSee("₡1\u{00A0}250", false)->assertSee('50688887777')->assertSee('Enviar pedido por WhatsApp');
        $this->get('/tienda/pulperia-la-esquina?q=arroz')->assertOk()->assertSee('1 producto')->assertSee('Para «arroz»', false);
        $this->get(route('catalogo.producto', ['pulperia-la-esquina', $a->id]))->assertOk()->assertSee('Grano entero')->assertSee('SKU 744100');
    }

    public function test_catalogo_apagado_o_de_otro_negocio_no_se_ve(): void
    {
        $this->publicar(['catalogo_activo' => false]);
        $this->get('/tienda/pulperia-la-esquina')->assertNotFound();
        $this->publicar();
        $otro = Cyber::create(['codigo' => 'OTRA', 'nombre' => 'Otra', 'pais' => 'CR', 'perfil_uso' => 'pos', 'modulos' => Negocios::modulos('pos'), 'activo' => true]);
        $ajeno = PosProducto::create(['cyber_id' => $otro->id, 'nombre' => 'Ajeno', 'precio' => 5, 'activo' => true]);
        $this->get(route('catalogo.producto', ['pulperia-la-esquina', $ajeno->id]))->assertNotFound();
        $this->get(route('catalogo.foto', ['pulperia-la-esquina', $ajeno->id]))->assertNotFound();
    }

    public function test_publicar_desde_configuracion_arma_el_enlace(): void
    {
        $this->actingAs($this->u)->get(route('pos.config'))->assertOk()->assertSee('Catálogo en línea');
        $datos = ['pais' => 'CR', 'moneda' => 'CRC', 'simbolo' => '₡', 'decimales' => 0, 'impuesto_nombre' => 'IVA', 'impuesto_tasa' => 13, 'ancho_tiquete' => 80, 'siguiente_numero' => 1,
            'metodos' => ['efectivo' => ['nombre' => 'Efectivo']], 'catalogo_activo' => 1, 'catalogo_slug' => ''];
        $this->actingAs($this->u)->put(route('pos.config.actualizar'), $datos)->assertSessionHasNoErrors();
        $this->assertSame('pulperia-la-esquina', $this->cfg->fresh()->catalogo_slug);
        $this->actingAs($this->u)->get(route('pos.productos'))->assertSee('Mi catálogo en línea');
        // Dirección inválida
        $this->actingAs($this->u)->put(route('pos.config.actualizar'), ['catalogo_slug' => 'Mi Tienda!'] + $datos)->assertSessionHasErrors('catalogo_slug');
    }

    public function test_varias_fotos_por_producto(): void
    {
        $p = PosProducto::create(['cyber_id' => $this->cy->id, 'nombre' => 'Arroz 1 kg', 'precio' => 1250, 'activo' => true]);
        $disco = Storage::disk(Archivos::DISCO);
        $r1 = 'productos/a.jpg'; $r2 = 'productos/b.jpg'; $r3 = 'productos/c.jpg';
        foreach ([$r1, $r2, $r3] as $r) $disco->put($r, UploadedFile::fake()->image('x.jpg', 20, 20)->getContent());
        $p->update(['foto' => $r1]);
        $f2 = PosProductoFoto::create(['producto_id' => $p->id, 'ruta' => $r2, 'orden' => 1]);
        $f3 = PosProductoFoto::create(['producto_id' => $p->id, 'ruta' => $r3, 'orden' => 2]);

        $this->actingAs($this->u)->get(route('pos.productos.ficha', $p))->assertOk()->assertSee(route('pos.productos.galeria', [$p, $f2], false), false);
        $this->actingAs($this->u)->get(route('pos.productos.galeria', [$p, $f2]))->assertOk();

        // Usar la 2.ª como principal y quitar la 3.ª
        $base = ['tipo' => 'producto', 'nombre' => 'Arroz 1 kg', 'precio' => 1250];
        $this->actingAs($this->u)->put(route('pos.productos.actualizar', $p), $base + ['principal' => $f2->id, 'quitar_fotos' => [$f3->id]])->assertSessionHasNoErrors();
        $p->refresh();
        $this->assertSame($r2, $p->foto);
        $this->assertSame([$r1], $p->fotos()->pluck('ruta')->all());

        // Quitar la principal: la de la galería pasa a serlo
        $this->actingAs($this->u)->put(route('pos.productos.actualizar', $p), $base + ['quitar_foto' => 1])->assertSessionHasNoErrors();
        $p->refresh();
        $this->assertSame($r1, $p->foto);
        $this->assertSame(0, $p->fotos()->count());

        // En el catálogo, la galería es pública solo si el catálogo está publicado
        $this->publicar();
        $this->get(route('catalogo.foto', ['pulperia-la-esquina', $p->id]))->assertOk()->assertHeader('Cache-Control', 'max-age=86400, public');
    }

    public function test_se_llama_sku(): void
    {
        $this->actingAs($this->u)->get(route('pos.productos.crear'))->assertOk()->assertSee('SKU')->assertSee('Mostrar en el catálogo en línea');
        PosProducto::create(['cyber_id' => $this->cy->id, 'nombre' => 'Uno', 'codigo' => 'ABC1', 'precio' => 1, 'activo' => true]);
        $this->actingAs($this->u)->post(route('pos.productos.guardar'), ['tipo' => 'producto', 'nombre' => 'Dos', 'codigo' => 'ABC1', 'precio' => 1])
            ->assertSessionHasErrors('codigo');
        $this->assertStringContainsString('SKU', session('errors')->first('codigo'));
    }

    public function test_catalogo_sale_en_el_menu_y_se_administra(): void
    {
        $this->actingAs($this->u)->get(route('pos.panel'))->assertOk()->assertSee(route('pos.catalogo'), false)->assertSee('Catálogo en línea');
        $this->actingAs($this->u)->get(route('pos.catalogo'))->assertOk()->assertSee('Su catálogo está apagado');

        $this->actingAs($this->u)->put(route('pos.catalogo.guardar'), ['catalogo_activo' => 1, 'catalogo_slug' => ''])->assertSessionHasNoErrors();
        $cfg = $this->cfg->fresh();
        $this->assertTrue($cfg->catalogo_activo);
        $this->assertSame('pulperia-la-esquina', $cfg->catalogo_slug);
        $this->actingAs($this->u)->get(route('pos.catalogo'))->assertOk()->assertSee('Su catálogo está publicado')->assertSee(route('catalogo.ver', 'pulperia-la-esquina'));

        $p = PosProducto::create(['cyber_id' => $this->cy->id, 'nombre' => 'Arroz', 'precio' => 1, 'activo' => true]);
        $this->actingAs($this->u)->patchJson(route('pos.catalogo.producto', $p), ['en_catalogo' => false])->assertOk()->assertJson(['en_catalogo' => false]);
        $this->get('/tienda/pulperia-la-esquina')->assertOk()->assertDontSee('Arroz');

        // Un cajero ve el menú pero no puede cambiar los ajustes
        $cajero = User::create(['usuario' => 'CAJ', 'name' => 'Cajero', 'email' => 'c@example.test', 'password' => 'clave-segura', 'rol' => 'cyber', 'cyber_id' => $this->cy->id, 'activo' => true, 'permisos' => ['pos.vender']]);
        $this->actingAs($cajero)->put(route('pos.catalogo.guardar'), ['catalogo_activo' => 0])->assertForbidden();
    }

    public function test_enlace_robusto_y_pagina_clara_si_no_esta_disponible(): void
    {
        $this->publicar(['catalogo_activo' => false]);
        $this->get('/tienda/pulperia-la-esquina')->assertNotFound()->assertSee('El catálogo está apagado por ahora')->assertDontSee('Ir a publicarlo');
        $this->actingAs($this->u)->get('/tienda/pulperia-la-esquina')->assertNotFound()->assertSee('Ir a publicarlo');
        $this->get('/tienda/otra-cosa')->assertNotFound()->assertSee('No encontramos este catálogo');
        $this->publicar();
        $this->get('/tienda/Pulperia-La-Esquina')->assertRedirect('/tienda/pulperia-la-esquina');
        $this->get('/tienda/pulperia-la-esquina')->assertOk()->assertSee('Catálogo en línea')->assertSee('Compartir');
    }

    public function test_sms_de_pichingas_lleva_titulo(): void
    {
        $sms = \App\Support\Reciclaje\Sms::pichingas(now(), 'Juan Pérez');
        $this->assertStringStartsWith('🧴 *ENVASES PLÁSTICOS LAVADOS (PICHINGAS)*', $sms);
        $this->assertStringContainsString('👤 Lavó: *JUAN PÉREZ*', $sms);
    }
}
