<?php

namespace Tests\Feature;

use App\Http\Middleware\AceptaTerminos;
use App\Http\Middleware\CorreoVerificado;
use App\Models\Cliente;
use App\Models\Configuracion;
use App\Models\CvSolicitud;
use App\Models\Cyber;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class CvSolicitudTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->withoutMiddleware([CorreoVerificado::class, AceptaTerminos::class]);
        config(['app.url' => 'http://localhost']);
        $this->admin = $this->usuario('admin');
        Configuracion::actual()->update(['recaptcha_activo' => true, 'recaptcha_site_key' => 'site', 'recaptcha_secret_key' => 'secret', 'recaptcha_umbral' => 0.5]);
        Http::preventStrayRequests();
    }

    private function usuario(string $rol = 'cyber', ?Cyber $cyber = null, ?array $permisos = null): User
    {
        $id = Str::random(10);

        return User::create(['usuario' => $id, 'email' => $id.'@example.test', 'name' => 'Prueba '.$id, 'rol' => $rol, 'activo' => true, 'password' => 'Prueba123456', 'cyber_id' => $cyber?->id, 'permisos' => $permisos]);
    }

    private function enlace(?User $u = null): CvSolicitud
    {
        $u ??= $this->admin;
        $token = Str::random(64);
        $s = new CvSolicitud(['user_id' => $u->id, 'cyber_id' => $u->cyber_id, 'etiqueta' => 'Referencia privada', 'token' => $token, 'token_hash' => hash('sha256', $token), 'vence_en' => now()->addHour()]);
        $s->id = (string) Str::uuid();
        $s->save();

        return $s;
    }

    private function captcha(string $accion = 'cv_solicitud', array $extra = []): void
    {
        Http::fake(['www.google.com/recaptcha/api/siteverify' => Http::response(array_replace(['success' => true, 'score' => 0.9, 'action' => $accion, 'hostname' => 'localhost'], $extra))]);
    }

    private function datos(): array
    {
        return ['_t' => Crypt::encryptString((string) (time() - 3)), 'recaptcha_token' => 'token-ficticio', 'pais' => 'CR', 'tipo_documento' => 'cedula_cr', 'numero_documento' => '102340567', 'primer_nombre' => 'María', 'primer_apellido' => 'Prueba', 'fecha_nacimiento' => '1998-05-15', 'municipio_nacimiento' => 'San José', 'departamento_nacimiento' => 'San José', 'pais_residencia' => 'CR', 'nacionalidad' => 'Costarricense', 'telefono' => '88887777', 'correo' => 'maria@example.test', 'profesion' => 'Auxiliar administrativa', 'perfil_profesional' => 'Organización y atención al cliente.', 'diseno' => 'coral', 'paleta' => 'coral', 'idioma' => 'es', 'acepto' => '1', 'estudios' => [['nivel' => 'curso', 'titulo' => 'Excel', 'institucion' => 'Instituto', 'anio' => 2025]], 'experiencias' => [['cargo' => 'Auxiliar', 'empresa' => 'Empresa', 'descripcion' => 'Organización de documentos.']], 'habilidades' => ['Excel', 'Comunicación'], 'idiomas' => [['idioma' => 'Inglés', 'nivel' => 'intermedio']], 'referencias' => [['nombre' => 'Persona Referencia', 'telefono' => '88881111', 'detalle' => 'Supervisión']]];
    }

    private function recibir(CvSolicitud $s, array $extra = [])
    {
        $this->captcha();

        return $this->withSession(['cv_enlace' => [$s->id => now()->addHour()->timestamp]])->post(route('cv-enlace.recibir', $s->token), array_replace($this->datos(), $extra));
    }

    public function test_pasaporte_pide_datos_manuales_y_los_conserva_al_recibir():void
    {
        $s=$this->enlace();$pasaporte=['pais'=>'NI','pais_residencia'=>'NI','nacionalidad'=>'Nicaragüense','tipo_documento'=>'pasaporte','numero_documento'=>'A1234567'];
        $this->recibir($s,$pasaporte+['fecha_nacimiento'=>'','municipio_nacimiento'=>'','departamento_nacimiento'=>''])->assertSessionHasErrors(['fecha_nacimiento','municipio_nacimiento','departamento_nacimiento']);
        $this->assertNull($s->fresh()->recibido_en);
        $this->recibir($s,$pasaporte+['fecha_nacimiento'=>'1998-05-15','municipio_nacimiento'=>'Matagalpa','departamento_nacimiento'=>'Matagalpa'])->assertSessionHasNoErrors();
        $this->assertSame('pasaporte',$s->fresh()->datos['tipo_documento']);$this->assertSame('1998-05-15',$s->fresh()->datos['fecha_nacimiento']);$this->assertSame('Matagalpa',$s->fresh()->datos['municipio_nacimiento']);$this->assertSame('Matagalpa',$s->fresh()->datos['departamento_nacimiento']);
    }
    public function test_cedula_nicaraguense_sigue_completando_nacimiento_sin_datos_manuales():void
    {
        $s=$this->enlace();$base='0010101900137';$numero=$base.'ABCDEFGHJKLMNPQRSTUVWXY'[(int)$base%23];
        $this->recibir($s,['pais'=>'NI','pais_residencia'=>'NI','nacionalidad'=>'Nicaragüense','tipo_documento'=>'cedula','numero_documento'=>$numero,'fecha_nacimiento'=>'','municipio_nacimiento'=>'','departamento_nacimiento'=>''])->assertSessionHasNoErrors();
        $d=$s->fresh()->datos;$this->assertSame('1990-01-01',$d['fecha_nacimiento']);$this->assertSame('Managua',$d['municipio_nacimiento']);$this->assertSame('Managua',$d['departamento_nacimiento']);
    }

    public function test_bandeja_recibida_y_detalle_muestran_la_informacion_enviada(): void
    {
        $s = $this->enlace();
        $s->update(['etiqueta' => 'Solicitud recibida QA']);
        $this->recibir($s)->assertSessionHasNoErrors();
        $this->actingAs($this->admin)->get(route('solicitudes-cv.recibidas'))->assertOk()->assertSee('Solicitud recibida QA')->assertSee('Ver solicitud');
        $this->get(route('solicitudes-cv.ver', $s))->assertOk()->assertSee('María')->assertSee('Instituto')->assertSee('Organización de documentos.')->assertSee('Revisar y guardar como cliente');
        $this->assertSame(0, Cliente::count());
    }

    public function test_enlace_disponible_explica_como_enviar_y_recibir_y_no_muestra_datos_ajenos(): void
    {
        $s = $this->enlace();
        $this->actingAs($this->admin)->get(route('solicitudes-cv.ver', $s))->assertOk()->assertSee('Abrir formulario')->assertSee('esperando datos');
        $cy = Cyber::create(['codigo' => 'LECTOR', 'nombre' => 'Negocio lector', 'activo' => true]);
        $u = $this->usuario('cyber', $cy, ['autoservicio']);
        $this->actingAs($u)->get(route('solicitudes-cv.ver', $s))->assertNotFound();
    }

    public function test_admin_y_cyber_generan_enlaces_distintos_con_plazo_y_propietario_sin_exponer_token_en_db(): void
    {
        $cy = Cyber::create(['codigo' => 'ENLACE1', 'nombre' => 'Negocio', 'activo' => true]);
        $u = $this->usuario('cyber', $cy);
        $this->actingAs($u)->post(route('solicitudes-cv.crear'), ['etiqueta' => 'María', 'minutos' => 30, 'cyber_id' => 999])->assertRedirect()->assertSessionHasNoErrors();
        $s = CvSolicitud::firstOrFail();
        $this->assertSame($cy->id, $s->cyber_id);
        $this->assertTrue($s->vence_en->between(now()->addMinutes(29), now()->addMinutes(31)));
        $this->assertNotSame($s->token, DB::table('cv_solicitudes')->value('token'));
        $this->get(route('solicitudes-cv.index'))->assertOk()->assertSee('Copiar enlace');
        $this->actingAs($this->admin)->post(route('solicitudes-cv.crear'), ['etiqueta' => 'Administración', 'minutos' => 1440])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame(2, CvSolicitud::count());
    }

    public function test_no_crea_enlaces_sin_captcha_y_no_admite_plazos_fuera_del_limite(): void
    {
        Configuracion::actual()->update(['recaptcha_activo' => false]);
        $this->actingAs($this->admin)->post(route('solicitudes-cv.crear'), ['etiqueta' => 'X', 'minutos' => 30])->assertSessionHasErrors('seguridad');
        $this->post(route('solicitudes-cv.crear'), ['etiqueta' => 'X', 'minutos' => 999999])->assertSessionHasErrors('minutos');
        $this->assertSame(0, CvSolicitud::count());
    }

    public function test_captcha_abre_el_formulario_y_ejemplos_solo_en_la_sesion_verificada(): void
    {
        $s = $this->enlace();
        $url = route('cv-enlace.abrir', $s->token);
        $this->get($url)->assertOk()->assertSee('Comenzar mi currículum')->assertDontSee('scv-form', false)->assertHeader('Referrer-Policy', 'no-referrer');
        $this->get(route('cv-enlace.ejemplo', [$s->token, 'aurora']))->assertForbidden();
        $this->captcha('cv_enlace');
        $this->post(route('cv-enlace.entrar', $s->token), $this->datos())->assertRedirect($url);
        $this->get($url)->assertOk()->assertSee('scv-form', false)->assertSee('Empiece por su foto')->assertDontSee('aurora.png', false);
        $this->get(route('cv-enlace.ejemplo', [$s->token, 'aurora']))->assertOk()->assertDontSee('María')->assertSee('Lorem');
    }

    public function test_caducidad_y_revocacion_se_exigen_en_formulario_vista_previa_y_envio(): void
    {
        $s = $this->enlace();
        $s->update(['vence_en' => now()->subSecond()]);
        foreach (['cv-enlace.abrir' => [$s->token], 'cv-enlace.ejemplo' => [$s->token, 'coral']] as $ruta => $args) {
            $this->get(route($ruta, $args))->assertStatus(410)->assertHeader('Cache-Control', 'no-store, private');
        }
        $this->recibir($s)->assertStatus(410);
        $this->post(route('cv-enlace.entrar', $s->token), $this->datos())->assertStatus(410);
        $s->update(['vence_en' => now()->addHour(), 'revocado_en' => now()]);
        $this->get(route('cv-enlace.abrir', $s->token))->assertStatus(410);
        $this->assertNull($s->fresh()->recibido_en);
        $this->assertSame(0, Cliente::count());
    }

    public function test_se_guarda_solicitud_cifrada_con_todos_los_apartados_sin_crear_cliente_y_no_admite_reenvio(): void
    {
        $s = $this->enlace();
        $this->recibir($s, ['cyber_id' => 999, 'notas' => 'campo administrativo', 'rol' => 'admin'])->assertSessionHasNoErrors()->assertRedirect(route('cv-enlace.listo'));
        $s->refresh();
        $this->assertSame('Excel', $s->datos['estudios'][0]['titulo']);
        $this->assertSame('Empresa', $s->datos['experiencias'][0]['empresa']);
        $this->assertSame('Persona Referencia', $s->datos['referencias'][0]['nombre']);
        $this->assertArrayNotHasKey('cyber_id', $s->datos);
        $this->assertArrayNotHasKey('notas', $s->datos);
        $this->assertArrayNotHasKey('rol', $s->datos);
        // La persona ya no elige diseño: queda el diseño por defecto del sistema, aunque mande otro.
        $this->assertSame(\App\Models\Configuracion::actual()->cv()['diseno_defecto'], $s->diseno);
        $this->assertStringNotContainsString('María', DB::table('cv_solicitudes')->value('datos'));
        $this->assertSame(0, Cliente::count());
        $this->get(route('cv-enlace.listo'))->assertOk()->assertDontSee('102340567');
        $this->recibir($s)->assertStatus(410);
        $this->get(route('cv-enlace.abrir', $s->token))->assertStatus(410);
        $this->assertSame(1, CvSolicitud::count());
    }

    public function test_fallo_de_captcha_host_accion_o_puntaje_no_acepta_datos(): void
    {
        $s = $this->enlace();
        foreach ([['action' => 'login'], ['hostname' => 'otro.test'], ['score' => 0.1], ['success' => false]] as $extra) {
            $this->captcha('cv_solicitud', $extra);
            $this->withSession(['cv_enlace' => [$s->id => now()->addHour()->timestamp]])->post(route('cv-enlace.recibir', $s->token), $this->datos())->assertSessionHasErrors('seguridad');
        }
        Http::fake(['*' => Http::failedConnection()]);
        $this->post(route('cv-enlace.recibir', $s->token), $this->datos())->assertSessionHasErrors('seguridad');
        $this->assertNull($s->fresh()->recibido_en);
    }

    public function test_valida_datos_y_no_guarda_una_solicitud_incompleta(): void
    {
        $s = $this->enlace();
        $this->recibir($s, ['telefono' => '', 'primer_nombre' => ''])->assertSessionHasErrors(['telefono', 'primer_nombre']);
        $this->recibir($s, ['telefono' => ''])->assertSessionHasErrors('telefono');
        $this->assertNull($s->fresh()->recibido_en);
    }

    public function test_admin_revisa_corrige_y_guarda_con_diseno_elegido_una_sola_vez(): void
    {
        $s = $this->enlace();
        $this->recibir($s)->assertSessionHasNoErrors();
        $this->actingAs($this->admin)->get(route('clientes.create', ['solicitud_cv' => $s->id]))->assertOk()->assertSee('Solicitud recibida por enlace')->assertSee('María');
        $datos = $this->datos();
        $datos['solicitud_cv_id'] = $s->id;
        $datos['primer_nombre'] = 'María Corregida';
        $this->post(route('clientes.store'), $datos)->assertSessionHasNoErrors()->assertRedirect()->assertSessionHas('cv_solicitud_opciones.diseno', \App\Models\Configuracion::actual()->cv()['diseno_defecto']);
        $s->refresh();
        $this->assertNotNull($s->atendida_en);
        $this->assertNull($s->datos);
        $this->assertSame('María Corregida', $s->cliente->primer_nombre);
        $this->assertSame('Excel', $s->cliente->estudios->first()->titulo);
        $this->post(route('clientes.store'), $datos)->assertStatus(409);
        $this->assertSame(1, Cliente::count());
    }

    public function test_cybers_no_pueden_ver_editar_fotos_revocar_ni_atender_solicitudes_ajenas(): void
    {
        $cy1 = Cyber::create(['codigo' => 'NEG1', 'nombre' => 'Uno', 'activo' => true]);
        $cy2 = Cyber::create(['codigo' => 'NEG2', 'nombre' => 'Dos', 'activo' => true]);
        $u1 = $this->usuario('cyber', $cy1);
        $u2 = $this->usuario('cyber', $cy2);
        $s = $this->enlace($u1);
        $this->recibir($s)->assertSessionHasNoErrors();
        $this->actingAs($u2)->get(route('solicitudes-cv.index'))->assertOk()->assertDontSee('Referencia privada');
        $this->get(route('solicitudes-cv.foto', $s))->assertNotFound();
        $this->post(route('solicitudes-cv.revocar', $s))->assertNotFound();
        $this->post(route('solicitudes-cv.descartar', $s))->assertNotFound();
        $this->get(route('clientes.create', ['solicitud_cv' => $s->id]))->assertNotFound();
        $this->post(route('clientes.store'), $this->datos() + ['solicitud_cv_id' => $s->id])->assertNotFound();
        $this->assertNull($s->fresh()->atendida_en);
    }

    public function test_revocar_y_descartar_retiene_solo_registro_y_borra_foto_privada(): void
    {
        $s = $this->enlace();
        $this->recibir($s)->assertSessionHasNoErrors();
        Storage::disk('local')->put('solicitudes-cv/foto.jpg', 'foto');
        $s->update(['foto' => 'solicitudes-cv/foto.jpg']);
        $this->actingAs($this->admin)->post(route('solicitudes-cv.revocar', $s))->assertRedirect();
        $this->post(route('solicitudes-cv.descartar', $s))->assertRedirect();
        $s->refresh();
        $this->assertNotNull($s->descartada_en);
        $this->assertNull($s->datos);
        $this->assertNull($s->foto);
        $this->assertSame(0, Cliente::count());
        // Las acciones de borrado se ejecutan después de confirmar la transacción de aplicación.
        $this->post(route('solicitudes-cv.descartar', $s))->assertStatus(409);
    }

    public function test_foto_se_normaliza_en_privado_y_solo_pasa_al_cliente_despues_de_revisar(): void
    {
        $s = $this->enlace();
        $foto = UploadedFile::fake()->createWithContent('foto.png', base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR4nGMwSJjwHwAEBAIg5PKlggAAAABJRU5ErkJggg=='));
        $this->recibir($s, ['foto' => $foto])->assertSessionHasNoErrors();
        $s->refresh();
        $ruta = $s->foto;
        $this->assertStringStartsWith('solicitudes-cv/'.$s->id.'/', $ruta);
        Storage::disk('local')->assertExists($ruta);
        $this->assertSame(0, Cliente::count());
        $this->get(route('solicitudes-cv.foto', $s))->assertRedirect(route('login'));
        $this->actingAs($this->admin)->get(route('solicitudes-cv.foto', $s))->assertOk()->assertHeader('Cache-Control', 'no-store, private');
        $s->update(['vence_en' => now()->subMinute()]);
        $this->post(route('clientes.store'), $this->datos() + ['solicitud_cv_id' => $s->id])->assertSessionHasNoErrors()->assertRedirect();
        $s->refresh();
        $this->assertNull($s->foto);
        $this->assertSame($ruta, $s->cliente->foto);
        $this->assertSame(\App\Models\Configuracion::actual()->cv()['diseno_defecto'], $s->cliente->cv_preferencias['diseno']);
        Storage::disk('local')->assertExists($ruta);
        $this->get(route('solicitudes-cv.foto', $s))->assertNotFound();
        $this->get(route('clientes.foto', $s->cliente))->assertOk();
    }

    public function test_sesion_de_otro_enlace_no_da_acceso_y_campos_anidados_no_validados_no_se_guardan(): void
    {
        $a = $this->enlace();
        $b = $this->enlace();
        $this->captcha();
        $this->withSession(['cv_enlace' => [$a->id => now()->addHour()->timestamp]])->post(route('cv-enlace.recibir', $b->token), $this->datos())->assertForbidden();
        $estudios = $this->datos()['estudios'];
        $estudios[0]['campo_inyectado'] = 'No guardar';
        $this->recibir($b, ['estudios' => $estudios])->assertSessionHasNoErrors();
        $this->assertArrayNotHasKey('campo_inyectado', $b->fresh()->datos['estudios'][0]);
    }

    public function test_cliente_y_operador_sin_permiso_no_gestionan_enlaces(): void
    {
        $cy = Cyber::create(['codigo' => 'NOP', 'nombre' => 'Negocio', 'activo' => true]);
        foreach ([$this->usuario('cliente'), $this->usuario('cyber', $cy, [])] as $u) {
            $this->actingAs($u)->get(route('solicitudes-cv.index'))->assertForbidden();
            $this->post(route('solicitudes-cv.crear'), ['etiqueta' => 'X', 'minutos' => 30])->assertForbidden();
        }
    }

    public function test_formulario_sin_diseno_con_foto_primero_y_documento_en_vivo(): void
    {
        $s = $this->enlace();
        $ses = ['cv_enlace' => [$s->id => now()->addHour()->timestamp]];
        $this->withSession($ses)->get(route('cv-enlace.abrir', $s->token))->assertOk()
            ->assertDontSee('Elija cómo quiere presentarse')->assertSee('1. Empiece por su foto')->assertSee('scv-doc-estado', false);
        $this->postJson(route('cv-enlace.documento', $s->token), ['tipo_documento' => 'cedula_cr', 'numero_documento' => '102340567'])->assertOk()->assertJson(['valida' => true]);
        $this->postJson(route('cv-enlace.documento', $s->token), ['tipo_documento' => 'cedula_cr', 'numero_documento' => '12'])->assertOk()->assertJson(['valida' => false]);
        // Nunca revela si la persona ya está registrada
        \App\Models\Cliente::create(['primer_nombre' => 'Ya', 'primer_apellido' => 'Existe', 'tipo_documento' => 'cedula_cr', 'numero_documento' => '102340567']);
        $this->postJson(route('cv-enlace.documento', $s->token), ['tipo_documento' => 'cedula_cr', 'numero_documento' => '102340567'])->assertOk()->assertJsonMissingPath('existe')->assertDontSee('Existe');
    }
}
