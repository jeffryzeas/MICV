<?php

namespace Tests\Feature;

use App\Http\Middleware\AceptaTerminos;
use App\Http\Middleware\CorreoVerificado;
use App\Models\Cliente;
use App\Models\User;
use App\Models\WhatsApp\Contacto;
use App\Models\WhatsApp\Cuenta;
use App\Models\WhatsApp\Entrega;
use App\Models\WhatsApp\Mensaje;
use App\Models\WhatsApp\Plantilla;
use App\Models\WhatsApp\Respuesta;
use App\Services\PostulacionPdf;
use App\Services\WhatsApp\Acceso;
use App\Services\WhatsApp\Mensajeria;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as Peticion;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Tests\TestCase;

/** WhatsApp como CRM: CV/tarjeta con «¿Desea recibirlo?», entrada con código, etapas, etiquetas, notas y respuestas rápidas. */
class WhatsAppCrmTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    /** @var array<int, array> cuerpos de los mensajes enviados a Meta */
    private array $enviados = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware([CorreoVerificado::class, AceptaTerminos::class]);
        Http::preventStrayRequests();
        $this->admin = $this->usuario('admin');
    }

    private function usuario(string $rol): User
    {
        $s = Str::random(8);

        return User::create(['usuario' => $s, 'email' => $s.'@example.test', 'name' => 'Prueba', 'password' => 'Prueba12345678', 'rol' => $rol, 'activo' => true]);
    }

    private function conectar(): Cuenta
    {
        $c = Cuenta::actual();
        $c->fill(['token' => str_repeat('EAAB', 20), 'phone_number_id' => '1111111111', 'waba_id' => '2222222222', 'numero' => '+506 8888 0000', 'conectado_en' => now(), 'metodo' => 'manual'])->save();

        return $c;
    }

    private function cliente(): Cliente
    {
        $c = new Cliente();
        $c->forceFill(['primer_nombre' => 'Ana', 'primer_apellido' => 'Ruiz', 'tipo_documento' => 'cedula_cr', 'numero_documento' => (string) random_int(100000000, 799999999),
            'pais' => 'CR', 'telefono' => '8765 4321', 'telefono_codigo_pais' => '+506'])->save();

        return $c;
    }

    private function plantillaAviso(): Plantilla
    {
        return Plantilla::create(['nombre' => Plantilla::SISTEMA['aviso'], 'idioma' => 'es', 'categoria' => 'UTILITY', 'estado' => 'APPROVED',
            'cuerpo' => 'Hola {{1}}, {{2}} tiene listo su {{3}} para enviárselo por este chat. ¿Desea recibirlo ahora?',
            'botones' => [['type' => 'QUICK_REPLY', 'text' => 'Sí, enviármelo'], ['type' => 'QUICK_REPLY', 'text' => 'No, gracias']],
            'variables' => [1 => 'primer_nombre', 2 => 'negocio', 3 => 'libre']]);
    }

    private function fakeMeta(): void
    {
        Http::fake([
            'graph.facebook.com/*/media' => Http::response(['id' => 'MEDIA1']),
            'graph.facebook.com/*/messages' => function (Peticion $r) {
                $this->enviados[] = $r->data();

                return Http::response(['messages' => [['id' => 'wamid.'.Str::random(12)]]]);
            },
        ]);
    }

    private function webhook(array $mensaje, string $de = '50687654321')
    {
        $cuerpo = json_encode(['object' => 'whatsapp_business_account', 'entry' => [['id' => '2222222222', 'changes' => [['field' => 'messages', 'value' => [
            'messaging_product' => 'whatsapp', 'metadata' => ['phone_number_id' => '1111111111'],
            'contacts' => [['wa_id' => $de, 'profile' => ['name' => 'Anita']]],
            'messages' => [$mensaje + ['from' => $de, 'id' => 'wamid.'.Str::random(10), 'timestamp' => (string) time()]],
        ]]]]]]);

        return $this->call('POST', route('webhooks.whatsapp.recibir'), [], [], [], $this->transformHeadersToServerVars(['Content-Type' => 'application/json']), $cuerpo);
    }

    // ───────────── CV y tarjeta con «¿Desea recibirlo?»

    public function test_cv_con_aviso_y_al_tocar_si_le_llega_el_pdf(): void
    {
        $this->conectar();
        $this->plantillaAviso();
        $this->fakeMeta();
        $this->mock(PostulacionPdf::class)->shouldReceive('generar')->once()->andReturn('%PDF-1.4 cv');
        $cli = $this->cliente();

        $this->actingAs($this->admin)->postJson(route('whatsapp.ofrecer', [$cli, 'cv']), ['diseno' => 'pro'])
            ->assertOk()->assertJsonPath('estado', 'esperando')->assertJsonPath('ok', true);
        $e = Entrega::firstOrFail();
        $aviso = $this->enviados[0];
        $this->assertSame(Plantilla::SISTEMA['aviso'], $aviso['template']['name']);
        $this->assertSame(['Ana', 'currículum (CV)'], [$aviso['template']['components'][0]['parameters'][0]['text'], $aviso['template']['components'][0]['parameters'][2]['text']]);
        $this->assertSame('micv:'.$e->token.':si', $aviso['template']['components'][1]['parameters'][0]['payload']);
        $this->assertSame(['quick_reply', '1'], [$aviso['template']['components'][2]['sub_type'], $aviso['template']['components'][2]['index']]);

        // El cliente toca «Sí, enviármelo»: el CV sale solo, una sola vez aunque Meta repita el aviso.
        $boton = ['type' => 'button', 'button' => ['text' => 'Sí, enviármelo', 'payload' => 'micv:'.$e->token.':si']];
        $this->webhook($boton)->assertOk();
        $this->webhook($boton)->assertOk();
        $e->refresh();
        $this->assertSame('enviado', $e->estado);
        $doc = collect($this->enviados)->firstWhere('type', 'document');
        $this->assertSame('MEDIA1', $doc['document']['id']);
        $this->assertStringStartsWith('CV_ana_ruiz', $doc['document']['filename']);
        $this->assertSame(1, collect($this->enviados)->where('type', 'document')->count());
        $this->assertSame('cv_enviado', Contacto::firstOrFail()->etapa);
        $this->assertSame('Sí, enviármelo', Mensaje::where('direccion', 'in')->firstOrFail()->cuerpo);
    }

    public function test_si_escrito_cuenta_y_no_responde_amable(): void
    {
        $this->conectar();
        $this->plantillaAviso();
        $this->fakeMeta();
        $this->mock(PostulacionPdf::class)->shouldReceive('generar')->once()->andReturn('%PDF-1.4 cv');
        $cli = $this->cliente();

        // Tarjeta: el cliente contesta «No, gracias».
        $this->actingAs($this->admin)->postJson(route('whatsapp.ofrecer', [$cli, 'tarjeta']))->assertOk()->assertJsonPath('estado', 'esperando');
        $this->webhook(['type' => 'text', 'text' => ['body' => 'No, gracias']])->assertOk();
        $this->assertSame('rechazado', Entrega::firstOrFail()->estado);
        $this->assertStringContainsString('no se lo enviaremos', end($this->enviados)['text']['body']);

        // CV: escribe «sí 👍» en vez de tocar el botón.
        $this->actingAs($this->admin)->postJson(route('whatsapp.ofrecer', [$cli, 'cv']))->assertOk();
        $this->webhook(['type' => 'text', 'text' => ['body' => 'Sí 👍']])->assertOk();
        $this->assertSame('enviado', Entrega::where('tipo', 'cv')->firstOrFail()->estado);
    }

    public function test_con_chat_abierto_sale_directo_y_sin_plantilla_avisa_que_falta(): void
    {
        $this->conectar();
        $this->fakeMeta();
        $this->mock(PostulacionPdf::class)->shouldReceive('generar')->once()->andReturn('%PDF-1.4 cv');
        $cli = $this->cliente();

        // Sin la plantilla «Documento listo» y sin conversación abierta: explica qué falta.
        $this->actingAs($this->admin)->postJson(route('whatsapp.ofrecer', [$cli, 'cv']))->assertStatus(422)->assertSee('Documento listo');
        $this->assertSame(0, Entrega::count());

        // El cliente escribió hoy: el CV sale directo.
        app(Mensajeria::class)->contactoDeCliente($cli)->update(['ultimo_entrante_en' => now()]);
        $this->actingAs($this->admin)->postJson(route('whatsapp.ofrecer', [$cli, 'cv']), ['texto' => 'Aquí está'])->assertOk()->assertJsonPath('estado', 'enviado');
        $this->assertSame('Aquí está', $this->enviados[0]['document']['caption']);
        $this->assertSame([], collect($this->enviados)->where('type', 'template')->all());
    }

    public function test_las_plantillas_del_sistema_se_crean_en_meta(): void
    {
        $this->conectar();
        $cuerpos = [];
        Http::fake(['graph.facebook.com/*/message_templates' => function (Peticion $r) use (&$cuerpos) {
            $cuerpos[] = $r->data();

            return Http::response(['id' => (string) random_int(1000, 9999), 'status' => 'PENDING', 'category' => $r['category']]);
        }]);
        $this->actingAs($this->admin)->post(route('whatsapp.plantillas.sistema', 'codigo'))->assertSessionHas('mensaje');
        $this->actingAs($this->admin)->post(route('whatsapp.plantillas.sistema', 'aviso'))->assertSessionHas('mensaje');
        [$codigo, $aviso] = $cuerpos;
        $this->assertSame(['micv_codigo_acceso', 'AUTHENTICATION'], [$codigo['name'], $codigo['category']]);
        $this->assertSame(['OTP', 'COPY_CODE'], [$codigo['components'][2]['buttons'][0]['type'], $codigo['components'][2]['buttons'][0]['otp_type']]);
        $this->assertTrue($codigo['components'][0]['add_security_recommendation']);
        $this->assertSame(['QUICK_REPLY', 'QUICK_REPLY'], array_column($aviso['components'][2]['buttons'], 'type'));
        $this->assertCount(3, $aviso['components'][0]['example']['body_text'][0]);
        // No se ofrecen para enviar a mano.
        $p = Plantilla::where('nombre', 'micv_documento_listo')->firstOrFail();
        $p->update(['estado' => 'APPROVED']);
        $this->assertFalse($p->enviable());
        $this->assertSame([1 => 'primer_nombre', 2 => 'negocio', 3 => 'libre'], $p->variables);
    }

    // ───────────── WhatsApp no es un medio para iniciar sesión (solo verifica al crear la cuenta)

    public function test_no_hay_entrada_con_codigo_por_whatsapp(): void
    {
        $this->conectar();
        Plantilla::create(['nombre' => Plantilla::SISTEMA['codigo'], 'idioma' => 'es', 'categoria' => 'AUTHENTICATION', 'estado' => 'APPROVED', 'cuerpo' => '*{{1}}* es su código de verificación.']);
        $this->get(route('login'))->assertOk()->assertDontSee('Entrar con un código por WhatsApp');
        $this->get('/login/whatsapp')->assertNotFound();
        $this->actingAs($this->admin)->get(route('perfil.edit'))->assertOk()->assertDontSee('Entrar con WhatsApp');
        $this->actingAs($this->admin)->get(route('whatsapp.conexion'))->assertOk()->assertDontSee('Entrar al sistema con un código por WhatsApp');
        $this->assertTrue(Acceso::puedeEnviarCodigos()); // sigue sirviendo para verificar registros
    }

    // ───────────── CRM

    public function test_etapa_etiquetas_notas_fijar_archivar_y_filtros(): void
    {
        $this->conectar();
        $cli = $this->cliente();
        $k = app(Mensajeria::class)->contactoDeCliente($cli);
        $otro = Contacto::create(['wa_id' => '50611112222', 'ultimo_mensaje_en' => now()]);

        $this->actingAs($this->admin)->patchJson(route('whatsapp.api.contacto', $k), [
            'etapa' => 'interesado', 'etiquetas' => ['Urgente', ' urgente ', 'Costa Rica'], 'notas' => 'Quiere el CV en inglés', 'fijado' => true,
        ])->assertOk()->assertJsonPath('contacto.etapa', 'interesado')->assertJsonPath('contacto.etiquetas', ['Urgente', 'Costa Rica'])
            ->assertJsonPath('ficha.notas', 'Quiere el CV en inglés')->assertJsonPath('ficha.cliente.id', $cli->id);
        $this->assertNotSame('Quiere el CV en inglés', DB::table('whatsapp_contactos')->where('id', $k->id)->value('notas'));
        $this->actingAs($this->admin)->patchJson(route('whatsapp.api.contacto', $k), ['etapa' => 'inventada'])->assertStatus(422);

        $lista = fn (array $q = []) => collect($this->actingAs($this->admin)->getJson(route('whatsapp.api.contactos', $q))->assertOk()->json())->pluck('id')->all();
        $this->assertSame([$k->id, $otro->id], $lista()); // fijado primero
        $this->assertSame([$k->id], $lista(['etapa' => 'interesado']));
        $this->assertSame([$k->id], $lista(['etiqueta' => 'Urgente']));
        $this->actingAs($this->admin)->patchJson(route('whatsapp.api.contacto', $otro), ['archivado' => true, 'no_leido' => true])->assertOk()->assertJsonPath('contacto.no_leidos', 1);
        $this->assertSame([$k->id], $lista());
        $this->assertSame([$otro->id], $lista(['filtro' => 'archivados']));

        // Si el archivado escribe, vuelve a la bandeja.
        $this->webhook(['type' => 'text', 'text' => ['body' => 'Hola']], '50611112222')->assertOk();
        $this->assertFalse($otro->refresh()->archivado);

        // Vincular un contacto suelto a un cliente.
        $this->actingAs($this->admin)->patchJson(route('whatsapp.api.contacto', $otro), ['cliente_id' => $cli->id])->assertOk()->assertJsonPath('contacto.cliente.id', $cli->id);
        $this->actingAs($this->admin)->getJson(route('whatsapp.api.conversacion', $k))->assertOk()->assertJsonStructure(['ficha' => ['notas', 'cliente', 'entregas']]);
    }

    public function test_respuestas_rapidas(): void
    {
        $this->actingAs($this->admin)->postJson(route('whatsapp.api.respuestas.guardar'), ['atajo' => 'Precios', 'texto' => 'Hola {nombre}, el CV cuesta…'])
            ->assertOk()->assertJsonPath('0.atajo', 'precios');
        $this->actingAs($this->admin)->postJson(route('whatsapp.api.respuestas.guardar'), ['atajo' => 'precios', 'texto' => 'Otro'])->assertStatus(422);
        $this->actingAs($this->admin)->postJson(route('whatsapp.api.respuestas.guardar'), ['atajo' => 'con espacio', 'texto' => 'x'])->assertStatus(422);
        $r = Respuesta::firstOrFail();
        $this->actingAs($this->admin)->postJson(route('whatsapp.api.respuestas.guardar'), ['id' => $r->id, 'atajo' => 'precios', 'texto' => 'Nuevo'])->assertOk()->assertJsonPath('0.texto', 'Nuevo');
        $this->actingAs($this->admin)->deleteJson(route('whatsapp.api.respuestas.borrar', $r))->assertOk()->assertJsonCount(0);
        $this->actingAs($this->usuario('cliente'))->getJson(route('whatsapp.api.respuestas'))->assertForbidden();
    }

    public function test_whatsapp_aparece_en_la_ficha_la_tarjeta_y_el_panel(): void
    {
        $this->conectar();
        $this->plantillaAviso();
        $cli = $this->cliente();
        $this->actingAs($this->admin)->get(route('clientes.show', $cli))->assertOk()->assertSee("jzCv('whatsapp')", false)->assertSee('data-wa-enviar="tarjeta"', false)->assertSee('Chat de WhatsApp');
        $this->actingAs($this->admin)->get(route('tarjetas.editar', $cli))->assertOk()->assertSee(route('tarjetas.whatsapp', $cli), false);
        $this->actingAs($this->admin)->get(route('dashboard'))->assertOk()->assertSee('Esperan «Sí»');
        $this->actingAs($this->admin)->get(route('whatsapp.index', ['cliente' => $cli->id, 'accion' => 'tarjeta']))->assertOk()->assertSee('wabPanel', false);
        $this->actingAs($this->admin)->get(route('whatsapp.plantillas'))->assertOk()->assertSee('Plantillas del sistema');
    }

    public function test_plantillas_en_revision_se_actualizan_solas_y_diagnostico(): void
    {
        $this->conectar();
        Plantilla::create(['nombre' => Plantilla::SISTEMA['codigo'], 'idioma' => 'es', 'categoria' => 'AUTHENTICATION', 'estado' => 'PENDING', 'meta_id' => '555', 'cuerpo' => 'x']);
        $this->artisan('whatsapp:estado')->expectsOutputToContain('Registro: opción WhatsApp .................. NO')->assertSuccessful();
        Http::fake(['graph.facebook.com/*/message_templates*' => Http::response(['data' => [
            ['id' => '555', 'name' => 'micv_codigo_acceso', 'language' => 'es', 'status' => 'APPROVED', 'category' => 'AUTHENTICATION', 'components' => [['type' => 'BODY', 'text' => '*{{1}}* es su código de verificación.']]],
        ]])]);
        $this->actingAs($this->admin)->get(route('whatsapp.plantillas'))->assertOk();
        $this->assertSame('APPROVED', Plantilla::firstOrFail()->estado);
        $this->assertTrue(Acceso::puedeEnviarCodigos());
        $this->artisan('whatsapp:plantillas')->assertSuccessful(); // ya no hay en revisión: no pregunta a Meta
        Http::assertSentCount(1);
        $this->artisan('whatsapp:estado')->expectsOutputToContain('Registro: opción WhatsApp .................. SÍ')->assertSuccessful();
    }

    // ───────────── como el chat del sistema: notas de voz, reacciones e historial

    public function test_nota_de_voz_se_convierte_y_va_como_voz(): void
    {
        $this->conectar();
        $this->fakeMeta();
        $this->webhook(['type' => 'text', 'text' => ['body' => 'Hola'], 'id' => 'wamid.HOLA'])->assertOk();
        $k = Contacto::firstOrFail();
        $tmp = tempnam(sys_get_temp_dir(), 'voz').'.webm';
        \App\Services\ChatAdjunto::ffmpeg(['-f', 'lavfi', '-i', 'sine=frequency=300:duration=2', '-ac', '2', '-c:a', 'libopus', $tmp], 30);

        $r = $this->actingAs($this->admin)->post(route('whatsapp.api.enviar', $k), ['modo' => 'voz', 'archivo' => new \Illuminate\Http\UploadedFile($tmp, 'voz.webm', 'audio/webm', null, true),
            'duracion' => '2.1', 'ondas' => '10,50,900', 'responde_a' => 'wamid.HOLA'], ['Accept' => 'application/json'])->assertOk();
        @unlink($tmp);
        $r->assertJsonPath('mensaje.voz', true)->assertJsonPath('mensaje.duracion', 2)->assertJsonPath('mensaje.ondas', [10, 50, 100])->assertJsonPath('mensaje.mime', 'audio/ogg');
        $m = Mensaje::where('direccion', 'out')->firstOrFail();
        $this->assertStringStartsWith('OggS', (string) \Illuminate\Support\Facades\Storage::disk('local')->get($m->archivo));
        $env = $this->enviados[0];
        $this->assertSame(['audio', 'MEDIA1', true, 'wamid.HOLA'], [$env['type'], $env['audio']['id'], $env['audio']['voice'], $env['context']['message_id']]);

        // Algo que no es audio no se manda.
        $this->post(route('whatsapp.api.enviar', $k), ['modo' => 'voz', 'archivo' => \Illuminate\Http\UploadedFile::fake()->createWithContent('voz.webm', 'no soy audio')], ['Accept' => 'application/json'])->assertStatus(422);
        $this->assertCount(1, $this->enviados);
    }

    public function test_reacciones_van_pegadas_al_mensaje(): void
    {
        $this->conectar();
        $this->fakeMeta();
        $this->webhook(['type' => 'text', 'text' => ['body' => 'Hola'], 'id' => 'wamid.HOLA'])->assertOk();
        $m = Mensaje::firstOrFail();
        $k = $m->contacto;

        $this->actingAs($this->admin)->postJson(route('whatsapp.mensajes.reaccion', $m), ['emoji' => '👍'])->assertOk()->assertJsonPath('reacciones.yo', '👍');
        $this->assertSame(['message_id' => 'wamid.HOLA', 'emoji' => '👍'], $this->enviados[0]['reaction']);

        // La del cliente no crea un mensaje nuevo ni suma «no leídos»; vacía = la quitó.
        $antes = $k->refresh()->no_leidos;
        $this->webhook(['type' => 'reaction', 'reaction' => ['message_id' => 'wamid.HOLA', 'emoji' => '❤️']])->assertOk();
        $this->assertSame(1, Mensaje::count());
        $this->assertSame($antes, $k->refresh()->no_leidos);
        $this->assertEquals(['yo' => '👍', 'el' => '❤️'], $m->refresh()->datos['reacciones']);
        $this->getJson(route('whatsapp.api.contacto', $k).'?despues='.$m->id)->assertOk()->assertJsonPath('reacciones.'.$m->id.'.el', '❤️');
        $this->webhook(['type' => 'reaction', 'reaction' => ['message_id' => 'wamid.HOLA']])->assertOk();
        $this->assertSame(['yo' => '👍'], $m->refresh()->datos['reacciones']);
        $this->postJson(route('whatsapp.mensajes.reaccion', $m), ['emoji' => null])->assertOk();
        $this->assertNull($m->refresh()->datos);

        // Fuera de las 24 horas, WhatsApp no deja reaccionar.
        $k->update(['ultimo_entrante_en' => now()->subDays(2)]);
        $this->postJson(route('whatsapp.mensajes.reaccion', $m), ['emoji' => '👍'])->assertStatus(422);
        $this->actingAs($this->usuario('cliente'))->postJson(route('whatsapp.mensajes.reaccion', $m), ['emoji' => '👍'])->assertForbidden();
    }

    public function test_el_historial_se_carga_por_partes(): void
    {
        $this->conectar();
        $k = Contacto::create(['wa_id' => '50688880000', 'no_leidos' => 3]);
        foreach (range(1, 120) as $i) {
            Mensaje::create(['contacto_id' => $k->id, 'direccion' => 'in', 'tipo' => 'text', 'cuerpo' => 'm'.$i, 'estado' => 'recibido', 'enviado_en' => now()->subMinutes(200 - $i)]);
        }
        $r = $this->actingAs($this->admin)->getJson(route('whatsapp.api.contacto', $k))->assertOk()->assertJsonCount(100, 'mensajes')->assertJsonPath('mas', true)->assertJsonPath('sin_leer', 3);
        $this->assertSame('m120', $r->json('mensajes.99.texto'));
        $r = $this->getJson(route('whatsapp.api.contacto', $k).'?saltar=100')->assertOk()->assertJsonCount(20, 'mensajes')->assertJsonPath('mas', false);
        $this->assertSame(['m1', 'm20'], [$r->json('mensajes.0.texto'), $r->json('mensajes.19.texto')]);
    }
}
