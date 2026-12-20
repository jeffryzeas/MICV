<?php

namespace Tests\Feature;

use App\Http\Middleware\AceptaTerminos;
use App\Http\Middleware\CorreoVerificado;
use App\Models\Cliente;
use App\Models\Tarjeta;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Ruta de navegación «Inicio › Clientes › Juan › Editar» y dirección real en las tarjetas. */
class MigasTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private Cliente $c;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware([CorreoVerificado::class, AceptaTerminos::class]);
        $this->admin = User::create(['usuario' => 'ADMINMIG', 'name' => 'Admin', 'email' => 'admin-mig@example.test', 'password' => 'Prueba12345678', 'rol' => 'admin', 'activo' => true]);
        $this->c = Cliente::create(['pais' => 'CR', 'tipo_documento' => 'cedula', 'numero_documento' => '109990999', 'primer_nombre' => 'Ana', 'primer_apellido' => 'López',
            'sexo' => 'F', 'nacionalidad' => 'Costarricense', 'pais_nacimiento' => 'CR', 'activo' => true,
            'municipio_nacimiento' => 'Liberia', 'departamento_nacimiento' => 'Guanacaste', 'direccion' => 'San Nicolás, Cartago, 200 m norte de la iglesia']);
    }

    /** Las migas como texto: «Inicio › Clientes › *Actual» (* = página actual, sin enlace). */
    private function migas(string $url): string
    {
        $html = $this->actingAs($this->admin)->get($url)->assertOk()->getContent();
        if (!preg_match('#<nav class="jz-migas"[^>]*>(.*?)</nav>#s', $html, $m)) {
            return '';
        }
        preg_match_all('#<a href="([^"]+)">(?:<svg.*?</svg>)?([^<]+)</a>|<span class="actual"[^>]*>(?:<svg.*?</svg>)?([^<]+)</span>|<span>([^<]+)</span>#s', $m[1], $p, PREG_SET_ORDER);

        return implode(' › ', array_map(fn ($x) => html_entity_decode(trim(($x[3] ?? '') !== '' ? '*'.$x[3] : (($x[4] ?? '') !== '' ? $x[4] : $x[2]))), $p));
    }

    public function test_ruta_de_navegacion_por_niveles_para_poder_regresar(): void
    {
        $this->assertSame('*Inicio', $this->migas(route('dashboard')));
        $this->assertStringStartsWith('Inicio › *Clientes', $this->migas(route('clientes.index')));
        $this->assertMatchesRegularExpression('/^Inicio › Clientes[^›]* › \*Registrar cliente$/', $this->migas(route('clientes.create')));
        $this->assertMatchesRegularExpression('/^Inicio › Clientes[^›]* › \*Ana López$/', $this->migas(route('clientes.show', $this->c)));
        $this->assertMatchesRegularExpression('/^Inicio › Clientes[^›]* › Ana López › \*Editar cliente$/', $this->migas(route('clientes.edit', $this->c)));

        // Cada nivel anterior es un enlace para volver.
        $html = $this->actingAs($this->admin)->get(route('clientes.edit', $this->c))->getContent();
        $this->assertStringContainsString('href="'.route('dashboard').'"', $html);
        $this->assertStringContainsString('<a href="'.route('clientes.show', $this->c).'">Ana López</a>', $html);
        $this->assertStringContainsString('aria-current="page"', $html);

        // Página de detalle sin registro con nombre (solicitudes, envíos): igual muestra su título.
        $this->assertSame('Inicio › *Términos y condiciones', $this->migas(route('legal.ver', 'terminos')));

        // También en los demás módulos y en el chat.
        $this->assertSame('Inicio › *Usuarios', $this->migas(route('admin.usuarios.index')));
        $this->assertMatchesRegularExpression('/^Inicio › Usuarios › Admin › \*Editar usuario$/', $this->migas(route('admin.usuarios.edit', $this->admin)));
        $this->assertStringContainsString('aria-label="Ruta de navegación"', $this->actingAs($this->admin)->get(route('chat.index'))->getContent());
    }

    public function test_la_tarjeta_usa_la_direccion_donde_vive_y_no_donde_nacio(): void
    {
        $d = Tarjeta::datosDelCv($this->c);
        $this->assertSame('San Nicolás, Cartago, 200 m norte de la iglesia', $d['direccion']);
        $this->assertStringNotContainsString('Liberia', $d['direccion']);

        // Tarjetas viejas con el lugar de nacimiento se corrigen; las que alguien cambió a mano se respetan.
        $vieja = Tarjeta::create(['cliente_id' => $this->c->id, 'diseno' => 'clasico', 'datos' => ['nombre' => 'Ana', 'direccion' => 'Liberia, Guanacaste']]);
        $otro = Cliente::create(['pais' => 'CR', 'tipo_documento' => 'cedula', 'numero_documento' => '109990998', 'primer_nombre' => 'Luis', 'primer_apellido' => 'Mora',
            'sexo' => 'M', 'nacionalidad' => 'Costarricense', 'activo' => true, 'municipio_nacimiento' => 'Liberia', 'departamento_nacimiento' => 'Guanacaste', 'direccion' => 'Heredia']);
        $mano = Tarjeta::create(['cliente_id' => $otro->id, 'diseno' => 'clasico', 'datos' => ['nombre' => 'Luis', 'direccion' => 'Oficina en Escazú']]);
        (require database_path('migrations/2026_12_19_000001_tarjetas_direccion_real.php'))->up();
        $this->assertSame('San Nicolás, Cartago, 200 m norte de la iglesia', $vieja->fresh()->d('direccion'));
        $this->assertSame('Oficina en Escazú', $mano->fresh()->d('direccion'));
    }
}
