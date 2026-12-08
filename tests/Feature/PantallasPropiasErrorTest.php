<?php

namespace Tests\Feature;

use App\Models\Cyber;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Las pantallas propias que responden con un código de error (QR en pausa, enlace cerrado…)
 * deben mostrarse tal cual y no cambiarse por la página genérica de error.
 */
class PantallasPropiasErrorTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        // Con al menos un usuario el sistema deja de redirigir al instalador.
        User::create(['usuario' => 'ADMINP', 'email' => 'adminp@example.test', 'name' => 'Admin', 'rol' => 'admin', 'activo' => true, 'password' => 'Prueba123456']);
    }

    private function navegar(): array
    {
        return ['Sec-Fetch-Dest' => 'document', 'Accept' => 'text/html'];
    }

    public function test_qr_en_pausa_muestra_su_propia_pantalla(): void
    {
        Cyber::create(['codigo' => 'PAUSA1', 'nombre' => 'Cyber Pausado', 'activo' => true, 'autoservicio' => false]);

        $this->withHeaders($this->navegar())->get('/a/PAUSA1')
            ->assertStatus(503)
            ->assertSee('Cyber Pausado')
            ->assertDontSee('Estamos en mantenimiento');
    }

    public function test_qr_en_pausa_al_enviar_tambien_muestra_la_pausa(): void
    {
        Cyber::create(['codigo' => 'PAUSA2', 'nombre' => 'Cyber Cerrado', 'activo' => true, 'autoservicio' => false]);

        $this->withHeaders($this->navegar())->post('/a/PAUSA2', [])
            ->assertStatus(503)
            ->assertSee('Cyber Cerrado')
            ->assertDontSee('Estamos en mantenimiento');
    }

    public function test_un_404_comun_sigue_usando_la_pagina_del_sistema(): void
    {
        $this->withHeaders($this->navegar())->get('/a/NOEXISTE')
            ->assertNotFound()
            ->assertSee('No encontramos esa página');
    }
}
