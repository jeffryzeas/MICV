<?php

namespace Tests\Feature;

use App\Http\Middleware\AceptaTerminos;
use App\Http\Middleware\CorreoVerificado;
use App\Models\Configuracion;
use App\Models\Cyber;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ModulosListadoTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware([AceptaTerminos::class, CorreoVerificado::class]);
        $u = User::create(['usuario' => 'EMPRESA', 'name' => 'Admin', 'email' => 'empresa@example.test', 'rol' => 'admin', 'activo' => true, 'password' => 'Prueba123456']);
        $this->actingAs($u);
        Configuracion::actual();
    }

    public function test_solicitudes_y_tiktok_abren_listado_y_formulario_solo_al_registrar(): void
    {
        $this->get(route('solicitudes-cv.index'))->assertOk()->assertSee('Registrar solicitud')->assertDontSee('id="enlace-etiqueta"', false);
        $this->get(route('solicitudes-cv.nuevo'))->assertOk()->assertSee('id="enlace-etiqueta"', false)->assertDontSee('<table', false);
        $this->get(route('admin.tiktok.index'))->assertOk()->assertDontSee('id="tt-usuario"', false);
        $this->get(route('admin.tiktok.nuevo'))->assertOk()->assertSee('id="tt-usuario"', false)->assertDontSee('<table', false);
    }

    public function test_bloqueos_y_proveedores_no_muestran_alta_al_lado_del_listado(): void
    {
        $this->get(route('admin.bloqueos.index'))->assertOk()->assertDontSee('name="numero"', false);
        $this->get(route('admin.bloqueos.nuevo'))->assertOk()->assertSee('name="numero"', false);
        $cy = Cyber::create(['codigo' => 'ENT', 'nombre' => 'Negocio', 'activo' => true]);
        $this->get(route('pos.proveedores', ['cyber' => $cy->id]))->assertOk()->assertDontSee('id="fProv"', false)->assertSee('<table', false);
        $this->get(route('pos.proveedores.crear', ['cyber' => $cy->id]))->assertOk()->assertSee('id="fProv"', false)->assertDontSee('<table', false);
    }

    public function test_submenu_de_acciones_permite_encontrar_historial_cuenta_y_nuevo_envio(): void
    {
        $this->get(route('admin.telegram-cv.index'))->assertOk()->assertSee('Acciones')->assertSee('Configurar cuenta de Telegram')->assertSee('Historial de envíos');
        $this->get(route('postulaciones.index'))->assertOk()->assertSee('Empresas destinatarias')->assertSee('Configurar Gmail');
    }
}
