<?php

namespace Tests\Feature;

use App\Http\Middleware\AceptaTerminos;
use App\Http\Middleware\CorreoVerificado;
use App\Models\Cliente;
use App\Models\Cyber;
use App\Models\User;
use App\Models\WhatsApp\Contacto;
use App\Models\WhatsApp\Cuenta;
use App\Models\WhatsApp\Mensaje;
use App\Models\WhatsApp\Plantilla;
use App\Services\PostulacionPdf;
use App\Services\WhatsApp\Mensajeria;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as Peticion;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Tests\TestCase;

class WhatsAppTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware([CorreoVerificado::class, AceptaTerminos::class]);
        Http::preventStrayRequests();
        $this->admin = $this->usuario('admin');
    }

    private function usuario(string $rol, ?Cyber $cy = null): User
    {
        $s = Str::random(8);

        return User::create(['usuario' => $s, 'email' => $s.'@example.test', 'name' => 'Prueba', 'password' => 'Prueba12345678', 'rol' => $rol, 'cyber_id' => $cy?->id, 'activo' => true]);
    }

    private function conectar(array $extra = []): Cuenta
    {
        $c = Cuenta::actual();
        $c->fill($extra + ['token' => str_repeat('EAAB', 20), 'phone_number_id' => '1111111111', 'waba_id' => '2222222222', 'numero' => '+506 8888 0000', 'conectado_en' => now(), 'metodo' => 'manual'])->save();

        return $c;
    }

    private function cliente(array $extra = []): Cliente
    {
        $c = new Cliente();
        $c->forceFill($extra + [
            'primer_nombre' => 'Ana', 'primer_apellido' => 'Ruiz', 'tipo_documento' => 'cedula_cr', 'numero_documento' => (string) random_int(100000000, 799999999),
            'pais' => 'CR', 'telefono' => '8765 4321', 'telefono_codigo_pais' => '+506',
        ])->save();

        return $c;
    }

    private function webhook(array $value, string $campo = 'messages', ?string $secreto = null)
    {
        $cuerpo = json_encode(['object' => 'whatsapp_business_account', 'entry' => [['id' => '2222222222', 'changes' => [['field' => $campo, 'value' => $value]]]]]);
        $cab = ['Content-Type' => 'application/json'];
        if ($secreto) {
            $cab['X-Hub-Signature-256'] = 'sha256='.hash_hmac('sha256', $cuerpo, $secreto);
        }

        return $this->call('POST', route('webhooks.whatsapp.recibir'), [], [], [], $this->transformHeadersToServerVars($cab), $cuerpo);
    }

    private function entrante(string $de, string $texto, string $id = null, ?int $ts = null): array
    {
        return ['messaging_product' => 'whatsapp', 'metadata' => ['phone_number_id' => '1111111111'],
            'contacts' => [['wa_id' => $de, 'profile' => ['name' => 'Anita']]],
            'messages' => [['from' => $de, 'id' => $id ?? 'wamid.'.Str::random(10), 'timestamp' => (string) ($ts ?? time()), 'type' => 'text', 'text' => ['body' => $texto]]]];
    }

    public function test_solo_el_administrador_y_el_webhook_es_publico(): void
    {
        $cy = Cyber::create(['codigo' => Str::upper(Str::random(8)), 'nombre' => 'N', 'activo' => true]);
        foreach ([$this->usuario('cyber', $cy), $this->usuario('cliente')] as $u) {
            $this->actingAs($u)->get(route('whatsapp.index'))->assertForbidden();
            $this->actingAs($u)->get(route('whatsapp.conexion'))->assertForbidden();
        }
        foreach (['index', 'programados', 'plantillas', 'conexion'] as $p) {
            $this->actingAs($this->admin)->get(route('whatsapp.'.$p))->assertOk();
        }
        auth()->logout();
        $token = Cuenta::actual()->verify_token;
        $this->get(route('webhooks.whatsapp', ['hub.mode' => 'subscribe', 'hub.verify_token' => $token, 'hub.challenge' => '12345']))->assertOk()->assertSee('12345');
        $this->get(route('webhooks.whatsapp', ['hub.mode' => 'subscribe', 'hub.verify_token' => 'malo', 'hub.challenge' => '1']))->assertForbidden();
    }

    public function test_cabeceras_para_la_ventana_de_meta(): void
    {
        $r = $this->actingAs($this->admin)->get(route('whatsapp.conexion'));
        $this->assertStringContainsString('https://connect.facebook.net', $r->headers->get('Content-Security-Policy'));
        $this->assertSame('same-origin-allow-popups', $r->headers->get('Cross-Origin-Opener-Policy'));
        $otra = $this->actingAs($this->admin)->get(route('whatsapp.index'));
        $this->assertStringNotContainsString('facebook', $otra->headers->get('Content-Security-Policy'));
        $this->assertSame('same-origin', $otra->headers->get('Cross-Origin-Opener-Policy'));
    }

    public function test_vincular_con_meta_registro_integrado(): void
    {
        Cuenta::actual()->update(['app_id' => '123456789', 'app_secret' => str_repeat('ab', 16), 'config_id' => '987654321']);
        Http::fake([
            'graph.facebook.com/*/oauth/access_token*' => Http::response(['access_token' => 'TOKENNEGOCIO123', 'token_type' => 'bearer']),
            'graph.facebook.com/*/2222222222/subscribed_apps' => Http::response(['success' => true]),
            'graph.facebook.com/*/1111111111/register' => Http::response(['success' => true]),
            'graph.facebook.com/*/1111111111*' => Http::response(['display_phone_number' => '+506 8888 0000', 'verified_name' => 'Mi CV', 'quality_rating' => 'GREEN', 'messaging_limit_tier' => 'TIER_250']),
            'graph.facebook.com/*/debug_token*' => Http::response(['data' => ['expires_at' => 0, 'is_valid' => true]]),
        ]);
        $this->actingAs($this->admin)->postJson(route('whatsapp.conexion.completar'), ['code' => 'CODIGO', 'waba_id' => '2222222222', 'phone_number_id' => '1111111111'])
            ->assertOk()->assertJsonPath('numero', '+506 8888 0000');
        $c = Cuenta::actual();
        $this->assertTrue($c->conectada());
        $this->assertSame('TOKENNEGOCIO123', $c->token);
        $this->assertSame('GREEN', $c->calidad);
        $this->assertNotNull($c->pin);
        $this->assertStringNotContainsString('TOKENNEGOCIO123', (string) DB::table('whatsapp_cuenta')->value('token'));
        Http::assertSent(fn (Peticion $r) => str_contains($r->url(), 'oauth/access_token') && $r['client_secret'] === str_repeat('ab', 16));
        Http::assertSent(fn (Peticion $r) => str_ends_with($r->url(), '/register') && $r['messaging_product'] === 'whatsapp' && strlen($r['pin']) === 6);
        // El webhook necesita https: en pruebas queda el aviso, sin romper la vinculación.
        $this->assertStringContainsString('https', (string) $c->ultimo_error);
    }

    public function test_conexion_manual_y_llave_mala(): void
    {
        Http::fake([
            'graph.facebook.com/*/999*' => Http::response(['error' => ['code' => 190, 'message' => 'Invalid OAuth access token']], 400),
            'graph.facebook.com/*/2222222222/subscribed_apps' => Http::response(['success' => true]),
            'graph.facebook.com/*/1111111111*' => Http::response(['display_phone_number' => '+506 8888 0000', 'verified_name' => 'Mi CV']),
        ]);
        $token = str_repeat('EAAB1', 15);
        $this->actingAs($this->admin)->post(route('whatsapp.conexion.manual'), ['phone_number_id' => '99999', 'waba_id' => '2222222222', 'token' => $token])
            ->assertSessionHasErrors(['token' => 'La llave de acceso de Meta venció o fue revocada. Vuelva a vincular WhatsApp.']);
        $this->assertFalse(Cuenta::actual()->conectada());
        $this->actingAs($this->admin)->post(route('whatsapp.conexion.manual'), ['phone_number_id' => '1111111111', 'waba_id' => '2222222222', 'token' => $token])->assertSessionHasNoErrors();
        $this->assertTrue(Cuenta::actual()->conectada());
        $this->assertSame('+506 8888 0000', Cuenta::actual()->numero);
    }

    public function test_llega_un_mensaje_firmado_se_vincula_al_cliente_y_abre_las_24_horas(): void
    {
        $secreto = str_repeat('cd', 16);
        $this->conectar(['app_id' => '123', 'app_secret' => $secreto]);
        $cli = $this->cliente();
        $this->webhook($this->entrante('50687654321', 'Hola, ¿mi CV?'))->assertStatus(401); // sin firma
        $this->webhook($this->entrante('50687654321', 'Hola, ¿mi CV?', 'wamid.A1'), 'messages', $secreto)->assertOk();
        $this->webhook($this->entrante('50687654321', 'Hola, ¿mi CV?', 'wamid.A1'), 'messages', $secreto)->assertOk(); // repetido
        $k = Contacto::firstOrFail();
        $this->assertSame($cli->id, $k->cliente_id);
        $this->assertSame('Anita', $k->nombre_perfil);
        $this->assertTrue($k->ventanaAbierta());
        $this->assertSame(1, $k->no_leidos);
        $this->assertSame(1, Mensaje::count());
        $this->assertSame('Hola, ¿mi CV?', Mensaje::first()->cuerpo);
        $this->assertNotNull(Cuenta::actual()->webhook_recibido_en);
        $this->assertStringNotContainsString('mi CV', (string) DB::table('whatsapp_mensajes')->value('cuerpo')); // cifrado

        // Al abrir la conversación se marca como leído (doble check azul al cliente).
        Http::fake(['graph.facebook.com/*/messages' => Http::response(['success' => true])]);
        $this->actingAs($this->admin)->getJson(route('whatsapp.api.conversacion', $k))->assertOk()->assertJsonPath('contacto.ventana', true)->assertJsonCount(1, 'mensajes');
        Http::assertSent(fn (Peticion $r) => $r['status'] === 'read' && $r['message_id'] === 'wamid.A1');
        $this->assertSame(0, $k->refresh()->no_leidos);
    }

    public function test_texto_libre_solo_dentro_de_las_24_horas(): void
    {
        $this->conectar();
        Http::fake(['graph.facebook.com/*/messages' => Http::response(['messages' => [['id' => 'wamid.OUT1']]])]);
        $k = Contacto::create(['wa_id' => '50687654321']);
        $this->actingAs($this->admin)->postJson(route('whatsapp.api.enviar', $k), ['modo' => 'texto', 'texto' => 'Hola'])
            ->assertStatus(422)->assertJsonPath('mensaje.estado', 'fallido');
        Http::assertNothingSent();
        $k->update(['ultimo_entrante_en' => now()->subHours(3)]);
        $this->actingAs($this->admin)->postJson(route('whatsapp.api.enviar', $k), ['modo' => 'texto', 'texto' => 'Hola *Ana*, ya está'])
            ->assertOk()->assertJsonPath('mensaje.estado', 'enviado');
        Http::assertSent(fn (Peticion $r) => $r['to'] === '50687654321' && $r['type'] === 'text' && $r['text']['body'] === 'Hola *Ana*, ya está');
        $this->assertSame('wamid.OUT1', Mensaje::latest('id')->first()->wamid);
    }

    public function test_estados_no_retroceden_y_errores_se_explican(): void
    {
        $this->conectar();
        $k = Contacto::create(['wa_id' => '50687654321']);
        $m = Mensaje::create(['contacto_id' => $k->id, 'direccion' => 'out', 'tipo' => 'text', 'cuerpo' => 'x', 'wamid' => 'wamid.Z', 'estado' => 'enviado']);
        $st = fn ($s, $extra = []) => $this->webhook(['metadata' => ['phone_number_id' => '1111111111'], 'statuses' => [['id' => 'wamid.Z', 'status' => $s] + $extra]]);
        $st('read');
        $st('delivered');
        $this->assertSame('leido', $m->refresh()->estado);
        $st('failed', ['errors' => [['code' => 131047, 'title' => 'Re-engagement message']]]);
        $this->assertSame('fallido', $m->refresh()->estado);
        $this->assertStringContainsString('24 horas', $m->error);
    }

    public function test_plantilla_con_datos_del_cliente_y_tope_diario(): void
    {
        $this->conectar();
        Http::fake(['graph.facebook.com/*/messages' => Http::response(['messages' => [['id' => 'wamid.T'.Str::random(5)]]])]);
        $cli = $this->cliente();
        $k = app(Mensajeria::class)->contactoDeCliente($cli);
        $this->assertSame('50687654321', $k->wa_id);
        $p = Plantilla::create(['nombre' => 'recordatorio', 'idioma' => 'es', 'categoria' => 'UTILITY', 'estado' => 'APPROVED', 'cuerpo' => 'Hola {{1}}, su cita es el {{2}}.', 'variables' => [1 => 'primer_nombre', 2 => 'libre']]);
        $this->actingAs($this->admin)->postJson(route('whatsapp.api.enviar', $k), ['modo' => 'plantilla', 'plantilla_id' => $p->id, 'valores' => [2 => '']])
            ->assertStatus(422)->assertJsonPath('message', 'Falta el dato {{2}} de la plantilla.');
        $this->actingAs($this->admin)->postJson(route('whatsapp.api.enviar', $k), ['modo' => 'plantilla', 'plantilla_id' => $p->id, 'valores' => [2 => "lunes\n3 p. m."]])
            ->assertOk()->assertJsonPath('mensaje.texto', 'Hola Ana, su cita es el lunes 3 p. m..');
        Http::assertSent(fn (Peticion $r) => $r['type'] === 'template' && $r['template']['name'] === 'recordatorio' && $r['template']['language']['code'] === 'es'
            && $r['template']['components'][0]['parameters'][0]['text'] === 'Ana' && $r['template']['components'][0]['parameters'][1]['text'] === 'lunes 3 p. m.');

        Cuenta::actual()->update(['limite_diario' => 1]);
        $this->actingAs($this->admin)->postJson(route('whatsapp.api.enviar', $k), ['modo' => 'plantilla', 'plantilla_id' => $p->id, 'valores' => [2 => 'martes']])
            ->assertStatus(422)->assertJsonPath('mensaje.estado', 'fallido');
        $this->assertStringContainsString('tope diario', Mensaje::latest('id')->first()->error);
    }

    public function test_programados_y_baja(): void
    {
        $this->conectar();
        Http::fake(['graph.facebook.com/*/messages' => Http::response(['messages' => [['id' => 'wamid.P']]])]);
        $k = Contacto::create(['wa_id' => '50687654321', 'ultimo_entrante_en' => now()]);
        $cuando = now()->addHours(2)->format('Y-m-d\TH:i');
        $this->actingAs($this->admin)->postJson(route('whatsapp.api.enviar', $k), ['modo' => 'texto', 'texto' => 'Recordatorio', 'cuando' => $cuando])
            ->assertOk()->assertJsonPath('mensaje.estado', 'programado');
        Http::assertNothingSent();
        $this->actingAs($this->admin)->get(route('whatsapp.programados'))->assertSee('Recordatorio');
        $k->update(['ultimo_entrante_en' => now()->addHours(2)]); // el cliente volvió a escribir
        $this->travel(3)->hours();
        $this->artisan('whatsapp:programados')->assertSuccessful();
        $this->assertSame('enviado', Mensaje::first()->estado);

        // «BAJA» → ya no se le puede escribir.
        $this->webhook($this->entrante('50687654321', 'Baja'));
        $this->assertTrue($k->refresh()->no_contactar);
        $this->actingAs($this->admin)->postJson(route('whatsapp.api.enviar', $k), ['modo' => 'texto', 'texto' => 'Hola'])->assertStatus(422);
        $this->assertStringContainsString('BAJA', Mensaje::latest('id')->first()->error);
    }

    public function test_enviar_el_cv_en_pdf(): void
    {
        $this->conectar();
        $this->mock(PostulacionPdf::class)->shouldReceive('generar')->once()->andReturn('%PDF-1.4 prueba');
        Http::fake([
            'graph.facebook.com/*/media' => Http::response(['id' => 'MEDIA1']),
            'graph.facebook.com/*/messages' => Http::response(['messages' => [['id' => 'wamid.CV']]]),
        ]);
        $cli = $this->cliente();
        $k = app(Mensajeria::class)->contactoDeCliente($cli);
        $k->update(['ultimo_entrante_en' => now()]);
        $this->actingAs($this->admin)->postJson(route('whatsapp.api.enviar', $k), ['modo' => 'cv', 'diseno' => 'pro'])->assertOk()->assertJsonPath('mensaje.tipo', 'document');
        Http::assertSent(fn (Peticion $r) => ($r['type'] ?? null) === 'document' && $r['document']['id'] === 'MEDIA1' && str_starts_with($r['document']['filename'], 'CV_ana_ruiz'));
        $m = Mensaje::firstOrFail();
        $this->actingAs($this->admin)->get(route('whatsapp.mensajes.archivo', $m))->assertOk()->assertHeader('Content-Type', 'application/pdf');
    }

    public function test_crear_plantilla_en_meta_y_aprobacion_por_webhook(): void
    {
        $this->conectar();
        Http::fake(['graph.facebook.com/*/2222222222/message_templates' => Http::response(['id' => '555', 'status' => 'PENDING', 'category' => 'UTILITY'])]);
        $base = ['nombre' => 'cita', 'idioma' => 'es', 'categoria' => 'UTILITY', 'encabezado' => 'NONE'];
        $this->actingAs($this->admin)->post(route('whatsapp.plantillas.store'), $base + ['cuerpo' => '{{1}} su cita'])->assertSessionHasErrors('cuerpo');
        $this->actingAs($this->admin)->post(route('whatsapp.plantillas.store'), $base + ['cuerpo' => 'Hola {{2}} y {{1}}.'])->assertSessionHasNoErrors();
        $this->actingAs($this->admin)->post(route('whatsapp.plantillas.store'), $base + ['cuerpo' => 'Hola {{1}}, su cita es el {{3}}.'])->assertSessionHasErrors('cuerpo');
        $this->actingAs($this->admin)->post(route('whatsapp.plantillas.store'), $base + ['cuerpo' => 'Hola {{1}}, su cita es mañana.', 'variables' => [1 => 'primer_nombre'], 'ejemplos' => [1 => 'María'], 'pie' => 'Responda BAJA', 'respuestas' => ['Confirmo', '', '']])
            ->assertSessionHasNoErrors();
        Http::assertSent(fn (Peticion $r) => $r['name'] === 'cita' && $r['components'][0]['example']['body_text'] === [['María']] && $r['components'][2]['buttons'][0]['text'] === 'Confirmo');
        $p = Plantilla::where('nombre', 'cita')->firstOrFail();
        $this->assertSame(['1' => 'primer_nombre'], array_map('strval', $p->variables));
        $this->webhook(['event' => 'APPROVED', 'message_template_id' => 555, 'message_template_name' => 'cita', 'message_template_language' => 'es', 'reason' => 'NONE'], 'message_template_status_update');
        $this->assertTrue($p->refresh()->aprobada());
    }

    public function test_coexistencia_con_la_app_del_celular(): void
    {
        Cuenta::actual()->update(['app_id' => '123456789', 'app_secret' => str_repeat('ab', 16), 'config_id' => '987654321']);
        Http::fake([
            'graph.facebook.com/*/oauth/access_token*' => Http::response(['access_token' => 'TOKENNEGOCIO123']),
            'graph.facebook.com/*/2222222222/phone_numbers*' => Http::response(['data' => [['id' => '3333333333', 'display_phone_number' => '+506 7000 0000', 'is_on_biz_app' => false], ['id' => '1111111111', 'display_phone_number' => '+506 8888 0000', 'is_on_biz_app' => true, 'platform_type' => 'CLOUD_API']]]),
            'graph.facebook.com/*/2222222222/subscribed_apps' => Http::response(['success' => true]),
            'graph.facebook.com/*/1111111111/smb_app_data' => Http::response(['success' => true]),
            'graph.facebook.com/*/1111111111*' => Http::response(['display_phone_number' => '+506 8888 0000', 'verified_name' => 'Mi CV']),
            'graph.facebook.com/*/debug_token*' => Http::response(['data' => ['expires_at' => 0]]),
        ]);
        // Meta solo manda la cuenta (sin el número) al terminar la coexistencia.
        $this->actingAs($this->admin)->postJson(route('whatsapp.conexion.completar'), ['code' => 'C', 'waba_id' => '2222222222', 'coexistencia' => true])->assertOk();
        $c = Cuenta::actual();
        $this->assertTrue($c->coexistencia);
        $this->assertSame('1111111111', $c->phone_number_id);
        $this->assertNotNull($c->contactos_sync_en);
        $this->assertNotNull($c->historial_sync_en);
        Http::assertNotSent(fn (Peticion $r) => str_ends_with($r->url(), '/register')); // el número ya está en la app
        Http::assertSent(fn (Peticion $r) => str_ends_with($r->url(), '/smb_app_data') && $r['sync_type'] === 'smb_app_state_sync');
        Http::assertSent(fn (Peticion $r) => str_ends_with($r->url(), '/smb_app_data') && $r['sync_type'] === 'history');
        $this->assertFalse($c->puedeSincronizar()); // solo una vez
        $this->actingAs($this->admin)->get(route('whatsapp.conexion'))->assertOk()->assertSee('Coexistencia con su celular');

        // Contactos del celular.
        $meta = ['phone_number_id' => '1111111111', 'display_phone_number' => '50688880000'];
        $this->webhook(['metadata' => $meta, 'state_sync' => [['type' => 'contact', 'contact' => ['full_name' => 'Doña Rosa Tienda', 'phone_number' => '50670001111'], 'action' => 'add']]], 'smb_app_state_sync', str_repeat('ab', 16));
        $k = Contacto::where('wa_id', '50670001111')->firstOrFail();
        $this->assertSame('Doña Rosa Tienda', $k->nombre());

        // Lo que usted manda desde el celular.
        $this->webhook(['metadata' => $meta, 'message_echoes' => [['from' => '50688880000', 'to' => '50670001111', 'id' => 'wamid.ECO', 'timestamp' => (string) time(), 'type' => 'text', 'text' => ['body' => 'Hola Rosa, ya está su CV']]]], 'smb_message_echoes', str_repeat('ab', 16));
        $eco = Mensaje::where('wamid', 'wamid.ECO')->firstOrFail();
        $this->assertSame(['out', 'enviado', true], [$eco->direccion, $eco->estado, $eco->datos['desde_celular']]);
        $this->assertFalse($k->refresh()->ventanaAbierta()); // escribir usted no abre las 24 h
        $this->assertSame(0, $k->no_leidos);

        // Historial de chats (por partes) y el progreso.
        $viejo = now()->subMonths(2)->timestamp;
        $this->webhook(['metadata' => $meta, 'history' => [['metadata' => ['phase' => 0, 'chunk_order' => 1, 'progress' => 55], 'threads' => [['id' => '50670001111', 'messages' => [
            ['from' => '50670001111', 'id' => 'wamid.H1', 'timestamp' => (string) $viejo, 'type' => 'text', 'text' => ['body' => '¿Cuánto cuesta?'], 'history_context' => ['status' => 'READ']],
            ['from' => '50688880000', 'to' => '50670001111', 'id' => 'wamid.H2', 'timestamp' => (string) ($viejo + 60), 'type' => 'text', 'text' => ['body' => 'Son 5000'], 'history_context' => ['status' => 'READ']],
        ]]]]]], 'history', str_repeat('ab', 16));
        $this->assertSame(['in', 'recibido'], [Mensaje::where('wamid', 'wamid.H1')->value('direccion'), Mensaje::where('wamid', 'wamid.H1')->value('estado')]);
        $this->assertSame(['out', 'leido'], [Mensaje::where('wamid', 'wamid.H2')->value('direccion'), Mensaje::where('wamid', 'wamid.H2')->value('estado')]);
        $this->assertSame(55, Cuenta::actual()->historial_progreso);
        $this->assertSame(0, $k->refresh()->no_leidos);
        // En la conversación salen en orden de fecha, no de llegada.
        $j = $this->actingAs($this->admin)->getJson(route('whatsapp.api.conversacion', $k))->json('mensajes');
        $this->assertSame(['¿Cuánto cuesta?', 'Son 5000', 'Hola Rosa, ya está su CV'], array_column($j, 'texto'));
        $this->assertSame('celular', $j[2]['origen']);

        $this->webhook(['metadata' => $meta, 'history' => [['errors' => [['code' => 2593109, 'title' => 'History sync is turned off']]]]], 'history', str_repeat('ab', 16));
        $this->assertStringContainsString('no compartir', Cuenta::actual()->historial_estado);
    }

    public function test_enviar_plantilla_a_varios_desde_el_sistema(): void
    {
        $this->conectar();
        Http::fake(['graph.facebook.com/*/messages' => fn () => Http::response(['messages' => [['id' => 'wamid.V'.Str::random(10)]]])]);
        $p = Plantilla::create(['nombre' => 'cita', 'idioma' => 'es', 'categoria' => 'UTILITY', 'estado' => 'APPROVED', 'cuerpo' => 'Hola {{1}}, su cita es el {{2}}.', 'variables' => [1 => 'primer_nombre', 2 => 'libre']]);
        $ana = $this->cliente();
        $luis = $this->cliente(['primer_nombre' => 'Luis', 'telefono' => '8111 2222']);
        $sinTel = $this->cliente(['primer_nombre' => 'Sin', 'telefono' => null]);
        Contacto::create(['wa_id' => '50688889999', 'no_contactar' => true]);

        // Buscador y preselección desde la lista de clientes.
        $this->actingAs($this->admin)->getJson(route('whatsapp.api.clientes', ['q' => 'Luis']))->assertOk()->assertJsonPath('0.nombre', 'Luis Ruiz');
        $this->actingAs($this->admin)->get(route('whatsapp.plantillas', ['clientes' => $ana->id.','.$luis->id]))->assertOk()->assertSee('Enviar plantilla por WhatsApp')->assertSee('Luis Ruiz');

        $this->actingAs($this->admin)->postJson(route('whatsapp.plantillas.enviar', $p), ['clientes' => [$ana->id], 'valores' => []])->assertStatus(200)
            ->assertJsonPath('enviados', 0)->assertJsonPath('saltados.0.1', 'Falta el dato {{2}} de la plantilla. (no se encontró en su ficha)');
        $j = $this->actingAs($this->admin)->postJson(route('whatsapp.plantillas.enviar', $p), [
            'clientes' => [$ana->id, $luis->id, $sinTel->id], 'numeros' => ['8888 9999'], 'valores' => [2 => 'lunes a las 3'],
        ])->assertOk()->json();
        $this->assertSame(2, $j['enviados']);
        $this->assertCount(2, $j['saltados']); // sin teléfono y el que pidió BAJA
        Http::assertSent(fn (Peticion $r) => $r['to'] === '50681112222' && $r['template']['components'][0]['parameters'][0]['text'] === 'Luis');
        Http::assertSentCount(2);
    }

    public function test_plantilla_con_el_cv_de_cada_cliente_y_cola(): void
    {
        $this->conectar();
        $this->mock(PostulacionPdf::class)->shouldReceive('generar')->times(12)->andReturn('%PDF-1.4 cv');
        Http::fake([
            'graph.facebook.com/*/media' => Http::response(['id' => 'MEDIA']),
            'graph.facebook.com/*/messages' => fn () => Http::response(['messages' => [['id' => 'wamid.C'.Str::random(10)]]]),
        ]);
        $p = Plantilla::create(['nombre' => 'cv_listo', 'idioma' => 'es', 'categoria' => 'UTILITY', 'estado' => 'APPROVED', 'encabezado' => 'DOCUMENT', 'cuerpo' => 'Hola {{1}}, su CV está listo.', 'variables' => [1 => 'primer_nombre']]);
        $ids = collect(range(1, 12))->map(fn ($i) => $this->cliente(['primer_nombre' => 'Persona'.$i, 'telefono' => '8'.str_pad((string) $i, 3, '0', STR_PAD_LEFT).' 1234'])->id)->all();
        $j = $this->actingAs($this->admin)->postJson(route('whatsapp.plantillas.enviar', $p), ['clientes' => $ids, 'cv' => true, 'diseno' => 'pro'])->assertOk()->json();
        $this->assertSame([10, 2], [$j['enviados'], $j['programados']]); // 10 ya, 2 en cola
        Http::assertSent(fn (Peticion $r) => ($r['type'] ?? '') === 'template' && $r['template']['components'][0]['parameters'][0]['document']['id'] === 'MEDIA'
            && str_starts_with($r['template']['components'][0]['parameters'][0]['document']['filename'], 'CV_persona'));
        $this->travel(2)->minutes();
        $this->artisan('whatsapp:programados')->assertSuccessful();
        $this->assertSame(12, Mensaje::where('estado', 'enviado')->count());
    }

    public function test_vincular_aunque_la_ventana_de_meta_no_avise_la_cuenta(): void
    {
        Cuenta::actual()->update(['app_id' => '123456789', 'app_secret' => str_repeat('ab', 16), 'config_id' => '987654321']);
        Http::fake([
            'graph.facebook.com/*/oauth/access_token*' => Http::response(['access_token' => 'TOKENNEGOCIO123']),
            'graph.facebook.com/*/debug_token*' => Http::response(['data' => ['expires_at' => 0, 'granular_scopes' => [
                ['scope' => 'whatsapp_business_messaging', 'target_ids' => ['999']],
                ['scope' => 'whatsapp_business_management', 'target_ids' => ['2222222222', '111']],
            ]]]),
            'graph.facebook.com/*/2222222222/phone_numbers*' => Http::response(['data' => [['id' => '1111111111', 'display_phone_number' => '+506 8888 0000', 'is_on_biz_app' => true]]]),
            'graph.facebook.com/*/2222222222/subscribed_apps' => Http::response(['success' => true]),
            'graph.facebook.com/*/1111111111/smb_app_data' => Http::response(['success' => true]),
            'graph.facebook.com/*/1111111111*' => Http::response(['display_phone_number' => '+506 8888 0000', 'verified_name' => 'Mi CV']),
        ]);
        // Solo llega el código (el aviso de la ventana con los ID nunca llegó).
        $this->actingAs($this->admin)->postJson(route('whatsapp.conexion.completar'), ['code' => 'C', 'coexistencia' => true])->assertOk()->assertJsonPath('numero', '+506 8888 0000');
        $c = Cuenta::actual();
        $this->assertSame(['2222222222', '1111111111'], [$c->waba_id, $c->phone_number_id]);
        $this->assertTrue($c->conectada());
        Http::assertNotSent(fn (Peticion $r) => str_ends_with($r->url(), '/register'));
    }

    public function test_hello_world_no_se_manda_a_clientes_y_la_prueba_usa_una_plantilla_propia(): void
    {
        $this->conectar();
        $hola = Plantilla::create(['nombre' => 'hello_world', 'idioma' => 'en_US', 'categoria' => 'UTILITY', 'estado' => 'APPROVED', 'cuerpo' => 'Hello World']);
        Plantilla::create(['nombre' => 'saludo', 'idioma' => 'es', 'categoria' => 'UTILITY', 'estado' => 'APPROVED', 'cuerpo' => 'Hola, gracias por escribirnos.']);
        Http::fake(['graph.facebook.com/*' => fn () => Http::response(['messages' => [['id' => 'wamid.'.uniqid()]]])]);

        $this->actingAs($this->admin)->get(route('whatsapp.plantillas'))->assertOk()->assertSee('Ejemplo de Meta · solo prueba');
        $this->actingAs($this->admin)->postJson(url('whatsapp/plantillas/'.$hola->id.'/enviar'), ['numeros' => ['+506 8888 1111']])
            ->assertStatus(422)->assertJsonPath('message', Mensajeria::SOLO_PRUEBA);

        $this->actingAs($this->admin)->post(route('whatsapp.conexion.probar'), ['codigo' => '+506', 'numero' => '8888 2222'])
            ->assertSessionHas('mensaje', fn ($m) => str_contains($m, '«saludo»'));
        Http::assertSent(fn (Peticion $r) => str_ends_with($r->url(), '/messages') && ($r['template']['name'] ?? '') === 'saludo' && $r['template']['language']['code'] === 'es');
    }

    public function test_numeros_y_busqueda_de_cliente(): void
    {
        $this->assertSame('50687654321', Mensajeria::waId('+506', '8765-4321'));
        $this->assertSame('50587654321', Mensajeria::waId('+505', '+505 8765 4321'));
        $this->assertSame('13055551234', Mensajeria::waId('', '+1 (305) 555-1234'));
        $this->assertNull(Mensajeria::waId('+506', '12'));
        $cli = $this->cliente(['telefono' => '87654321']);
        $this->assertSame($cli->id, Mensajeria::clientePorWaId('50687654321')?->id);
        $this->assertNull(Mensajeria::clientePorWaId('50587654321'));
    }
}
