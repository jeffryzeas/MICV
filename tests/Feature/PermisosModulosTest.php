<?php

namespace Tests\Feature;

use App\Models\Cliente;
use App\Models\Cyber;
use App\Models\Nota;
use App\Models\User;
use App\Support\Menu;
use App\Support\ModulosCliente;
use App\Support\Negocios;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class PermisosModulosTest extends TestCase
{
    use RefreshDatabase;

    private int $n = 0;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware([\App\Http\Middleware\CorreoVerificado::class, \App\Http\Middleware\AceptaTerminos::class]);
    }

    private function u(string $rol, array $x = []): User
    {
        $this->n++;

        return User::forceCreate($x + ['name' => 'U'.$this->n, 'usuario' => 'PM'.$this->n, 'email' => "pm{$this->n}@x.test", 'password' => 'Prueba12345678', 'rol' => $rol, 'activo' => true, 'email_verified_at' => now()]);
    }

    private function cliente(array $x = []): User
    {
        $u = $this->u('cliente', $x);
        Cliente::create(['primer_nombre' => 'Ana', 'primer_apellido' => 'Ruiz', 'user_id' => $u->id, 'pais' => 'NI', 'activo' => true]);

        return $u;
    }

    public function test_el_ultimo_administrador_no_se_puede_quitar_por_ningun_camino(): void
    {
        $a = $this->u('admin');
        foreach ([fn () => $a->fresh()->update(['rol' => 'cyber']), fn () => $a->fresh()->update(['activo' => false]), fn () => $a->fresh()->delete()] as $k => $f) {
            try {
                $f();
                $this->fail("El camino $k dejó el sistema sin administrador.");
            } catch (ValidationException) {
            }
            $this->assertSame(1, User::where('rol', 'admin')->where('activo', true)->count());
        }
        // Con otro administrador activo sí se puede, pero nadie se degrada a sí mismo.
        $b = $this->u('admin');
        $datos = ['name' => $a->name, 'usuario' => $a->usuario, 'email' => $a->email, 'rol' => 'cyber', 'cyber_id' => $this->negocio()->id, 'perfil_acceso' => 'encargado', 'activo' => 1];
        $this->actingAs($a)->put(route('admin.usuarios.update', $a), $datos)->assertSessionHasErrors('rol');
        $this->actingAs($b)->put(route('admin.usuarios.update', $a), $datos)->assertSessionHasNoErrors();
        $this->assertSame('cyber', $a->refresh()->rol);
    }

    private function negocio(?array $modulos = null, string $perfil = 'integral'): Cyber
    {
        return Cyber::create(['codigo' => 'N'.(++$this->n), 'nombre' => 'Negocio '.$this->n, 'pais' => 'NI', 'perfil_uso' => $perfil, 'modulos' => $modulos, 'activo' => true]);
    }

    public function test_un_negocio_con_personal_no_se_queda_sin_encargado(): void
    {
        $c = $this->negocio();
        $e = $this->u('cyber', ['cyber_id' => $c->id]);
        $caj = $this->u('cyber', ['cyber_id' => $c->id, 'encargado_id' => $e->id, 'permisos' => ['pos.vender']]);
        $this->expectNotToPerformAssertions();
        try {
            $e->update(['activo' => false]);
            $this->fail('Se quedó sin encargado.');
        } catch (ValidationException) {
        }
        $caj->update(['activo' => false]);
        $e->refresh()->update(['activo' => false]); // sin personal activo ya se puede
    }

    public function test_admin_enciende_y_apaga_cada_modulo_del_negocio(): void
    {
        $admin = $this->u('admin');
        $c = $this->negocio();
        $datos = ['codigo' => $c->codigo, 'nombre' => $c->nombre, 'tipo_negocio' => 'cyber', 'naturaleza' => 'natural', 'pais' => 'NI', 'perfil_uso' => 'integral', 'color_primario' => '#0B3C74', 'color_secundario' => '#C9971F', 'activo' => 1, 'modulos_enviados' => 1];
        $this->actingAs($admin)->get(route('admin.cybers.edit', $c))->assertOk()->assertSee('Módulos de iglesia');
        $this->actingAs($admin)->put(route('admin.cybers.update', $c), $datos + ['modulos' => ['clientes', 'pos', 'notas'], 'modulos_iglesia' => ['igl_actas']])->assertSessionHasNoErrors();
        $this->assertEqualsCanonicalizing(['clientes', 'pos', 'notas', 'igl_actas'], $c->refresh()->modulos);
        $this->actingAs($admin)->put(route('admin.cybers.update', $c), $datos)->assertSessionHasErrors('modulos');

        $u = $this->u('cyber', ['cyber_id' => $c->id]);
        $this->actingAs($u)->get(route('notas.index'))->assertOk();
        $this->actingAs($u)->get(route('cartas.index'))->assertForbidden();
        $c->update(['modulos' => ['clientes', 'pos']]);
        $this->actingAs($u->fresh())->get(route('notas.index'))->assertForbidden();
        $this->assertNotContains('notas', array_column(Menu::para($u->fresh()), 'id'));
    }

    public function test_cada_modulo_del_cliente_se_da_o_se_quita(): void
    {
        $u = $this->cliente();
        $this->actingAs($u)->get(route('cartas.index'))->assertOk();
        $this->actingAs($u)->get(route('mi-cv.panel'))->assertOk()->assertSee('Mis cartas');
        $admin = $this->u('admin');
        $this->actingAs($admin)->put(route('admin.usuarios.update', $u), ['name' => $u->name, 'usuario' => $u->usuario, 'email' => $u->email, 'rol' => 'cliente', 'activo' => 1, 'edicion_cliente_enviada' => 1, 'edicion_cliente' => ['datos'],
            'modulos_cliente_enviados' => 1, 'modulos_cliente' => ['tarjetas', 'notas']])->assertSessionHasNoErrors();
        $u->refresh();
        $this->assertSame(['tarjetas', 'notas'], ModulosCliente::de($u));
        $this->actingAs($u)->get(route('cartas.index'))->assertForbidden();
        $this->actingAs($u)->get(route('chat.index'))->assertForbidden();
        $this->actingAs($u)->get(route('postulaciones.index'))->assertForbidden();
        $this->actingAs($u)->get(route('notas.index'))->assertOk();
        $this->actingAs($u)->get(route('mi-cv.panel'))->assertOk()->assertDontSee('Mis cartas')->assertSee('Mi tarjeta');
        // Su ficha y su cuenta siempre quedan disponibles.
        $this->actingAs($u)->get(route('mi-cv.editar'))->assertOk();
        $this->actingAs($u)->get(route('mi-cuenta.mostrar'))->assertOk();
        // PDF estaba apagado en general y se le puede dar a una sola persona.
        $u->update(['modulos_cliente' => ['pdf']]);
        $this->assertTrue(\App\Support\HerramientasPdf::puedeUsar($u->fresh()));
    }

    public function test_notas_privadas_cifradas_con_papelera_y_recordatorio(): void
    {
        $a = $this->u('admin');
        $b = $this->cliente();
        $r = $this->actingAs($b)->postJson(route('notas.guardar'), ['titulo' => 'NotaPrivada77', 'texto' => 'Secreto', 'lista' => [['t' => 'Arroz', 'ok' => false], ['t' => '  ']], 'color' => 'verde', 'recordar' => now()->subDay()->format('Y-m-d\TH:i')])->assertCreated()->json('nota');
        $this->assertCount(1, $r['lista']);
        $this->assertTrue($r['vencido']);
        $this->assertStringNotContainsString('Secreto', json_encode(\DB::table('notas')->first()));
        $this->assertSame(1, Nota::recordatorios($b->id));
        $this->patchJson(route('notas.marcar', $r['id']), ['visto' => true, 'hecho' => 0])->assertOk()->assertJsonPath('nota.lista.0.ok', true)->assertJsonPath('nota.vencido', false);
        // Ni el administrador ve ni toca las notas de otro.
        $this->actingAs($a)->get(route('notas.index'))->assertOk()->assertDontSee('NotaPrivada77');
        $this->actingAs($a)->putJson(route('notas.actualizar', $r['id']), ['titulo' => 'x'])->assertNotFound();
        $this->actingAs($b)->deleteJson(route('notas.borrar', $r['id']))->assertOk()->assertJsonPath('nota.borrada', true);
        $this->postJson(route('notas.restaurar', $r['id']))->assertOk()->assertJsonPath('nota.borrada', false);
        $this->deleteJson(route('notas.borrar', $r['id']));
        $this->deleteJson(route('notas.borrar', $r['id']))->assertOk()->assertJsonPath('nota', null);
        $this->assertSame(0, Nota::withTrashed()->count());
        $this->postJson(route('notas.guardar'), ['titulo' => ' '])->assertStatus(422);
    }

    public function test_la_migracion_no_le_quita_nada_a_los_negocios_que_ya_estaban(): void
    {
        $c = $this->negocio(['clientes', 'cv']);
        $u = $this->u('cyber', ['cyber_id' => $c->id, 'permisos' => ['cv']]);
        (require database_path('migrations/2026_12_25_000001_modulos_y_notas.php'))->up();
        $this->assertSame(['clientes', 'cv', 'notas', 'pdf', 'nasa'], $c->refresh()->modulos);
        $this->assertSame(['cv', 'notas'], $u->refresh()->permisos);
        $this->assertContains('notas', Negocios::modulos('pos'));
    }
}
