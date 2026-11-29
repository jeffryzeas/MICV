<?php

namespace Tests\Feature;

use App\Http\Middleware\AceptaTerminos;
use App\Http\Middleware\CorreoVerificado;
use App\Jobs\EnviarPostulacion;
use App\Jobs\EnviarTelegramCv;
use App\Models\Cliente;
use App\Models\GmailCuenta;
use App\Models\Postulacion;
use App\Models\PostulacionEmpresa;
use App\Models\TelegramCvCuenta;
use App\Models\TelegramCvEnvio;
use App\Models\User;
use App\Services\PostulacionPdf;
use App\Services\TelegramCvCliente;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class EnviosDirectosTest extends TestCase
{
    use RefreshDatabase;

    private User $u;

    private Cliente $c;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware([AceptaTerminos::class, CorreoVerificado::class]);
        Queue::fake();
        Storage::fake('local');
        $this->u = User::create(['usuario' => 'DIRECTO', 'name' => 'Prueba', 'email' => 'directo@example.test', 'password' => 'Prueba123456', 'rol' => 'admin', 'activo' => true]);
        $this->actingAs($this->u);
        $this->c = Cliente::create(['user_id' => $this->u->id, 'primer_nombre' => 'Ana', 'primer_apellido' => 'Prueba', 'activo' => true]);
        $this->mock(PostulacionPdf::class, fn ($m) => $m->shouldReceive('generar')->andReturn('%PDF-1.4 documento'));
    }

    private function tg(): array
    {
        $c = TelegramCvCuenta::sistema();
        $c->update(['api_id' => 12345, 'api_hash' => str_repeat('a', 32), 'estado' => 'conectada', 'sesion' => 'sesion-ficticia', 'telefono' => '+50688887777', 'telegram_id' => '8476238020']);
        $this->mock(TelegramCvCliente::class, fn ($m) => $m->shouldReceive('operar')->once()->withArgs(fn ($c, $a) => $a === 'resolver')->andReturn(['id' => '700001', 'access_hash' => '-90001', 'nombre' => 'Destino real']));

        return ['tipo' => 'cv', 'telefono' => '+50588881111', 'contacto' => 'Empresa', 'mensaje' => 'Saludos', 'cliente_id' => $this->c->id, 'diseno' => 'coral', 'paleta' => 'coral', 'idioma' => 'es', 'foto' => 1, 'confirmar_contacto' => 1];
    }

    private function correo(): array
    {
        $g = GmailCuenta::create(['user_id' => $this->u->id, 'correo' => 'cuenta@gmail.com', 'nombre' => 'Prueba', 'clave' => 'abcdefghijklmnop', 'revision' => (string) Str::uuid(), 'activo' => true, 'verificada_en' => now()]);
        $e = PostulacionEmpresa::create(['user_id' => $this->u->id, 'nombre' => 'Empresa', 'correo' => 'empleos@example.test', 'activa' => true]);

        return ['cliente_id' => $this->c->id, 'empresa_id' => $e->id, 'gmail_cuenta_id' => $g->id, 'asunto' => 'Postulación', 'mensaje' => 'Saludos cordiales.', 'diseno' => 'pro', 'paleta' => 'marino', 'idioma' => 'es', 'foto' => 1];
    }

    public function test_telegram_confirma_numero_y_encola_sin_borrador_ni_doble_envio(): void
    {
        $d = $this->tg();
        $r = $this->postJson(route('admin.telegram-cv.destino'), $d)->assertOk()->assertSee('Destino real')->assertDontSee('-90001');
        $this->assertSame(0, TelegramCvEnvio::count());
        Queue::assertNothingPushed();
        $d['confirmacion_envio'] = $r->json('confirmacion');
        $this->post(route('admin.telegram-cv.enviar'), $d)->assertSessionHasNoErrors()->assertRedirect();
        $e = TelegramCvEnvio::firstOrFail();
        $this->assertSame('en_cola', $e->estado);
        $this->assertNotNull($e->encolado_en);
        $this->post(route('admin.telegram-cv.enviar'), $d)->assertRedirect();
        $this->assertSame(1, TelegramCvEnvio::count());
        Queue::assertPushed(EnviarTelegramCv::class, 1);
    }

    public function test_correo_confirma_direccion_y_encola_sin_borrador_ni_duplicado(): void
    {
        $d = $this->correo();
        $r = $this->postJson(route('postulaciones.destino'), $d)->assertOk()->assertSee('empleos@example.test');
        $d['confirmacion_envio'] = $r->json('confirmacion');
        $this->post(route('postulaciones.enviar'), $d)->assertSessionHasNoErrors()->assertRedirect();
        $this->assertSame('en_cola', Postulacion::firstOrFail()->estado);
        $this->post(route('postulaciones.enviar'), $d)->assertRedirect();
        $this->assertSame(1, Postulacion::count());
        Queue::assertPushed(EnviarPostulacion::class, 1);
    }

    public function test_no_envia_si_no_confirma_o_si_cambia_el_numero_el_mensaje_o_el_cv(): void
    {
        $d = $this->tg();
        $this->postJson(route('admin.telegram-cv.enviar'), $d)->assertUnprocessable();
        $r = $this->postJson(route('admin.telegram-cv.destino'), $d)->assertOk();
        $d['confirmacion_envio'] = $r->json('confirmacion');
        foreach (['telefono' => '+50599991111', 'mensaje' => 'Modificado', 'diseno' => 'atlas'] as $k => $v) {
            $cambio = $d;
            $cambio[$k] = $v;
            $this->postJson(route('admin.telegram-cv.enviar'), $cambio)->assertUnprocessable();
        }Queue::assertNothingPushed();
        $this->assertSame(0, TelegramCvEnvio::count());
    }

    public function test_confirmacion_caduca_y_no_se_puede_usar_desde_otro_usuario(): void
    {
        $d = $this->correo();
        $r = $this->postJson(route('postulaciones.destino'), $d)->assertOk();
        $d['confirmacion_envio'] = $r->json('confirmacion');
        $this->travel(3)->minutes();
        $this->postJson(route('postulaciones.enviar'), $d)->assertUnprocessable();
        $this->travelBack();
        $otro = User::create(['usuario' => 'OTRO', 'name' => 'Otro', 'email' => 'otro@example.test', 'password' => 'Prueba123456', 'rol' => 'admin', 'activo' => true]);
        $this->actingAs($otro)->postJson(route('postulaciones.enviar'), $d)->assertUnprocessable();
        Queue::assertNothingPushed();
    }

    public function test_correo_no_cambia_destinatario_despues_de_la_confirmacion(): void
    {
        $d = $this->correo();
        $r = $this->postJson(route('postulaciones.destino'), $d)->assertOk();
        $d['confirmacion_envio'] = $r->json('confirmacion');
        PostulacionEmpresa::whereKey($d['empresa_id'])->update(['correo' => 'cambio@example.test']);
        $this->postJson(route('postulaciones.enviar'),$d)->assertUnprocessable();
        Queue::assertNothingPushed();
    }
}
