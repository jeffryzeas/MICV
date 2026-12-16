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
use Illuminate\Support\Facades\Crypt;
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

    // ───────────── Entrar con un código por WhatsApp

    private function plantillaCodigo(): void
    {
        Plantilla::create(['nombre' => Plantilla::SISTEMA['codigo'], 'idioma' => 'es', 'categoria' => 'AUTHENTICATION', 'estado' => 'APPROVED', 'cuerpo' => '*{{1}}* es su código de verificación.']);
    }

    private function codigoEnviado(): string
    {
        return end($this->enviados)['template']['components'][0]['parameters'][0]['text'];
    }

    public function test_verificar_el_numero_en_el_perfil_y_entrar_con_el_codigo(): void
    {
        $this->conectar();
        $this->plantillaCodigo();
        $this->fakeMeta();
        $u = $this->usuario('admin');

        // 1) Verificar el número desde Mi perfil.
        $this->actingAs($u)->get(route('perfil.edit'))->assertOk()->assertSee('Entrar con WhatsApp');
        $this->actingAs($u)->post(route('perfil.whatsapp.enviar'), ['codigo_pais' => '+506', 'numero' => '8888 1234'])->assertSessionHas('mensaje');
        $m = end($this->enviados);
        $this->assertSame(['50688881234', 'micv_codigo_acceso'], [$m['to'], $m['template']['name']]);
        $this->assertSame(['url', '0'], [$m['template']['components'][1]['sub_type'], $m['template']['components'][1]['index']]);
        $this->assertSame($this->codigoEnviado(), $m['template']['components'][1]['parameters'][0]['text']);
        $this->actingAs($u)->post(route('perfil.whatsapp.verificar'), ['codigo' => '000000'])->assertSessionHasErrors('wa_codigo');
        $this->actingAs($u)->post(route('perfil.whatsapp.verificar'), ['codigo' => $this->codigoEnviado()])->assertSessionHas('mensaje');
        $u->refresh();
        $this->assertSame('50688881234', $u->whatsapp_telefono);
        $this->assertNotNull($u->whatsapp_verificado_en);
        $this->assertNotSame('50688881234', DB::table('users')->where('id', $u->id)->value('whatsapp_telefono')); // cifrado
        auth()->logout();
        $this->flushSession();

        // 2) Entrar sin contraseña.
        $this->get(route('login'))->assertSee('Entrar con un código por WhatsApp');
        $this->get(route('login.whatsapp'))->assertOk();
        $anti = ['_t' => Crypt::encryptString((string) (time() - 3))];
        $this->travel(2)->minutes();
        $this->post(route('login.whatsapp.enviar'), ['codigo_pais' => '+506', 'numero' => '8888-1234'] + $anti)->assertRedirect(route('login.whatsapp.codigo'));
        $this->get(route('login.whatsapp.codigo'))->assertOk()->assertSee('+506 8888 1234');
        $this->post(route('login.whatsapp.entrar'), ['codigo' => '111111'])->assertSessionHasErrors('codigo');
        $this->assertGuest();
        $this->post(route('login.whatsapp.entrar'), ['codigo' => $this->codigoEnviado()])->assertRedirect();
        $this->assertAuthenticatedAs($u);
    }

    public function test_numero_desconocido_no_revela_nada_ni_envia(): void
    {
        $this->conectar();
        $this->plantillaCodigo();
        $this->fakeMeta();
        $this->post(route('login.whatsapp.enviar'), ['codigo_pais' => '+506', 'numero' => '8000 0000', '_t' => Crypt::encryptString((string) (time() - 3))])
            ->assertRedirect(route('login.whatsapp.codigo'))->assertSessionHas('mensaje');
        $this->assertSame([], $this->enviados);
        // Apagado desde Conexión: la opción desaparece.
        Cuenta::actual()->update(['login_whatsapp' => false]);
        $this->assertFalse(Acceso::disponible());
        $this->get(route('login.whatsapp'))->assertNotFound();
        $this->get(route('login'))->assertDontSee('Entrar con un código por WhatsApp');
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
}
