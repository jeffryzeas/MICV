<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ExampleTest extends TestCase
{
    use RefreshDatabase;

    public function test_sin_administrador_la_raiz_lleva_al_instalador(): void
    {
        $this->get('/')->assertRedirect('/instalar');
    }

    public function test_con_administrador_la_raiz_muestra_el_inicio_de_sesion(): void
    {
        User::create(['usuario' => 'ADMIN', 'name' => 'Administrador', 'email' => 'admin@example.test', 'password' => 'Prueba123456', 'rol' => 'admin', 'activo' => true]);

        $this->get('/')->assertOk()->assertSee('Iniciar', false);
    }
}
