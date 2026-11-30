<?php

namespace Tests\Feature;

use App\Http\Middleware\AceptaTerminos;
use App\Http\Middleware\CorreoVerificado;
use App\Models\Configuracion;
use App\Models\CvSolicitud;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class NavegacionSesionTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware([AceptaTerminos::class, CorreoVerificado::class]);
        $this->admin = User::create(['usuario' => 'NAVEGACION', 'name' => 'Prueba', 'email' => 'navegacion@example.test', 'password' => 'Prueba123456', 'rol' => 'admin', 'activo' => true]);
        $this->actingAs($this->admin);
        Configuracion::actual();
    }

    public static function consultas(): array
    {
        return [['chat.lista'], ['csrf.refrescar'], ['autoservicio.lista']];
    }

    #[DataProvider('consultas')]
    public function test_las_consultas_json_no_reemplazan_la_pagina_visitada(string $ruta): void
    {
        $pagina = route('solicitudes-cv.index');
        $this->get($pagina, ['Accept' => 'text/html'])->assertOk()->assertSessionHas('_previous.url', $pagina);
        // Fetch envía Accept: application/json, pero no X-Requested-With.
        $this->getJson(route($ruta))->assertOk()->assertSessionHas('_previous.url', $pagina);
        if ($ruta !== 'chat.lista') {
            // También preserva el regreso cuando un cliente antiguo omite Accept.
            $this->get(route($ruta), ['Accept'=>'*/*','Sec-Fetch-Dest'=>'empty'])->assertOk()->assertSessionHas('_previous.url', $pagina);
        }
    }

    private function enlace(): CvSolicitud
    {
        $token = Str::random(64);
        $s = new CvSolicitud(['user_id' => $this->admin->id, 'etiqueta' => 'Prueba de regreso', 'token' => $token, 'token_hash' => hash('sha256', $token), 'vence_en' => now()->addHour()]);
        $s->id = (string) Str::uuid();
        $s->save();

        return $s;
    }

    public function test_revocar_vuelve_al_listado_aunque_la_sesion_antigua_apunte_al_json_del_chat(): void
    {
        $s = $this->enlace();
        $this->withSession(['_previous' => ['url' => route('chat.lista')]])->post(route('solicitudes-cv.revocar', $s))->assertRedirectToRoute('solicitudes-cv.index')->assertSessionHas('mensaje');
        $this->assertNotNull($s->fresh()->revocado_en);
        $this->get(route('cv-enlace.abrir', $s->token))->assertGone();
    }

    public function test_descartar_vuelve_al_listado_y_elimina_los_datos_sin_mostrar_el_json(): void
    {
        $s = $this->enlace();
        $s->update(['recibido_en' => now(), 'datos' => ['primer_nombre' => 'Prueba']]);
        $this->withSession(['_previous' => ['url' => route('chat.lista')]])->post(route('solicitudes-cv.descartar', $s))->assertRedirectToRoute('solicitudes-cv.index');
        $this->assertNull($s->fresh()->datos);
        $this->assertNotNull($s->fresh()->descartada_en);
    }

    public function test_abrir_lista_del_chat_en_el_navegador_abre_la_pantalla_de_mensajes(): void
    {
        $this->get(route('chat.lista'), ['Accept' => 'text/html', 'Sec-Fetch-Dest' => 'document'])->assertRedirectToRoute('chat.index');
        $this->get(route('chat.index'), ['Accept' => 'text/html'])->assertOk()->assertHeader('Content-Type', 'text/html; charset=utf-8');
        $this->getJson(route('chat.lista'))->assertOk()->assertJsonStructure(['chats', 'total']);
    }

    public function test_vistas_embebidas_y_fetch_no_cambian_el_regreso_del_formulario(): void
    {
        $pagina = route('solicitudes-cv.index');
        $this->get($pagina, ['Accept' => 'text/html'])->assertOk();
        foreach (['iframe', 'empty', 'image'] as $destino) {
            $this->get(route('clientes.index'), ['Accept' => 'text/html', 'Sec-Fetch-Dest' => $destino])->assertOk()->assertSessionHas('_previous.url', $pagina);
        }
        $this->get(route('clientes.index'), ['Accept' => 'text/html', 'Sec-Fetch-Dest' => 'document'])->assertOk()->assertSessionHas('_previous.url', route('clientes.index'));
    }

    public function test_la_sesion_sigue_funcionando_con_bloqueo_de_concurrencia(): void
    {
        config(['session.block' => true, 'session.block_store' => 'array']);
        $this->get(route('solicitudes-cv.index'), ['Accept' => 'text/html'])->assertOk()->assertSessionHas('_previous.url', route('solicitudes-cv.index'));
        $this->getJson(route('chat.lista'))->assertOk()->assertSessionHas('_previous.url', route('solicitudes-cv.index'));
    }

    public function test_descargas_y_errores_no_se_convierten_en_el_destino_de_regreso(): void
    {
        $pagina = route('solicitudes-cv.index');
        $this->get($pagina, ['Accept' => 'text/html'])->assertOk();
        Route::middleware('web')->get('/pruebas/descarga', fn () => response('%PDF-1.4 prueba', 200, ['Content-Type' => 'application/pdf']));
        Route::middleware('web')->get('/pruebas/imagen', fn () => response('imagen de prueba', 200, ['Content-Type' => 'image/png']));
        Route::middleware('web')->get('/pruebas/error', fn () => response('<p>No encontrado</p>', 404, ['Content-Type' => 'text/html']));
        foreach (['/pruebas/descarga' => 200, '/pruebas/imagen' => 200, '/pruebas/error' => 404] as $url => $estado) {
            $this->get($url, ['Accept' => 'text/html', 'Sec-Fetch-Dest' => 'document'])->assertStatus($estado)->assertSessionHas('_previous.url', $pagina);
        }
    }

    public function test_el_endpoint_del_chat_no_muestra_datos_sin_iniciar_sesion(): void
    {
        auth()->logout();
        $this->getJson(route('chat.lista'))->assertUnauthorized();
        $this->get(route('chat.lista'), ['Accept' => 'text/html'])->assertRedirectToRoute('login');
    }
}
