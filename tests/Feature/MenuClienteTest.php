<?php

namespace Tests\Feature;

use App\Models\Cliente;
use App\Models\User;
use App\Support\Menu;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MenuClienteTest extends TestCase
{
    use RefreshDatabase;

    public function test_menu_del_cliente_ordenado_y_mensajes_resaltado(): void
    {
        $u = User::forceCreate(['name' => 'Ana Mora', 'usuario' => 'ANAC', 'email' => 'anac@correo.test', 'password' => bcrypt('Clave12345678'), 'rol' => 'cliente', 'activo' => true, 'email_verified_at' => now()]);
        Cliente::create(['user_id' => $u->id, 'pais' => 'CR', 'tipo_documento' => 'cedula', 'primer_nombre' => 'Ana', 'primer_apellido' => 'Mora', 'activo' => true]);

        $this->withoutMiddleware([\App\Http\Middleware\CorreoVerificado::class, \App\Http\Middleware\AceptaTerminos::class]);
        $menu = Menu::para($u);
        $this->assertSame(['mi-panel', 'chat', 'mi-datos', 'cartas', 'tarjeta', 'postulaciones', 'telegram-cv'], array_slice(array_column($menu, 'id'), 0, 7));
        $this->assertTrue(collect($menu)->firstWhere('id', 'chat')['destacado']);
        $this->assertSame(['Mi currículum', 'Buscar trabajo', 'Herramientas', 'Mi cuenta'], array_column($menu, 'seccion'));

        $this->actingAs($u)->get(route('mi-cv.panel'))->assertOk()
            ->assertSee('jz-menu-destacado')->assertSee('id="jz-chat-tarjeta"', false)->assertSeeInOrder(['Mi panel y mi CV', 'Mensajes y mis trabajos', 'Mi currículum', 'Buscar trabajo', 'Mi cuenta']);
    }
}
