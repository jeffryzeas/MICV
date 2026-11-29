<?php

namespace Tests\Feature;

use App\Jobs\EnviarCodigoRegistroTelegram;
use App\Models\CodigoVerificacion;
use App\Models\Configuracion;
use App\Models\RegistroPendiente;
use App\Models\TelegramCvCuenta;
use App\Models\User;
use App\Services\TelegramCvCliente;
use App\Services\TelegramCvError;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Queue\DatabaseQueue;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class RegistroCanalesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Queue::fake();
        User::create(['usuario' => 'ADMINREG', 'name' => 'Admin', 'email' => 'adminreg@example.test', 'password' => 'Prueba123456', 'rol' => 'admin', 'activo' => true]);
        config(['app.url' => 'http://localhost']);
        Configuracion::actual()->update(['registro_abierto' => true, 'recaptcha_activo' => true, 'recaptcha_site_key' => 'site', 'recaptcha_secret_key' => 'secret']);
        $c = TelegramCvCuenta::sistema();
        $c->update(['api_id' => 12345, 'api_hash' => str_repeat('a', 32), 'estado' => 'conectada', 'sesion' => 'sesion-ficticia', 'telegram_id' => '8476238020', 'telefono' => '+50688887777']);
        $this->captcha();
    }

    private string $accionCaptcha = 'registro';

    private function captcha(string $action = 'registro'): void
    {
        $this->accionCaptcha = $action;
        Http::fake(fn () => Http::response(['success' => true, 'score' => .9, 'action' => $this->accionCaptcha, 'hostname' => 'localhost']));
    }

    private function datos(array $extra = []): array
    {
        return array_replace(['pais' => 'CR', 'primer_nombre' => 'Ana', 'primer_apellido' => 'Prueba', 'email' => 'ana@example.test', 'password' => 'Prueba123456', 'password_confirmation' => 'Prueba123456', 'acepto' => 1, '_t' => Crypt::encryptString((string) (time() - 3)), 'recaptcha_token' => 'fake', 'canal' => 'telegram', 'telefono_telegram' => '+50688881111'], $extra);
    }

    private function registrar(): array
    {
        $this->post(route('registro.guardar'), $this->datos())->assertSessionHasNoErrors()->assertRedirect(route('registro.codigo'));
        $p = RegistroPendiente::firstOrFail();
        $job = Queue::pushed(EnviarCodigoRegistroTelegram::class)->first();
        $codigo = (new \ReflectionProperty($job, 'codigo'))->getValue($job);

        return [$p, $job, $codigo];
    }

    private function entregar(EnviarCodigoRegistroTelegram $job): void
    {
        $a = \Mockery::mock(TelegramCvCliente::class);
        $a->shouldReceive('operar')->once()->withArgs(fn ($c, $a) => $a === 'resolver')->andReturn(['id' => '700001', 'access_hash' => '-900001']);
        $a->shouldReceive('operar')->once()->withArgs(fn ($c, $a, $d) => $a === 'enviar' && $d['tipo'] === 'mensaje' && str_contains($d['mensaje'], 'Código de registro'))->andReturn(['mensaje_id' => '123']);
        $job->handle($a);
    }

    public function test_registro_telegram_encola_codigo_cifrado_sin_crear_cuenta_y_muestra_estado_privado(): void
    {
        [$p,$j,$codigo] = $this->registrar();
        $this->assertInstanceOf(ShouldBeEncrypted::class, $j);
        Http::assertSentCount(1);
        $this->assertTrue(Hash::check($codigo, $p->codigo));
        $this->assertSame(0, User::where('rol', 'cliente')->count());
        $this->get(route('registro.codigo'))->assertOk()->assertSee('Verifique su número de Telegram')->assertDontSee($codigo);
        $this->getJson(route('registro.codigo.estado'))->assertJsonPath('estado', 'en_cola')->assertDontSee($p->token);
        $this->withSession(['registro_token' => 'otro-token'])->getJson(route('registro.codigo.estado'))->assertNotFound();
    }

    public function test_telegram_verifica_numero_sin_marcar_correo_y_permite_login_con_numero(): void
    {
        [$p,$j,$codigo] = $this->registrar();
        $this->entregar($j);
        $this->getJson(route('registro.codigo.estado'))->assertJsonPath('estado', 'enviado');
        $this->post(route('registro.codigo.guardar'), ['codigo' => $codigo])->assertSessionHasNoErrors()->assertRedirect(route('mi-cv.panel'));
        $u = User::where('rol', 'cliente')->firstOrFail();
        $this->assertNotNull($u->telegram_verificado_en);
        $this->assertNull($u->email_verified_at);
        $this->assertTrue($u->verificado());
        $this->assertSame('+50688881111', $u->telegram_telefono);
        $this->assertSame(0, RegistroPendiente::count());
        $this->get(route('mi-cv.panel'))->assertOk()->assertSee('verifique también su correo');
        $this->app['auth']->guard()->logout();
        $this->captcha('login');
        $this->post(route('login.iniciar'), ['usuario' => '+50688881111', 'password' => 'Prueba123456', 'recaptcha_token' => 'fake'])->assertSessionHasNoErrors()->assertRedirect(route('mi-cv.panel'));
        $this->assertAuthenticatedAs($u);
    }

    public function test_no_usa_correo_sin_verificar_para_login_recuperacion_o_envio_de_cv(): void
    {
        [$p,$j,$codigo] = $this->registrar();
        $this->entregar($j);
        $this->post(route('registro.codigo.guardar'), ['codigo' => $codigo])->assertRedirect();
        $u = User::where('rol', 'cliente')->firstOrFail();
        $this->post(route('cv.enviar', $u->cliente), [])->assertUnprocessable();
        $this->app['auth']->guard()->logout();
        $this->captcha('login');
        $this->post(route('login.iniciar'), ['usuario' => 'ana@example.test', 'password' => 'Prueba123456', 'recaptcha_token' => 'fake'])->assertSessionHasErrors('usuario');
        $this->captcha('recuperar');
        $this->post(route('recuperar.enviar'), ['email' => 'ana@example.test', '_t' => Crypt::encryptString((string) (time() - 3)), 'recaptcha_token' => 'fake'])->assertRedirect();
        $this->assertSame(0, CodigoVerificacion::count());
    }

    public function test_no_acepta_codigo_incorrecto_caducado_o_mas_de_cinco_intentos(): void
    {
        [$p,$j,$codigo] = $this->registrar();
        for ($i = 0; $i < 5; $i++) {
            $this->post(route('registro.codigo.guardar'), ['codigo' => '000000'])->assertSessionHasErrors('codigo');
        }$this->assertSame(5, $p->fresh()->intentos);
        $this->post(route('registro.codigo.guardar'), ['codigo' => $codigo])->assertSessionHasErrors('codigo');
        $this->assertSame(0, User::where('rol', 'cliente')->count());
    }

    public function test_codigo_reenviado_invalida_trabajo_y_codigo_anteriores(): void
    {
        [$p,$j,$codigo] = $this->registrar();
        $this->travel(61)->seconds();
        $this->post(route('registro.codigo.reenviar'))->assertSessionHasNoErrors();
        $a = \Mockery::mock(TelegramCvCliente::class);
        $a->shouldNotReceive('operar');
        $j->handle($a);
        $this->assertNotSame($j->revision, $p->fresh()->entrega_revision);
        $this->post(route('registro.codigo.guardar'), ['codigo' => $codigo])->assertSessionHasErrors('codigo');
        $this->assertSame(0, User::where('rol', 'cliente')->count());
    }

    public function test_error_de_telegram_no_crea_usuario_ni_expone_codigo(): void
    {
        [$p,$j,$codigo] = $this->registrar();
        $a = \Mockery::mock(TelegramCvCliente::class);
        $a->shouldReceive('operar')->once()->andThrow(new TelegramCvError('destino'));
        $j->handle($a);
        $this->getJson(route('registro.codigo.estado'))->assertJsonPath('estado', 'error')->assertDontSee($codigo);
        $this->assertSame(0, User::where('rol', 'cliente')->count());
    }

    public function test_telefono_exige_formato_internacional_y_captcha_falla_cerrado(): void
    {
        $this->post(route('registro.guardar'), $this->datos(['telefono_telegram' => '8888']))->assertSessionHasErrors('telefono_telegram');
        Configuracion::actual()->update(['recaptcha_activo' => false]);
        $this->post(route('registro.guardar'), $this->datos())->assertSessionHasErrors();
        Queue::assertNothingPushed();
    }

    public function test_registro_por_correo_conserva_verificacion_del_correo_y_no_del_telefono(): void
    {
        $this->post(route('registro.guardar'), $this->datos(['canal' => 'correo', 'telefono_telegram' => null]))->assertRedirect(route('registro.codigo'));
        $p = RegistroPendiente::firstOrFail();
        $p->update(['codigo' => Hash::make('654321')]);
        $this->post(route('registro.codigo.guardar'), ['codigo' => '654321'])->assertSessionHasNoErrors()->assertRedirect();
        $u = User::where('rol', 'cliente')->firstOrFail();
        $this->assertNotNull($u->email_verified_at);
        $this->assertNull($u->telegram_verificado_en);
        Queue::assertNotPushed(EnviarCodigoRegistroTelegram::class);
    }

    public function test_codigo_telegram_caducado_no_crea_cuenta(): void
    {
        [$p,$j,$codigo] = $this->registrar();
        $this->entregar($j);
        $this->travel(16)->minutes();
        $this->post(route('registro.codigo.guardar'), ['codigo' => $codigo])->assertSessionHasErrors('codigo');
        $this->assertSame(0, User::where('rol', 'cliente')->count());
    }

    public function test_el_payload_real_de_la_cola_no_contiene_codigo_ni_numero_en_claro(): void
    {
        [$p,$j,$codigo] = $this->registrar();
        $q = new DatabaseQueue(DB::connection(), 'jobs', 'telegram-cv', 310, true);
        $q->setContainer(app());
        $m = new \ReflectionMethod($q, 'createPayload');
        $payload = $m->invoke($q, $j, 'telegram-cv');
        $this->assertStringNotContainsString($codigo,$payload);
        $this->assertStringNotContainsString('+50688881111',$payload);
        $contenido = json_decode($payload,true);
        $comando = Crypt::decryptString($contenido['data']['command']);
        $this->assertStringContainsString($codigo,$comando);
    }
}
