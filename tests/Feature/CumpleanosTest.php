<?php

namespace Tests\Feature;

use App\Http\Middleware\AceptaTerminos;
use App\Http\Middleware\CorreoVerificado;
use App\Models\Cliente;
use App\Models\Configuracion;
use App\Models\CumpleFelicitacion;
use App\Models\Cyber;
use App\Models\User;
use App\Models\WhatsApp\Cuenta;
use App\Models\WhatsApp\Plantilla;
use App\Services\Cumpleanos;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as Peticion;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Tests\TestCase;

/** Cumpleaños de las personas de los CV (módulo de MiCV, no de reciclaje). */
class CumpleanosTest extends TestCase
{
    use RefreshDatabase;

    private array $enviados = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware([CorreoVerificado::class, AceptaTerminos::class]);
        Http::preventStrayRequests();
        Carbon::setTestNow(Carbon::parse('2026-12-21 09:00:00', 'America/Costa_Rica'));
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function usuario(string $rol, ?Cyber $cy = null): User
    {
        $s = Str::random(8);

        return User::create(['usuario' => $s, 'email' => $s.'@example.test', 'name' => 'Prueba', 'password' => 'Prueba12345678', 'rol' => $rol, 'cyber_id' => $cy?->id, 'activo' => true]);
    }

    private function ficha(string $nombre, string $apellido, ?string $nace, ?string $tel = '8765 4321'): Cliente
    {
        $c = new Cliente();
        $c->forceFill(['primer_nombre' => $nombre, 'primer_apellido' => $apellido, 'pais' => 'CR', 'telefono' => $tel, 'telefono_codigo_pais' => '+506',
            'fecha_nacimiento' => $nace, 'activo' => true])->save();

        return $c;
    }

    private function whatsapp(): void
    {
        Cuenta::actual()->fill(['token' => str_repeat('EAAB', 20), 'phone_number_id' => '1111111111', 'waba_id' => '2222222222', 'numero' => '+506 8888 0000', 'conectado_en' => now(), 'metodo' => 'manual'])->save();
        Plantilla::create(['nombre' => Plantilla::SISTEMA['cumple'], 'idioma' => 'es', 'categoria' => 'MARKETING', 'estado' => 'APPROVED',
            'cuerpo' => '¡Feliz cumpleaños, {{1}}! De parte de {{2}}.', 'variables' => [1 => 'libre', 2 => 'libre']]);
        Http::fake(['graph.facebook.com/*/messages' => function (Peticion $r) {
            $this->enviados[] = $r->data();

            return Http::response(['messages' => [['id' => 'wamid.'.Str::random(12)]]]);
        }]);
    }

    public function test_pagina_hoy_proximos_y_mes(): void
    {
        $admin = $this->usuario('admin');
        $this->ficha('ANA', 'MORA', '1990-12-21');
        $this->ficha('Luis', 'Brenes', '1985-12-28');
        $this->ficha('Sin', 'Fecha', null);

        $this->actingAs($admin)->get(route('cumpleanos.index'))->assertOk()
            ->assertSee('¡Hoy cumplen años!')->assertSee('Ana Mora')->assertSee('cumple 36')->assertSee('En 7 días')
            ->assertSee('1 ficha sin fecha')->assertSee('Felicitación');
        $this->actingAs($admin)->get(route('cumpleanos.index', ['mes' => 12]))->assertOk()->assertSee('Luis Brenes');
        $this->actingAs($admin)->get(route('dashboard'))->assertSee('Cumplen años hoy')->assertSee(route('cumpleanos.index'));
    }

    public function test_el_negocio_ve_solo_sus_fichas_y_copia_el_sms_con_su_nombre(): void
    {
        $cy = Cyber::create(['codigo' => 'CY1', 'nombre' => 'Cyber Central']);
        $u = $this->usuario('cyber', $cy);
        $mia = $this->ficha('Ana', 'Mora', '1990-12-21');
        $mia->cybers()->attach($cy->id);
        $this->ficha('Otra', 'Persona', '1990-12-21');

        $this->actingAs($u)->get(route('cumpleanos.index'))->assertOk()
            ->assertSee('Ana Mora')->assertDontSee('Otra Persona')->assertSee('De parte de Cyber Central', false)
            ->assertDontSee('Felicitar por WhatsApp');
        $this->actingAs($u)->post(route('cumpleanos.felicitar', $mia))->assertForbidden();
        $this->actingAs($u)->put(route('cumpleanos.guardar'), ['cumple_hora' => '08:00'])->assertForbidden();
    }

    public function test_felicitar_por_whatsapp_una_vez_por_ano_y_automatico(): void
    {
        $this->whatsapp();
        $admin = $this->usuario('admin');
        Configuracion::actual()->update(['nombre_negocio' => 'Mi CV']);
        $ana = $this->ficha('ANA', 'MORA', '1990-12-21');
        $luis = $this->ficha('Luis', 'Brenes', '1985-12-28');

        $this->actingAs($admin)->post(route('cumpleanos.felicitar', $luis))->assertStatus(422); // hoy no cumple
        $this->actingAs($admin)->post(route('cumpleanos.felicitar', $ana))->assertSessionHas('mensaje');
        $this->assertSame(Plantilla::SISTEMA['cumple'], $this->enviados[0]['template']['name']);
        $this->assertSame('50687654321', $this->enviados[0]['to']);
        $this->assertSame(['Ana', 'Mi CV'], array_column($this->enviados[0]['template']['components'][0]['parameters'], 'text'));
        $this->actingAs($admin)->post(route('cumpleanos.felicitar', $ana))->assertSessionHas('mensaje');
        $this->assertCount(1, $this->enviados); // ya felicitada este año

        // Automático: a la hora configurada, una vez por día, sin repetir a Ana.
        $this->ficha('Pedro', 'Solís', '2000-12-21', '8111 2222');
        $this->actingAs($admin)->put(route('cumpleanos.guardar'), ['cumple_activo' => '1', 'cumple_hora' => '10:00', 'cumple_mensaje' => 'Feliz día {nombre}, de {negocio}'])->assertSessionHas('mensaje');
        $this->assertSame('Feliz día Ana, de Mi CV', Cumpleanos::texto($ana));
        $this->artisan('cumpleanos:felicitar')->assertSuccessful();
        $this->assertCount(1, $this->enviados); // antes de la hora
        Carbon::setTestNow(Carbon::parse('2026-12-21 10:05:00', 'America/Costa_Rica'));
        $this->artisan('cumpleanos:felicitar')->assertSuccessful();
        $this->artisan('cumpleanos:felicitar')->assertSuccessful();
        $this->assertCount(2, $this->enviados);
        $this->assertSame('50681112222', $this->enviados[1]['to']);
        $this->assertSame(2, CumpleFelicitacion::where('estado', 'enviado')->count());
    }

    public function test_29_de_febrero_se_celebra_el_28_en_anos_no_bisiestos(): void
    {
        $nac = Carbon::parse('2000-02-29');
        $this->assertTrue(Cumpleanos::cumpleEl($nac, Carbon::parse('2027-02-28')));
        $this->assertFalse(Cumpleanos::cumpleEl($nac, Carbon::parse('2028-02-28')));
        $this->assertSame('2027-02-28', Cumpleanos::proximo($nac, Carbon::parse('2026-12-21'))->toDateString());
    }

    public function test_crear_la_plantilla_de_cumpleanos_y_ver_el_error_de_meta(): void
    {
        $admin = $this->usuario('admin');
        Cuenta::actual()->fill(['token' => str_repeat('EAAB', 20), 'phone_number_id' => '1111111111', 'waba_id' => '2222222222', 'numero' => '+506 8888 0000', 'conectado_en' => now(), 'metodo' => 'manual'])->save();
        $pedido = null;
        Http::fake(['graph.facebook.com/*/message_templates*' => function (Peticion $r) use (&$pedido) {
            if ($r->method() !== 'POST') {
                return Http::response(['data' => []]);
            }
            $pedido = $r->data();

            return $pedido['name'] === Plantilla::SISTEMA['cumple'] && !isset($GLOBALS['cumple_ok'])
                ? Http::response(['error' => ['message' => 'Invalid parameter', 'error_user_msg' => 'El pie no puede tener emojis']], 400)
                : Http::response(['id' => '999', 'status' => 'PENDING', 'category' => 'MARKETING']);
        }]);

        // Si Meta la rechaza, el motivo se ve en pantalla (antes se perdía).
        $this->actingAs($admin)->from(route('whatsapp.plantillas'))->post(route('whatsapp.plantillas.sistema', 'cumple'))->assertSessionHas('error');
        $this->actingAs($admin)->withSession(['error' => 'Meta no aceptó la plantilla'])->get(route('whatsapp.plantillas'))->assertSee('No se pudo completar')->assertSee(json_encode('Meta no aceptó la plantilla'), false);

        $GLOBALS['cumple_ok'] = true;
        $this->actingAs($admin)->post(route('whatsapp.plantillas.sistema', 'cumple'))->assertSessionHas('mensaje');
        unset($GLOBALS['cumple_ok']);
        $pie = collect($pedido['components'])->firstWhere('type', 'FOOTER')['text'];
        $this->assertSame('Con cariño, su equipo', $pie);
        $p = Plantilla::where('nombre', Plantilla::SISTEMA['cumple'])->firstOrFail();
        $this->assertSame([1 => 'primer_nombre', 2 => 'negocio'], $p->variables);
        $p->update(['estado' => 'APPROVED']);
        $this->assertTrue($p->fresh()->enviable()); // también se puede mandar a mano desde WhatsApp
        $this->assertFalse(Plantilla::create(['nombre' => Plantilla::SISTEMA['rec_resumen'], 'idioma' => 'es', 'categoria' => 'UTILITY', 'estado' => 'APPROVED', 'cuerpo' => 'x'])->enviable());
    }
}
