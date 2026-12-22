<?php

namespace Tests\Feature;

use App\Http\Middleware\AceptaTerminos;
use App\Http\Middleware\CorreoVerificado;
use App\Models\Cliente;
use App\Models\Cyber;
use App\Models\Pos\PosCuenta;
use App\Models\User;
use App\Support\Menu;
use App\Support\Negocios;
use App\Support\Reciclaje;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

/** Negocios «solo punto de venta»: clientes de facturación, menú y panel propios; recicladora sin grupo en el menú. */
class PosNegocioTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware([CorreoVerificado::class, AceptaTerminos::class]);
    }

    protected function tearDown(): void
    {
        Reciclaje::usar(null);
        parent::tearDown();
    }

    private function negocio(string $perfil, array $extra = []): array
    {
        $c = Cyber::create(['codigo' => Str::upper(Str::random(6)), 'nombre' => 'Pulpería La Esquina', 'pais' => 'CR', 'perfil_uso' => $perfil,
            'modulos' => array_merge(Negocios::modulos($perfil), $extra), 'activo' => true]);
        $s = Str::random(8);
        $u = User::create(['usuario' => 'U'.$s, 'email' => $s.'@example.test', 'name' => 'Doña Marta', 'password' => 'Prueba12345678', 'rol' => 'cyber', 'activo' => true]);
        $u->forceFill(['cyber_id' => $c->id])->save();

        return [$c, $u->fresh()];
    }

    public function test_menu_y_panel_propios_sin_cv(): void
    {
        [$c, $u] = $this->negocio('pos');
        $this->assertTrue($c->esSoloPos());
        $ids = collect(Menu::para($u))->flatMap(fn ($i) => array_merge([$i['id']], array_column($i['hijos'] ?? [], 'id')))->all();
        foreach (['pos-panel', 'pos-vender', 'clientes', 'pos-cuentas', 'pos-productos', 'pos-config'] as $id) {
            $this->assertContains($id, $ids);
        }
        foreach (['tarjetas', 'cartas', 'fotos', 'clientes-importar', 'postulaciones', 'cumpleanos', 'autoservicio'] as $id) {
            $this->assertNotContains($id, $ids);
        }
        $this->actingAs($u)->get(route('dashboard'))->assertRedirect(route('pos.panel'));
        $this->actingAs($u)->get(route('pos.productos'))->assertOk()->assertDontSee('Agregar servicios de cyber');

        // Un cyber de CV no cambia.
        [$cv, $ana] = $this->negocio('integral');
        $this->assertFalse($cv->fresh()->esSoloPos());
        $this->actingAs($ana)->get(route('clientes.create'))->assertOk()->assertDontSee('¿Quién es el cliente?');
    }

    public function test_clientes_de_facturacion(): void
    {
        [$c, $u] = $this->negocio('pos');
        $this->actingAs($u)->get(route('clientes.create'))->assertOk()->assertSee('¿Quién es el cliente?')->assertSee('Cédula jurídica')->assertDontSee('Perfil profesional');

        // Empresa: razón social larga, sin apellidos, con límite de crédito.
        $this->actingAs($u)->post(route('clientes.store'), [
            'tipo_persona' => 'juridica', 'primer_nombre' => 'Distribuidora Centroamericana de Envases y Empaques El Sol Sociedad Anónima',
            'primer_apellido' => 'ignorado', 'nombre_comercial' => 'El Sol', 'contacto_nombre' => 'Luis Mora',
            'tipo_documento' => 'juridica', 'numero_documento' => '3-101-123456', 'telefono_codigo_pais' => '+506', 'telefono' => '8765 4321',
            'telefono_whatsapp' => '1', 'correo' => 'Compras@ElSol.test', 'credito_limite' => '50000',
        ])->assertSessionHasNoErrors();
        $e = Cliente::where('nombre_comercial', 'El Sol')->firstOrFail();
        $this->assertNull($e->primer_apellido);
        $this->assertSame('3101123456', $e->numero_documento);
        $this->assertSame('3-101-123456', $e->documentoFormateado());
        $this->assertSame('compras@elsol.test', $e->correo);
        $this->assertTrue($e->cybers->contains($c));
        $this->assertSame('50000.00', (string) PosCuenta::where('cliente_id', $e->id)->value('limite'));

        // Persona: «Guardar y vender» lleva al punto de venta con el cliente elegido.
        $this->actingAs($u)->post(route('clientes.store'), ['tipo_persona' => 'fisica', 'primer_nombre' => 'Ana', 'primer_apellido' => 'Mora', 'despues' => 'vender'])
            ->assertRedirect(route('pos.vender', ['cliente' => Cliente::latest('id')->value('id')]));
        $this->actingAs($u)->post(route('clientes.store'), ['tipo_persona' => 'fisica'])->assertSessionHasErrors(['primer_nombre' => 'Escriba el nombre del cliente.']);

        PosCuenta::where('cliente_id', $e->id)->update(['saldo' => 12500]);
        $this->actingAs($u)->get(route('clientes.index'))->assertOk()->assertSee('Distribuidora Centroamericana')->assertSee('Ana Mora')->assertSee('Total por cobrar');
        $this->actingAs($u)->get(route('clientes.index', ['filtro' => 'deben']))->assertOk()->assertSee('Distribuidora Centroamericana')->assertDontSee('Ana Mora');
        $this->actingAs($u)->get(route('clientes.index', ['q' => '3101123']))->assertSee('El Sol')->assertDontSee('Ana Mora');
        $this->actingAs($u)->get(route('clientes.show', $e))->assertOk()->assertSee('Luis Mora')->assertSee('Registrar abono')->assertSee('wa.me/50687654321', false);
        $this->actingAs($u)->get(route('clientes.edit', $e))->assertOk()->assertSee('El Sol');
        $this->actingAs($u)->put(route('clientes.update', $e), ['tipo_persona' => 'juridica', 'primer_nombre' => 'El Sol S.A.', 'credito_limite' => ''])->assertRedirect(route('clientes.show', $e));
        $this->assertSame('El Sol S.A.', $e->fresh()->primer_nombre);
        $this->assertNull(PosCuenta::where('cliente_id', $e->id)->value('limite'));

        // Otro negocio no ve a estos clientes.
        [, $otro] = $this->negocio('pos');
        $this->actingAs($otro)->get(route('clientes.show', $e))->assertForbidden();
    }

    public function test_son_los_mismos_clientes_de_micv(): void
    {
        [$c, $u] = $this->negocio('pos');
        // Misma validación de documentos que el CV.
        $this->actingAs($u)->post(route('clientes.store'), ['tipo_persona' => 'fisica', 'primer_nombre' => 'Ana', 'tipo_documento' => 'cedula_cr', 'numero_documento' => '123'])
            ->assertSessionHasErrors('numero_documento');
        $this->actingAs($u)->post(route('clientes.store'), ['tipo_persona' => 'fisica', 'primer_nombre' => 'Ana', 'tipo_documento' => 'juridica', 'numero_documento' => '3101123456'])
            ->assertSessionHasErrors(['tipo_documento' => 'La cédula jurídica es solo para empresas.']);
        $this->actingAs($u)->post(route('clientes.store'), ['tipo_persona' => 'fisica', 'primer_nombre' => 'Ana', 'primer_apellido' => 'Mora', 'tipo_documento' => 'cedula_cr', 'numero_documento' => '1-0234-0567', 'telefono' => '8888 1111'])
            ->assertSessionHasNoErrors();
        $ana = Cliente::where('numero_documento', '102340567')->firstOrFail();
        $this->assertSame('cedula_cr', $ana->tipo_documento);
        $this->assertSame('CR', $ana->pais);

        // Ya estaba en MiCV (otro negocio la registró): no se duplica, queda como cliente de los dos y solo se completa lo vacío.
        [$c2, $u2] = $this->negocio('pos');
        $this->actingAs($u2)->post(route('clientes.store'), ['tipo_persona' => 'fisica', 'primer_nombre' => 'Otra', 'tipo_documento' => 'cedula_cr', 'numero_documento' => '102340567', 'correo' => 'ana@example.test'])
            ->assertSessionHas('mensaje', fn ($m) => str_contains($m, 'ya estaba en MiCV'));
        $this->assertSame(1, Cliente::where('numero_documento', '102340567')->count());
        $ana->refresh();
        $this->assertSame('Ana', $ana->primer_nombre);
        $this->assertSame('ana@example.test', $ana->correo);
        $this->assertEqualsCanonicalizing([$c->id, $c2->id], $ana->cybers->pluck('id')->all());

        // El administrador la ve en sus clientes y con la ficha de CV de siempre (para hacerle el CV).
        $admin = User::create(['usuario' => 'ADM'.Str::random(4), 'email' => Str::random(6).'@example.test', 'name' => 'Admin', 'password' => 'Prueba12345678', 'rol' => 'admin', 'activo' => true]);
        $this->actingAs($admin)->get(route('clientes.index'))->assertOk()->assertSee('Ana');
        $this->actingAs($admin)->get(route('clientes.show', $ana))->assertOk()->assertDontSee('Últimas compras');
        $this->actingAs($admin)->get(route('clientes.edit', $ana))->assertOk()->assertDontSee('¿Quién es el cliente?');
        // Un cyber de CV al que se le pase también la ve como ficha de CV.
        [$cv, $ana2] = $this->negocio('integral');
        $ana->cybers()->syncWithoutDetaching([$cv->id]);
        $this->actingAs($ana2)->get(route('clientes.show', $ana))->assertOk()->assertDontSee('Últimas compras');
    }

    public function test_empresas_no_pasan_a_micv(): void
    {
        [$c, $u] = $this->negocio('pos');
        $this->actingAs($u)->post(route('clientes.store'), ['tipo_persona' => 'juridica', 'primer_nombre' => 'Distribuidora El Sol S.A.', 'tipo_documento' => 'juridica', 'numero_documento' => '3101123456'])
            ->assertSessionHasNoErrors();
        $empresa = Cliente::where('numero_documento', '3101123456')->firstOrFail();
        $this->assertTrue($empresa->esEmpresa());
        // El negocio sí la ve como su cliente de facturación
        $this->actingAs($u)->get(route('clientes.index'))->assertOk()->assertSee('Distribuidora El Sol');

        // El administrador no la ve en MiCV ni puede hacerle CV
        $admin = User::create(['usuario' => 'ADM'.Str::random(4), 'email' => Str::random(6).'@example.test', 'name' => 'Admin', 'password' => 'Prueba12345678', 'rol' => 'admin', 'activo' => true]);
        $this->actingAs($admin)->get(route('clientes.index'))->assertOk()->assertDontSee('Distribuidora El Sol');
        $this->actingAs($admin)->get(route('clientes.show', $empresa))->assertRedirect(route('clientes.index'));
        $this->actingAs($admin)->get(route('cv.pdf', $empresa))->assertNotFound();
        $this->assertSame(0, Cliente::personas()->whereKey($empresa->id)->count());
    }

    public function test_recicladora_ve_sus_modulos_sin_grupo_y_el_admin_agrupados(): void
    {
        [$rec, $u] = $this->negocio('reciclaje', array_keys(Reciclaje::MODULOS));
        Reciclaje::usar(null);
        $this->actingAs($u);
        $menu = Menu::para($u);
        $ids = array_column($menu, 'id');
        $this->assertNotContains('reciclaje', $ids);
        $this->assertContains('rec-boletas', $ids);
        $this->assertNotContains('dashboard', $ids);
        $this->assertSame('Panel', $menu[array_search('rec-inicio', $ids, true)]['label']);

        $admin = User::create(['usuario' => 'ADM'.Str::random(4), 'email' => Str::random(6).'@example.test', 'name' => 'Admin', 'password' => 'Prueba12345678', 'rol' => 'admin', 'activo' => true]);
        $this->actingAs($admin);
        Reciclaje::usar($rec);
        $this->assertContains('reciclaje', array_column(Menu::para($admin), 'id'));
    }
}
