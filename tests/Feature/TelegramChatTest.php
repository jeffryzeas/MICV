<?php

namespace Tests\Feature;

use App\Http\Middleware\AceptaTerminos;
use App\Http\Middleware\CorreoVerificado;
use App\Models\TelegramCvCuenta;
use App\Models\User;
use App\Services\TelegramCvCliente;
use App\Services\TelegramCvError;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Mockery;
use Tests\TestCase;

/** Chats de Telegram: listar, leer y responder desde el sistema; el navegador nunca ve el access_hash. */
class TelegramChatTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private $tg;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware([CorreoVerificado::class, AceptaTerminos::class]);
        $this->admin = $this->usuario('admin');
        TelegramCvCuenta::sistema()->update(['api_id' => 12345, 'api_hash' => str_repeat('a', 32), 'estado' => 'conectada', 'sesion' => 'sesion-ficticia', 'telegram_id' => '8476238020', 'telefono' => '+50688887777']);
        $this->tg = Mockery::mock(TelegramCvCliente::class);
        $this->app->instance(TelegramCvCliente::class, $this->tg);
    }

    private function usuario(string $rol): User
    {
        $s = Str::random(8);

        return User::create(['usuario' => $s, 'email' => $s.'@example.test', 'name' => 'Prueba', 'password' => 'Prueba12345678', 'rol' => $rol, 'activo' => true]);
    }

    private function listar(): void
    {
        $this->tg->shouldReceive('operar')->withArgs(fn ($c, $accion) => $accion === 'chats')->andReturn(['chats' => [
            ['id' => '7000000000001', 'access_hash' => '-9000000000000000000', 'nombre' => 'Ana Ruiz', 'usuario' => 'anaruiz', 'telefono' => '+50588887777', 'no_leidos' => 2,
                'ultimo' => ['texto' => '¿Me envía el CV?', 'tipo' => 'texto', 'saliente' => false, 'fecha' => 1797440000]],
        ]]);
    }

    public function test_lista_lee_y_responde_sin_exponer_el_hash(): void
    {
        $this->listar();
        $this->actingAs($this->admin)->get(route('admin.telegram-cv.chat'))->assertOk()->assertSee('tgcLista', false)->assertSee('js/telegram-chat.js', false);
        $r = $this->actingAs($this->admin)->getJson(route('admin.telegram-cv.chat.lista'))->assertOk()->assertJsonPath('0.nombre', 'Ana Ruiz')->assertJsonPath('0.no_leidos', 2);
        $this->assertStringNotContainsString('9000000000000000000', $r->getContent());

        $this->tg->shouldReceive('operar')->once()->withArgs(fn ($c, $accion, $d) => $accion === 'mensajes' && $d['peer'] === ['id' => '7000000000001', 'access_hash' => '-9000000000000000000'] && $d['leer'] === true && $d['desde'] === 0)
            ->andReturn(['mensajes' => [['id' => 11, 'saliente' => false, 'texto' => '¿Me envía el CV?', 'tipo' => 'texto', 'archivo' => '', 'fecha' => 1797440000, 'responde_a' => null]], 'leido' => true, 'visto' => 10]);
        $this->actingAs($this->admin)->getJson(route('admin.telegram-cv.chat.mensajes', ['id' => '7000000000001', 'leer' => 1]))->assertOk()
            ->assertJsonPath('mensajes.0.texto', '¿Me envía el CV?')->assertJsonPath('visto', 10);

        $this->tg->shouldReceive('operar')->once()->withArgs(fn ($c, $accion, $d) => $accion === 'enviar' && $d['tipo'] === 'mensaje' && $d['mensaje'] === 'Claro, ya se lo envío' && $d['peer']['access_hash'] === '-9000000000000000000' && (int) $d['random_id'] > 0)
            ->andReturn(['mensaje_id' => '12']);
        $this->actingAs($this->admin)->postJson(route('admin.telegram-cv.chat.enviar', '7000000000001'), ['texto' => '  Claro, ya se lo envío '])->assertOk()
            ->assertJsonPath('id', 12)->assertJsonPath('saliente', true);
    }

    public function test_no_abre_chats_que_no_salieron_en_la_lista_ni_deja_entrar_a_otros(): void
    {
        $this->tg->shouldNotReceive('operar');
        $this->actingAs($this->admin)->getJson(route('admin.telegram-cv.chat.mensajes', '7000000000999'))->assertNotFound()->assertJsonPath('motivo', 'peer');
        $this->actingAs($this->admin)->postJson(route('admin.telegram-cv.chat.enviar', '7000000000999'), ['texto' => 'Hola'])->assertNotFound();
        $this->actingAs($this->usuario('cliente'))->getJson(route('admin.telegram-cv.chat.lista'))->assertForbidden();
    }

    public function test_cuenta_ocupada_o_desconectada(): void
    {
        $this->tg->shouldReceive('operar')->andThrow(new TelegramCvError('ocupada'));
        $this->actingAs($this->admin)->getJson(route('admin.telegram-cv.chat.lista'))->assertStatus(429)->assertJsonPath('motivo', 'ocupada');
        TelegramCvCuenta::sistema()->update(['estado' => 'desconectada']);
        $this->actingAs($this->admin)->getJson(route('admin.telegram-cv.chat.lista'))->assertStatus(409);
        $this->actingAs($this->admin)->get(route('admin.telegram-cv.chat'))->assertOk()->assertSee('Telegram del sistema no está conectado');
    }
}
