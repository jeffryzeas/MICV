<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LimiteDriverTest extends TestCase
{
    use RefreshDatabase;

    public function test_el_driver_aguanta_muchas_fotos_sin_frenarse(): void
    {
        $u = User::forceCreate(['name' => 'Jefe', 'usuario' => 'JEFE', 'email' => 'jefe@correo.test', 'password' => bcrypt('Clave12345678'), 'rol' => 'admin', 'activo' => true, 'email_verified_at' => now()]);
        $this->withoutMiddleware([\App\Http\Middleware\CorreoVerificado::class, \App\Http\Middleware\AceptaTerminos::class])->actingAs($u);
        for ($i = 0; $i < 260; $i++) {
            $this->getJson(route('driver.lista'))->assertOk();
        }
        // El resto del sistema conserva su tope y no lo gasta el Driver.
        $this->get(route('dashboard'))->assertOk()->assertHeader('X-RateLimit-Limit', 240);
    }
}
