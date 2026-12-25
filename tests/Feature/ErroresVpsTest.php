<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\RegistroVps;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ErroresVpsTest extends TestCase
{
    use RefreshDatabase;

    private string $ruta;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->ruta = sys_get_temp_dir().'/registro-vps-'.uniqid().'.json';
        config(['monitoreo.registro_vps' => $this->ruta]);
        $this->withoutMiddleware([\App\Http\Middleware\CorreoVerificado::class, \App\Http\Middleware\AceptaTerminos::class]);
    }

    protected function tearDown(): void
    {
        @unlink($this->ruta);
        parent::tearDown();
    }

    private function usuario(string $rol): User
    {
        return User::forceCreate(['name' => 'Prueba', 'usuario' => 'U'.$rol, 'email' => $rol.'@correo.test', 'password' => bcrypt('Clave12345678'), 'rol' => $rol, 'activo' => true, 'email_verified_at' => now()]);
    }

    public function test_solo_el_administrador_y_sin_instalar_explica_como(): void
    {
        $this->get(route('admin.errores-vps.index'))->assertRedirect();
        $this->actingAs($this->usuario('cliente'))->get(route('admin.errores-vps.index'))->assertForbidden();
        $this->actingAs($this->usuario('admin'))->get(route('admin.errores-vps.index'))->assertOk()->assertSee('bin/instalar-registro-vps.sh');
    }

    public function test_muestra_filtra_escapa_y_marca_como_visto(): void
    {
        $t = time();
        $e = fn ($id, $cat, $niv, $serv, $msg, $n) => ['id' => $id, 'categoria' => $cat, 'nivel' => $niv, 'servicio' => $serv, 'mensaje' => $msg, 'veces' => $n, 'primera' => $t - 60, 'ultima' => $t, 'dias' => []];
        file_put_contents($this->ruta, json_encode(['version' => 1, 'generado' => $t, 'situacion' => ['reinicio_pendiente' => true, 'servicios_caidos' => [], 'fail2ban' => false, 'cortafuegos' => true], 'eventos' => [
            $e('a1', 'seguridad', 'aviso', 'ssh', 'Intento fallido de entrar por SSH desde 203.0.113.9', 1234),
            $e('b2', 'web', 'error', 'nginx', 'open() "<script>alert(1)</script>" failed', 2),
            $e('c3', 'acceso', 'info', 'ssh', 'Entró por SSH: usuario root desde 198.51.100.7 (llave)', 1),
        ]]));
        $r = new RegistroVps;
        $this->assertSame(1, $r->pendientes());

        $this->actingAs($this->usuario('admin'));
        $this->get(route('admin.errores-vps.index'))->assertOk()->assertSee('203.0.113.9')->assertSee('1,234')->assertSee('El servidor pide reiniciarse')->assertSee('fail2ban')
            ->assertDontSee('<script>alert(1)</script>', false);
        $this->get(route('admin.errores-vps.index', ['categoria' => 'web']))->assertSee('open()')->assertDontSee('Intento fallido de entrar por SSH');
        $this->travel(5)->seconds();
        $this->post(route('admin.errores-vps.visto'))->assertRedirect();
        $this->assertSame(0, (new RegistroVps)->pendientes());
    }

    public function test_un_resumen_danado_no_rompe_la_pagina(): void
    {
        file_put_contents($this->ruta, '{"version":1,"eventos":[1,{"mensaje":[]}]');
        $this->actingAs($this->usuario('admin'))->get(route('admin.errores-vps.index'))->assertOk();
    }
}
