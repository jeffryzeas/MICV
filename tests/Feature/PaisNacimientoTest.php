<?php

namespace Tests\Feature;

use App\Http\Middleware\AceptaTerminos;
use App\Http\Middleware\CorreoVerificado;
use App\Models\Cliente;
use App\Models\User;
use App\Services\CvDatos;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** El lugar de nacimiento usa el PAÍS DE NACIMIENTO, no el país del documento (DIMEX de Costa Rica ≠ nació en Costa Rica). */
class PaisNacimientoTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware([CorreoVerificado::class, AceptaTerminos::class]);
        $this->admin = User::create(['usuario' => 'ADMINNAC', 'name' => 'Admin', 'email' => 'admin-nac@example.test', 'password' => 'Prueba12345678', 'rol' => 'admin', 'activo' => true]);
    }

    private function datos(array $extra = []): array
    {
        return array_replace([
            'pais' => 'CR', 'tipo_documento' => 'dimex', 'numero_documento' => '155812345678',
            'primer_nombre' => 'Carlos', 'primer_apellido' => 'Prueba', 'fecha_nacimiento' => '1995-03-10',
            'municipio_nacimiento' => 'León', 'departamento_nacimiento' => 'León',
            'pais_residencia' => 'CR', 'nacionalidad' => 'Nicaragüense', 'telefono' => '88887777',
            'autorizacion_laboral' => 'Cuento con permiso de trabajo vigente',
        ], $extra);
    }

    private function lugar(Cliente $c): ?string
    {
        $d = CvDatos::armar($c, 'clasico');
        $fila = collect($d['personales'])->first(fn ($f) => $f[0] === 'Lugar de nacimiento');

        return $fila[1] ?? null;
    }

    public function test_nicaraguense_con_dimex_de_costa_rica_nacio_en_nicaragua(): void
    {
        $this->actingAs($this->admin)->post(route('clientes.store'), $this->datos(['pais_nacimiento' => 'NI']))->assertSessionHasNoErrors();
        $c = Cliente::firstOrFail();
        $this->assertSame('NI', $c->pais_nacimiento);
        $this->assertSame('León, León, Nicaragua', $this->lugar($c));
        $this->assertSame(['Municipio', 'Departamento'], $c->divisionesNacimiento());
    }

    public function test_sin_elegir_pais_se_toma_de_la_nacionalidad_si_el_documento_es_de_extranjero(): void
    {
        $this->actingAs($this->admin)->post(route('clientes.store'), $this->datos())->assertSessionHasNoErrors();
        $c = Cliente::firstOrFail();
        $this->assertSame('NI', $c->pais_nacimiento);
        $this->assertStringNotContainsString('Costa Rica', $this->lugar($c));
    }

    public function test_cedula_de_costa_rica_nacio_en_costa_rica_y_la_provincia_sale_de_la_cedula(): void
    {
        $this->actingAs($this->admin)->post(route('clientes.store'), $this->datos([
            'tipo_documento' => 'cedula_cr', 'numero_documento' => '302340567', 'nacionalidad' => 'Costarricense',
            'municipio_nacimiento' => 'Paraíso', 'departamento_nacimiento' => '', 'autorizacion_laboral' => null,
        ]))->assertSessionHasNoErrors();
        $c = Cliente::firstOrFail();
        $this->assertSame('CR', $c->pais_nacimiento);
        $this->assertSame('Paraíso, Cartago, Costa Rica', $this->lugar($c));
        $this->assertSame(['Cantón', 'Provincia'], $c->divisionesNacimiento());
    }

    public function test_si_nacio_en_otro_pais_la_provincia_del_documento_no_se_usa(): void
    {
        // Cédula de Costa Rica pero nació en Nicaragua: la provincia de la cédula no es su lugar de nacimiento.
        $this->actingAs($this->admin)->post(route('clientes.store'), $this->datos([
            'tipo_documento' => 'cedula_cr', 'numero_documento' => '102340567', 'nacionalidad' => 'Costarricense',
            'pais_nacimiento' => 'NI', 'departamento_nacimiento' => '', 'autorizacion_laboral' => null,
        ]))->assertSessionHasErrors('departamento_nacimiento');
    }

    public function test_fichas_viejas_deducen_el_pais_sin_inventar_costa_rica(): void
    {
        $viejo = new Cliente(['pais' => 'CR', 'tipo_documento' => 'dimex', 'numero_documento' => '155812345678', 'nacionalidad' => 'Nicaragüense', 'municipio_nacimiento' => 'Chinandega', 'departamento_nacimiento' => 'Chinandega']);
        $this->assertSame('NI', $viejo->paisNacimiento());
        $this->assertSame('Chinandega, Chinandega, Nicaragua', $viejo->lugarNacimiento($viejo->nombrePaisNacimiento()));
        $naturalizado = new Cliente(['pais' => 'CR', 'tipo_documento' => 'cedula_cr', 'numero_documento' => '801230456', 'nacionalidad' => 'Nicaragüense']);
        $this->assertSame('NI', $naturalizado->paisNacimiento());
        $tico = new Cliente(['pais' => 'CR', 'tipo_documento' => 'cedula_cr', 'numero_documento' => '102340567', 'nacionalidad' => 'Costarricense']);
        $this->assertSame('CR', $tico->paisNacimiento());
    }

    public function test_el_formulario_pide_el_pais_de_nacimiento(): void
    {
        $this->actingAs($this->admin)->get(route('clientes.create'))->assertOk()
            ->assertSee('País de nacimiento *')
            ->assertSee('name="pais_nacimiento"', false);
    }
}
