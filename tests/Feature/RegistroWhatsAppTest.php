<?php

namespace Tests\Feature;

use App\Http\Controllers\Auth\RegistroController;
use App\Models\Configuracion;
use App\Models\RegistroPendiente;
use App\Models\User;
use App\Models\WhatsApp\Cuenta;
use App\Models\WhatsApp\Plantilla;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as Peticion;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

/** Registro con verificación por WhatsApp: tercera opción junto a correo y Telegram, con código de país. */
class RegistroWhatsAppTest extends TestCase
{
    use RefreshDatabase;

    private array $enviados = [];

    private string $accion = 'registro';

    protected function setUp(): void
    {
        parent::setUp();
        Queue::fake();
        User::create(['usuario' => 'ADMINREG', 'name' => 'Admin', 'email' => 'adminreg@example.test', 'password' => 'Prueba123456', 'rol' => 'admin', 'activo' => true]);
        config(['app.url' => 'http://localhost']);
        Configuracion::actual()->update(['registro_abierto' => true, 'recaptcha_activo' => true, 'recaptcha_site_key' => 'site', 'recaptcha_secret_key' => 'secret']);
        Cuenta::actual()->fill(['token' => str_repeat('EAAB', 20), 'phone_number_id' => '1111111111', 'waba_id' => '2222222222', 'numero' => '+506 8888 0000', 'conectado_en' => now(), 'metodo' => 'manual'])->save();
        Plantilla::create(['nombre' => Plantilla::SISTEMA['codigo'], 'idioma' => 'es', 'categoria' => 'AUTHENTICATION', 'estado' => 'APPROVED', 'cuerpo' => '*{{1}}* es su código de verificación.']);
        Http::fake([
            'www.google.com/*' => fn () => Http::response(['success' => true, 'score' => .9, 'action' => $this->accion, 'hostname' => 'localhost']),
            'graph.facebook.com/*/messages' => function (Peticion $r) {
                $this->enviados[] = $r->data();

                return Http::response(['messages' => [['id' => 'wamid.x'.count($this->enviados)]]]);
            },
        ]);
    }

    private function datos(array $extra = []): array
    {
        return array_replace(['pais' => 'CR', 'primer_nombre' => 'Ana', 'primer_apellido' => 'Prueba', 'email' => 'ana@example.test', 'password' => 'Prueba123456',
            'password_confirmation' => 'Prueba123456', 'acepto' => 1, '_t' => Crypt::encryptString((string) (time() - 3)), 'recaptcha_token' => 'fake',
            'canal' => 'whatsapp', 'telefono_codigo' => '+506', 'telefono_numero' => '8888-1111'], $extra);
    }

    public function test_tres_opciones_con_codigo_de_pais(): void
    {
        $this->get(route('registro.mostrar'))->assertOk()
            ->assertSee('value="correo"', false)->assertSee('value="whatsapp"', false)
            ->assertSee('name="telefono_codigo"', false)->assertSee('🇨🇷 +506');
        // Sin la plantilla de código aprobada, WhatsApp no aparece y no se acepta.
        Plantilla::query()->update(['estado' => 'PENDING']);
        $this->get(route('registro.mostrar'))->assertDontSee('value="whatsapp"', false);
        $this->post(route('registro.guardar'), $this->datos())->assertSessionHasErrors('canal');
    }

    public function test_registro_por_whatsapp_verifica_el_numero_y_crea_la_cuenta(): void
    {
        $this->post(route('registro.guardar'), $this->datos())->assertSessionHasNoErrors()->assertRedirect(route('registro.codigo'));
        $this->assertSame(0, User::where('rol', 'cliente')->count());
        $m = $this->enviados[0];
        $this->assertSame(['50688881111', 'micv_codigo_acceso'], [$m['to'], $m['template']['name']]);
        $codigo = $m['template']['components'][0]['parameters'][0]['text'];
        $this->assertSame($codigo, $m['template']['components'][1]['parameters'][0]['text']);
        $this->get(route('registro.codigo'))->assertOk()->assertSee('Verifique su número de WhatsApp')->assertSee('+506 8888 1111')->assertDontSee($codigo);

        $this->post(route('registro.codigo.guardar'), ['codigo' => $codigo])->assertSessionHasNoErrors()->assertRedirect(route('mi-cv.panel'));
        $u = User::where('rol', 'cliente')->firstOrFail();
        $this->assertNotNull($u->whatsapp_verificado_en);
        $this->assertNull($u->email_verified_at);
        $this->assertTrue($u->verificado());
        $this->assertSame('50688881111', $u->whatsapp_telefono);
        $this->assertSame(['+506', '88881111'], [$u->cliente->telefono_codigo_pais, $u->cliente->telefono]);
        $this->assertSame(0, RegistroPendiente::count());
        $this->get(route('mi-cv.panel'))->assertOk()->assertSee('Su número de WhatsApp está verificado');

        // Entra con el número y la contraseña; con el correo sin verificar, no.
        $this->app['auth']->guard()->logout();
        $this->accion = 'login';
        $this->post(route('login.iniciar'), ['usuario' => 'ana@example.test', 'password' => 'Prueba123456', 'recaptcha_token' => 'fake'])->assertSessionHasErrors('usuario');
        $this->post(route('login.iniciar'), ['usuario' => '+50688881111', 'password' => 'Prueba123456', 'recaptcha_token' => 'fake'])->assertSessionHasNoErrors();
        $this->assertAuthenticatedAs($u);
    }

    public function test_numero_repetido_y_codigo_de_pais(): void
    {
        $this->assertSame('+50588887777', RegistroController::armarTelefono('+505', '8888 7777'));
        $this->assertSame('+50588887777', RegistroController::armarTelefono('+506', '+505 8888 7777')); // escribió otro código con +
        $this->assertSame('+50688887777', RegistroController::armarTelefono('+506', '506 8888 7777')); // repitió el código
        $this->assertSame('+12025550123', RegistroController::armarTelefono('+1', '(202) 555-0123'));

        $this->post(route('registro.guardar'), $this->datos(['telefono_numero' => '12']))->assertSessionHasErrors('telefono_whatsapp');
        $otro = User::create(['usuario' => 'OTRO', 'name' => 'Otro', 'email' => 'otro@example.test', 'password' => 'Prueba123456', 'rol' => 'cliente', 'activo' => true]);
        $otro->forceFill(['whatsapp_telefono' => '50688881111', 'whatsapp_hash' => \App\Services\WhatsApp\Acceso::huella('50688881111'), 'whatsapp_verificado_en' => now()])->save();
        $this->post(route('registro.guardar'), $this->datos())->assertSessionHasErrors('telefono_whatsapp');
        $this->assertSame([], $this->enviados);
    }
}
