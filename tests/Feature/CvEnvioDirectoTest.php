<?php

namespace Tests\Feature;

use App\Http\Middleware\AceptaTerminos;
use App\Http\Middleware\CorreoVerificado;
use App\Jobs\EnviarTelegramCv;
use App\Models\Cliente;
use App\Models\TelegramCvCuenta;
use App\Models\TelegramCvEnvio;
use App\Models\User;
use App\Models\WhatsApp\Contacto;
use App\Models\WhatsApp\Cuenta;
use App\Models\WhatsApp\Entrega;
use App\Models\WhatsApp\Plantilla;
use App\Services\PostulacionPdf;
use App\Services\TarjetaPdf;
use App\Services\TelegramCvCliente;
use App\Services\WhatsApp\Acceso;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as Peticion;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Tests\TestCase;

/** «Enviar el CV» desde el generador (junto al correo): directo al número registrado por WhatsApp o Telegram. */
class CvEnvioDirectoTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private array $enviados = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware([CorreoVerificado::class, AceptaTerminos::class]);
        Queue::fake();
        $this->admin = $this->usuario('admin');
        Cuenta::actual()->fill(['token' => str_repeat('EAAB', 20), 'phone_number_id' => '1111111111', 'waba_id' => '2222222222', 'numero' => '+506 8888 0000', 'conectado_en' => now(), 'metodo' => 'manual'])->save();
        Http::fake([
            'graph.facebook.com/*/media' => Http::response(['id' => 'MEDIA1']),
            'graph.facebook.com/*/messages' => function (Peticion $r) {
                $this->enviados[] = $r->data();

                return Http::response(['messages' => [['id' => 'wamid.'.Str::random(10)]]]);
            },
        ]);
    }

    private function usuario(string $rol): User
    {
        $s = Str::random(8);

        return User::create(['usuario' => $s, 'email' => $s.'@example.test', 'name' => 'Prueba', 'password' => 'Prueba12345678', 'rol' => $rol, 'activo' => true]);
    }

    private function cliente(?User $u = null): Cliente
    {
        $c = new Cliente();
        $c->forceFill(['user_id' => $u?->id, 'primer_nombre' => 'Ana', 'primer_apellido' => 'Ruiz', 'tipo_documento' => 'cedula_cr', 'numero_documento' => (string) random_int(100000000, 799999999),
            'pais' => 'CR', 'telefono' => '8765 4321', 'telefono_codigo_pais' => '+506', 'activo' => true])->save();

        return $c;
    }

    public function test_el_generador_muestra_correo_telegram_y_whatsapp_con_el_numero_registrado(): void
    {
        $c = $this->cliente();
        $this->actingAs($this->admin)->get(route('clientes.show', $c))->assertOk()
            ->assertSee("jzCv('telegram')", false)->assertSee("jzCv('whatsapp')", false)
            ->assertSee('Se envía a +506 8765 4321')
            ->assertDontSee(route('admin.telegram-cv.crear').'?', false);
    }

    public function test_whatsapp_directo_con_las_opciones_elegidas_sin_preguntar(): void
    {
        $c = $this->cliente();
        Contacto::create(['wa_id' => '50687654321', 'cliente_id' => $c->id, 'ultimo_entrante_en' => now()]);
        $this->mock(PostulacionPdf::class)->shouldReceive('generar')->once()
            ->withArgs(fn ($cli, $u, $op) => $op['diseno'] === 'carta' && $op['foto'] === false && $op['idioma'] === 'en')->andReturn('%PDF-1.4 cv');

        $this->actingAs($this->admin)->postJson(route('cv.whatsapp', $c), ['diseno' => 'carta', 'paleta' => '', 'foto' => '0', 'idioma' => 'en'])
            ->assertOk()->assertJsonPath('estado', 'enviado')->assertJsonPath('ok', true);
        $this->assertSame(['50687654321', 'document'], [$this->enviados[0]['to'], $this->enviados[0]['type']]);
    }

    public function test_whatsapp_fuera_de_24h_pregunta_al_cliente_y_sin_plantilla_explica(): void
    {
        $c = $this->cliente();
        $this->actingAs($this->admin)->postJson(route('cv.whatsapp', $c), ['diseno' => 'pro'])->assertStatus(422)->assertJsonPath('ok', false);
        Plantilla::create(['nombre' => Plantilla::SISTEMA['aviso'], 'idioma' => 'es', 'categoria' => 'UTILITY', 'estado' => 'APPROVED', 'cuerpo' => 'Hola {{1}}, {{2}} tiene listo su {{3}}. ¿Desea recibirlo ahora?',
            'variables' => [1 => 'primer_nombre', 2 => 'negocio', 3 => 'libre']]);
        $this->actingAs($this->admin)->postJson(route('cv.whatsapp', $c), ['diseno' => 'pro'])->assertOk()->assertJsonPath('estado', 'esperando');
        $this->assertSame(Plantilla::SISTEMA['aviso'], $this->enviados[0]['template']['name']);
        $this->assertSame('pro', Entrega::firstOrFail()->opciones['diseno']);
    }

    public function test_el_cliente_se_lo_manda_a_su_propio_numero_verificado(): void
    {
        $u = $this->usuario('cliente');
        $u->forceFill(['email_verified_at' => now(), 'whatsapp_telefono' => '50688889999', 'whatsapp_hash' => Acceso::huella('50688889999'), 'whatsapp_verificado_en' => now()])->save();
        $c = $this->cliente($u);
        Contacto::create(['wa_id' => '50688889999', 'ultimo_entrante_en' => now()]);
        $this->mock(PostulacionPdf::class)->shouldReceive('generar')->once()->andReturn('%PDF-1.4 cv');
        $this->actingAs($u)->get(route('mi-cv.panel'))->assertOk()->assertSee('Se envía a +506 8888 9999');
        $this->actingAs($u)->postJson(route('cv.whatsapp', $c), ['diseno' => 'pro'])->assertOk();
        $this->assertSame('50688889999', $this->enviados[0]['to']);
        // No puede mandar el CV de otra persona.
        $otro = $this->cliente();
        $this->actingAs($u)->postJson(route('cv.whatsapp', $otro), [])->assertForbidden();
    }

    public function test_telegram_directo_al_numero_registrado_sin_pantalla_de_destinatario(): void
    {
        TelegramCvCuenta::sistema()->update(['api_id' => 12345, 'api_hash' => str_repeat('a', 32), 'estado' => 'conectada', 'sesion' => 'sesion-ficticia', 'telegram_id' => '8476238020', 'telefono' => '+50688887777']);
        $c = $this->cliente();
        $tg = \Mockery::mock(TelegramCvCliente::class);
        $tg->shouldReceive('operar')->once()->withArgs(fn ($cuenta, $accion, $d) => $accion === 'resolver' && $d['destino'] === '+50687654321')->andReturn(['id' => '700001', 'access_hash' => '-900001', 'nombre' => 'Ana']);
        $this->app->instance(TelegramCvCliente::class, $tg);
        $this->mock(PostulacionPdf::class)->shouldReceive('generar')->once()->andReturn('%PDF-1.4 cv');

        $this->actingAs($this->admin)->postJson(route('cv.telegram', $c), ['diseno' => 'pro', 'foto' => '1', 'idioma' => 'es'])->assertOk()->assertJsonPath('ok', true);
        $e = TelegramCvEnvio::firstOrFail();
        $this->assertSame(['en_cola', '+50687654321', 'cv'], [$e->estado, $e->telefono, $e->tipo]);
        Queue::assertPushed(EnviarTelegramCv::class);

        // La tarjeta, igual.
        $tg->shouldReceive('operar')->once()->andReturn(['id' => '700001', 'access_hash' => '-900001', 'nombre' => 'Ana']);
        $this->mock(TarjetaPdf::class, function ($m) {
            $m->shouldReceive('opciones')->andReturn(['diseno' => 'x']);
            $m->shouldReceive('generar')->once()->andReturn('%PDF-1.4 tarjeta');
        });
        $this->actingAs($this->admin)->postJson(route('tarjetas.telegram', $c))->assertOk();
        $this->assertSame('tarjeta', TelegramCvEnvio::latest('created_at')->where('tipo', 'tarjeta')->firstOrFail()->tipo);
    }
}
