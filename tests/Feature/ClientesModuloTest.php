<?php

namespace Tests\Feature;

use App\Http\Middleware\AceptaTerminos;
use App\Http\Middleware\CorreoVerificado;
use App\Models\Actividad;
use App\Models\Cliente;
use App\Models\Cyber;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/** Lista de clientes (filtros, orden, totales), acciones en lote, cuentas de usuarios registrados y ficha. */
class ClientesModuloTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private Cyber $cyA;

    private Cyber $cyB;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware([CorreoVerificado::class, AceptaTerminos::class]);
        $this->admin = User::create(['usuario' => 'ADMINCLI', 'name' => 'Admin', 'email' => 'admin-cli@example.test', 'password' => 'Prueba12345678', 'rol' => 'admin', 'activo' => true]);
        $this->cyA = Cyber::create(['codigo' => 'CLI-A', 'nombre' => 'Cyber Norte']);
        $this->cyB = Cyber::create(['codigo' => 'CLI-B', 'nombre' => 'Cyber Sur']);
    }

    private function encargado(Cyber $cy, array $permisos = ['clientes.ver', 'clientes.editar']): User
    {
        $s = Str::random(8);

        return User::create(['usuario' => $s, 'email' => $s.'@example.test', 'name' => 'Encargado', 'rol' => 'cyber', 'password' => 'Prueba12345678', 'cyber_id' => $cy->id, 'activo' => true, 'permisos' => $permisos]);
    }

    private function cliente(array $d = [], ?Cyber $cy = null): Cliente
    {
        $c = Cliente::create(array_replace([
            'pais' => 'NI', 'tipo_documento' => 'cedula', 'numero_documento' => '9'.random_int(100000000000, 999999999999),
            'primer_nombre' => 'Ana', 'primer_apellido' => 'López', 'sexo' => 'F', 'nacionalidad' => 'Nicaragüense', 'pais_nacimiento' => 'NI', 'activo' => true,
        ], $d));
        $c->cybers()->attach(($cy ?? $this->cyA)->id);

        return $c;
    }

    private function cuenta(Cliente $c, array $d = []): User
    {
        $s = Str::random(8);
        $u = User::create(array_replace(['usuario' => $s, 'email' => $s.'@example.test', 'name' => $c->nombreCompleto(), 'password' => 'Prueba12345678', 'rol' => 'cliente', 'activo' => true], $d));
        $c->update(['user_id' => $u->id]);

        return $u;
    }

    public function test_filtros_orden_totales_y_etiquetas(): void
    {
        $ana = $this->cliente(['primer_nombre' => 'Ana']);
        $ana->forceFill(['created_at' => now()->subYear()])->saveQuietly();
        $luis = $this->cliente(['primer_nombre' => 'Luis', 'sexo' => 'M', 'pais_nacimiento' => 'CR', 'nacionalidad' => 'Costarricense', 'foto' => 'fotos/x.jpg']);
        $this->cuenta($luis);
        $this->cliente(['primer_nombre' => 'Zoe', 'activo' => false], $this->cyB);

        $r = $this->actingAs($this->admin)->get(route('clientes.index'))->assertOk();
        $this->assertSame(['total' => 3, 'hombres' => 1, 'mujeres' => 2, 'con_cuenta' => 1, 'sin_foto' => 2, 'nuevos' => 2], $r->viewData('totales'));

        $ids = fn ($q) => $this->get(route('clientes.index', $q))->assertOk()->viewData('clientes')->pluck('id')->all();
        $this->assertSame([$luis->id], $ids(['pais_nacimiento' => 'CR']));
        $this->assertSame([$luis->id], $ids(['nacionalidad' => 'CR']));
        $this->assertSame([$luis->id], $ids(['cuenta' => 'con']));
        $this->assertSame([$luis->id], $ids(['foto' => 'con']));
        $this->assertCount(2, $ids(['cuenta' => 'sin']));
        $this->assertSame([$this->cliente(['primer_nombre' => 'Mía'])->id], $ids(['q' => 'Mía']));
        $this->assertCount(1, $ids(['estado' => 'mantenimiento']));
        $this->assertCount(1, $ids(['cyber_id' => $this->cyB->id]));
        $this->assertSame($ana->id, $ids(['orden' => 'antiguos'])[0]);
        $this->assertSame('Zoe', Cliente::find($ids(['orden' => 'nombre_desc'])[0])->primer_nombre);
        $this->get(route('clientes.index', ['pais_nacimiento' => 'CR', 'foto' => 'con']))
            ->assertSee('Nació en Costa Rica')->assertSee('Con foto')->assertSee('Quitar todos');
        // Valores inventados se ignoran.
        $this->get(route('clientes.index', ['orden' => 'DROP', 'cuenta' => 'x', 'por_pagina' => 9999]))->assertOk();
    }

    public function test_el_negocio_solo_ve_y_filtra_sus_clientes(): void
    {
        $mio = $this->cliente(['primer_nombre' => 'Propio']);
        $this->cliente(['primer_nombre' => 'Ajeno'], $this->cyB);
        $enc = $this->encargado($this->cyA);
        // Aunque mande el filtro de otro negocio, solo ve los suyos.
        $r = $this->actingAs($enc)->get(route('clientes.index', ['cyber_id' => $this->cyB->id]))->assertOk();
        $this->assertSame([$mio->id], $r->viewData('clientes')->pluck('id')->all());
        $this->assertSame(1, $r->viewData('totales')['total']);
    }

    public function test_acciones_en_lote_respetan_permisos_y_alcance(): void
    {
        $a = $this->cliente();
        $b = $this->cliente();
        $ajeno = $this->cliente([], $this->cyB);
        $enc = $this->encargado($this->cyA);

        // Mantenimiento: el negocio puede, pero solo a los suyos (el ajeno se ignora).
        $this->actingAs($enc)->post(route('clientes.lote'), ['accion' => 'mantenimiento', 'ids' => [$a->id, $b->id, $ajeno->id]])->assertSessionHasNoErrors();
        $this->assertFalse($a->fresh()->activo);
        $this->assertFalse($b->fresh()->activo);
        $this->assertTrue($ajeno->fresh()->activo);
        // Negocios y eliminar: solo el administrador.
        $this->post(route('clientes.lote'), ['accion' => 'negocio_asignar', 'ids' => [$a->id], 'cyber_destino' => $this->cyB->id])->assertForbidden();
        $this->post(route('clientes.lote'), ['accion' => 'eliminar', 'ids' => [$a->id], 'confirmar' => 'ELIMINAR'])->assertForbidden();
        // Sin permiso de editar, tampoco cambia estados.
        $this->actingAs($this->encargado($this->cyA, ['clientes.ver']))->post(route('clientes.lote'), ['accion' => 'activar', 'ids' => [$a->id]])->assertForbidden();

        $this->actingAs($this->admin)->post(route('clientes.lote'), ['accion' => 'activar', 'todos' => 1, 'cyber_id' => $this->cyA->id])->assertSessionHasNoErrors();
        $this->assertTrue($a->fresh()->activo && $b->fresh()->activo);
        $this->post(route('clientes.lote'), ['accion' => 'negocio_asignar', 'ids' => [$a->id, $b->id], 'cyber_destino' => $this->cyB->id])->assertSessionHasNoErrors();
        $this->assertTrue($a->cybers()->whereKey($this->cyB->id)->exists());
        $this->post(route('clientes.lote'), ['accion' => 'negocio_quitar', 'ids' => [$a->id], 'cyber_destino' => $this->cyA->id])->assertSessionHasNoErrors();
        $this->assertFalse($a->cybers()->whereKey($this->cyA->id)->exists());
        // Eliminar pide escribir ELIMINAR.
        $this->post(route('clientes.lote'), ['accion' => 'eliminar', 'ids' => [$b->id], 'confirmar' => 'si'])->assertSessionHasErrors('confirmar');
        $this->post(route('clientes.lote'), ['accion' => 'eliminar', 'ids' => [$b->id], 'confirmar' => 'ELIMINAR'])->assertSessionHasNoErrors();
        $this->assertNull(Cliente::find($b->id));
        $this->assertTrue(Actividad::where('accion', 'clientes_lote_eliminar')->exists());
    }

    public function test_exportar_solo_los_seleccionados(): void
    {
        $a = $this->cliente(['primer_nombre' => 'Seleccionada']);
        $this->cliente(['primer_nombre' => 'Otra']);
        $filtro = new \App\Support\ClientesFiltro($this->admin, ['ids' => (string) $a->id]);
        $this->assertSame([$a->id], $filtro->consulta()->pluck('clientes.id')->all());
        $this->assertSame((string) $a->id, $filtro->parametros()['ids']);
    }

    public function test_administrar_la_cuenta_del_usuario_registrado(): void
    {
        config(['session.driver' => 'database']);
        $c = $this->cliente();
        $u = $this->cuenta($c, ['email_verified_at' => null]);
        DB::table('sessions')->insert(['id' => Str::random(40), 'user_id' => $u->id, 'ip_address' => '1.1.1.1', 'user_agent' => 'x', 'payload' => 'x', 'last_activity' => now()->timestamp]);

        $this->actingAs($this->admin)->get(route('clientes.show', $c))->assertOk()
            ->assertSee('Cuenta propia')->assertSee('1 sesión abierta')->assertSee('Marcar correo verificado')->assertSee('Nunca ha ingresado');

        $this->post(route('clientes.cuenta.verificar', $c))->assertSessionHasNoErrors();
        $this->assertNotNull($u->fresh()->email_verified_at);

        $this->put(route('clientes.cuenta.estado', $c), ['activo' => 0])->assertSessionHasNoErrors();
        $this->assertFalse($u->fresh()->activo);
        $this->assertSame(0, DB::table('sessions')->where('user_id', $u->id)->count(), 'Al desactivar se cierran sus sesiones');
        $this->put(route('clientes.cuenta.estado', $c), ['activo' => 1]);
        $this->assertTrue($u->fresh()->activo);

        $token = $u->fresh()->remember_token;
        $this->post(route('clientes.cuenta.sesiones', $c))->assertSessionHasNoErrors();
        $this->assertNotSame($token, $u->fresh()->remember_token);

        // Un negocio sin el permiso de acceso no puede; con el permiso sí, pero no verificar correos.
        $this->actingAs($this->encargado($this->cyA))->post(route('clientes.cuenta.sesiones', $c))->assertForbidden();
        $con = $this->encargado($this->cyA, ['clientes.ver', 'clientes.acceso']);
        $this->actingAs($con)->post(route('clientes.cuenta.sesiones', $c))->assertSessionHasNoErrors();
        $this->actingAs($con)->post(route('clientes.cuenta.verificar', $c))->assertForbidden();
        // Ni de otro negocio.
        $this->actingAs($this->encargado($this->cyB, ['clientes.ver', 'clientes.acceso']))->post(route('clientes.cuenta.sesiones', $c))->assertForbidden();
        // Sin cuenta propia: 404.
        $this->actingAs($this->admin)->post(route('clientes.cuenta.sesiones', $this->cliente()))->assertNotFound();
    }

    public function test_el_inicio_de_sesion_guarda_el_ultimo_acceso(): void
    {
        $u = $this->cuenta($this->cliente(), ['email_verified_at' => now()]);
        event(new \Illuminate\Auth\Events\Login('web', $u, false));
        $this->assertNotNull($u->fresh()->ultimo_acceso);
    }

    public function test_ficha_con_avance_historial_e_idiomas(): void
    {
        $c = $this->cliente(['perfil_profesional' => 'Contadora con experiencia']);
        $c->idiomas()->create(['idioma' => 'Inglés', 'nivel' => 'avanzado', 'orden' => 1]);
        Actividad::create(['user_id' => $this->admin->id, 'accion' => 'cv_pdf', 'detalle' => '#'.$c->id.' Ana López (clasico, es)', 'created_at' => now()]);
        Actividad::create(['user_id' => $this->admin->id, 'accion' => 'cv_pdf', 'detalle' => '#'.$c->id.'0 Otra persona', 'created_at' => now()]);
        $r = $this->actingAs($this->admin)->get(route('clientes.show', $c))->assertOk()
            ->assertSee('Avance del currículum')->assertSee('Inglés')->assertSee('Avanzado')
            ->assertSee('Descargó el CV en PDF')->assertSee('Contadora con experiencia');
        $this->assertCount(1, $r->viewData('historial'), 'El historial no mezcla otras fichas (#1 ≠ #10)');
    }
}
