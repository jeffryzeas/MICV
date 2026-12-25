<?php

namespace Tests\Feature;

use App\Http\Middleware\AceptaTerminos;
use App\Http\Middleware\CorreoVerificado;
use App\Models\Cliente;
use App\Models\User;
use App\Models\WhatsApp\Contacto;
use App\Models\WhatsApp\Cuenta;
use App\Models\WhatsApp\Mensaje;
use App\Models\WhatsApp\Plantilla;
use App\Services\WhatsApp\Mensajeria;
use App\Services\WhatsApp\PlantillasSugeridas;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as Peticion;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Tests\TestCase;

class WhatsAppSaludoTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private array $enviados = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware([CorreoVerificado::class, AceptaTerminos::class]);
        Http::preventStrayRequests();
        $this->admin = User::create(['usuario' => 'JEFE', 'email' => 'jefe@example.test', 'name' => 'Jefe', 'password' => 'Prueba12345678', 'rol' => 'admin', 'activo' => true]);
        Cuenta::actual()->fill(['token' => str_repeat('EAAB', 20), 'phone_number_id' => '1111111111', 'waba_id' => '2222222222', 'numero' => '+506 8888 0000', 'conectado_en' => now(), 'metodo' => 'manual'])->save();
    }

    private function contacto(): Contacto
    {
        $c = new Cliente();
        $c->forceFill(['primer_nombre' => 'Ana', 'primer_apellido' => 'Ruiz', 'tipo_documento' => 'cedula_cr', 'numero_documento' => '102340567', 'pais' => 'CR', 'telefono' => '8765 4321', 'telefono_codigo_pais' => '+506'])->save();

        return app(Mensajeria::class)->contactoDeCliente($c);
    }

    private function meta(): void
    {
        Http::fake(['graph.facebook.com/*/messages' => function (Peticion $r) {
            if (($r['status'] ?? '') !== 'read') {
                $this->enviados[] = $r->data();
            }

            return Http::response(['messages' => [['id' => 'wamid.'.Str::random(12)]]]);
        }]);
    }

    private function aprobada(): Plantilla
    {
        return Plantilla::create(['nombre' => Plantilla::SISTEMA['saludo'], 'idioma' => 'es', 'categoria' => 'UTILITY', 'estado' => 'APPROVED',
            'cuerpo' => 'Hola {{1}}, {{2}}. {{3}} tiene un mensaje para usted. Toque «Ver mensaje» para leerlo.', 'botones' => [['type' => 'QUICK_REPLY', 'text' => 'Ver mensaje']],
            'variables' => [1 => 'primer_nombre', 2 => 'saludo', 3 => 'negocio']]);
    }

    private function toca(array $mensaje): void
    {
        $cuerpo = json_encode(['object' => 'whatsapp_business_account', 'entry' => [['id' => '2222222222', 'changes' => [['field' => 'messages', 'value' => [
            'messaging_product' => 'whatsapp', 'metadata' => ['phone_number_id' => '1111111111'], 'contacts' => [['wa_id' => '50687654321', 'profile' => ['name' => 'Anita']]],
            'messages' => [$mensaje + ['from' => '50687654321', 'id' => 'wamid.'.Str::random(10), 'timestamp' => (string) time()]],
        ]]]]]]);
        $this->call('POST', route('webhooks.whatsapp.recibir'), [], [], [], $this->transformHeadersToServerVars(['Content-Type' => 'application/json']), $cuerpo)->assertOk();
    }

    public function test_saludo_segun_la_hora_de_la_persona(): void
    {
        $h = fn (string $utc, string $wa) => Mensajeria::saludo($wa, Carbon::parse($utc, 'UTC'));
        config(['app.timezone' => 'America/Costa_Rica']);
        $this->assertSame('buenos días', $h('2026-12-24 14:00', '50687654321'));   // 8:00 a. m.
        $this->assertSame('buenas tardes', $h('2026-12-24 18:00', '50587654321')); // 12:00 m. d.
        $this->assertSame('buenas noches', $h('2026-12-25 00:00', '50687654321')); // 6:00 p. m.
        $this->assertSame('buenas tardes', $h('2026-12-24 17:30', '50761234567')); // Panamá va una hora adelante
    }

    public function test_escribo_lo_que_quiero_y_sale_al_tocar_ver_mensaje(): void
    {
        $this->aprobada();
        $k = $this->contacto();
        $this->meta();
        $enviar = fn (string $t) => $this->actingAs($this->admin)->postJson(route('whatsapp.api.enviar', $k), ['modo' => 'texto', 'texto' => $t]);
        $enviar('Su CV ya está listo, ¿se lo mando?')->assertOk()->assertJsonPath('mensaje.estado', 'esperando');
        $enviar('También le hice la tarjeta.')->assertOk()->assertJsonPath('mensaje.estado', 'esperando');

        // Un solo aviso, con el saludo de la hora
        $this->assertCount(1, $this->enviados);
        $t = $this->enviados[0]['template'];
        $this->assertSame('micv_inicio_conversacion', $t['name']);
        $this->assertSame('Ana', $t['components'][0]['parameters'][0]['text']);
        $this->assertSame(Mensajeria::saludo('50687654321'), $t['components'][0]['parameters'][1]['text']);
        $this->assertSame('msj:ver', $t['components'][1]['parameters'][0]['payload']);

        $this->toca(['type' => 'button', 'button' => ['text' => 'Ver mensaje', 'payload' => 'msj:ver']]);
        $this->app->terminate();
        $this->assertSame(['Su CV ya está listo, ¿se lo mando?', 'También le hice la tarjeta.'], array_map(fn ($e) => $e['text']['body'], array_slice($this->enviados, 1)));
        $this->assertSame(0, Mensaje::where('estado', 'esperando')->count());

        // Tocar otra vez no repite nada
        $this->toca(['type' => 'button', 'button' => ['text' => 'Ver mensaje', 'payload' => 'msj:ver']]);
        $this->app->terminate();
        $this->assertCount(3, $this->enviados);
    }

    public function test_si_responde_baja_no_se_le_manda(): void
    {
        $this->aprobada();
        $k = $this->contacto();
        $this->meta();
        $this->actingAs($this->admin)->postJson(route('whatsapp.api.enviar', $k), ['modo' => 'texto', 'texto' => 'Hola'])->assertOk();
        $this->toca(['type' => 'text', 'text' => ['body' => 'BAJA']]);
        $this->app->terminate();
        $this->assertCount(1, $this->enviados);
        $this->assertSame('cancelado', Mensaje::where('tipo', 'text')->where('direccion', 'out')->first()->estado);
    }

    public function test_sin_plantilla_aprobada_avisa_y_se_puede_cancelar_la_espera(): void
    {
        $k = $this->contacto();
        $this->meta();
        $this->actingAs($this->admin)->postJson(route('whatsapp.api.enviar', $k), ['modo' => 'texto', 'texto' => 'Hola'])->assertStatus(422);
        $this->assertCount(0, $this->enviados);
        $this->aprobada();
        $id = $this->actingAs($this->admin)->postJson(route('whatsapp.api.enviar', $k), ['modo' => 'texto', 'texto' => 'Hola'])->json('mensaje.id');
        $this->actingAs($this->admin)->postJson(route('whatsapp.mensajes.cancelar', $id))->assertOk();
        $this->toca(['type' => 'text', 'text' => ['body' => 'Buenas']]);
        $this->app->terminate();
        $this->assertCount(1, $this->enviados);
    }

    public function test_plantillas_para_revision_cumplen_lo_que_pide_meta(): void
    {
        $pedidos = [];
        Http::fake(['graph.facebook.com/*/message_templates' => function (Peticion $r) use (&$pedidos) {
            $pedidos[] = $r->data();

            return Http::response(['id' => (string) random_int(1000, 999999), 'status' => 'PENDING', 'category' => $r['category']]);
        }]);
        foreach (PlantillasSugeridas::todas() as $s) {
            $d = $s['datos'];
            $this->assertMatchesRegularExpression('/^[a-z0-9_]+$/', $d['nombre']);
            $this->assertLessThanOrEqual(60, mb_strlen((string) $d['pie']));
            foreach ($d['respuestas'] as $b) {
                $this->assertLessThanOrEqual(25, mb_strlen($b));
            }
            preg_match_all('/\{\{(\d+)\}\}/', $d['cuerpo'], $m);
            $this->assertSame(range(1, count($d['variables'])), array_map('intval', $m[1]));
            $this->assertSame(array_keys($d['variables']), array_keys($d['ejemplos']));
            if ($d['categoria'] === 'MARKETING') {
                $this->assertStringContainsString('BAJA', $d['pie']);
            }
        }
        $this->actingAs($this->admin)->get(route('whatsapp.plantillas'))->assertOk()->assertSee('Inicio de conversación')->assertSee('Plantillas listas para revisión');
        $this->actingAs($this->admin)->post(route('whatsapp.plantillas.sistema', 'saludo'))->assertSessionHas('mensaje');
        $this->actingAs($this->admin)->post(route('whatsapp.plantillas.sugerida', 'todas'))->assertSessionHas('mensaje');
        $this->assertCount(1 + count(PlantillasSugeridas::todas()), $pedidos);
        $this->assertSame('Ver mensaje', $pedidos[0]['components'][2]['buttons'][0]['text']);
        // Volver a tocar no las duplica
        $this->actingAs($this->admin)->post(route('whatsapp.plantillas.sugerida', 'todas'));
        $this->assertCount(1 + count(PlantillasSugeridas::todas()), $pedidos);
    }
}
