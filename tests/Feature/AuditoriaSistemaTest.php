<?php

namespace Tests\Feature;

use App\Models\Cliente;
use App\Models\Configuracion;
use App\Models\Cyber;
use App\Models\User;
use App\Support\Navegacion;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class AuditoriaSistemaTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        Queue::fake();
        Mail::fake();
        Http::preventStrayRequests();
        Storage::fake('local');
        $this->admin = User::create(['usuario' => 'AUDITOR', 'name' => 'Auditor de prueba', 'email' => 'auditoria@example.test', 'password' => 'Prueba123456', 'rol' => 'admin', 'activo' => true]);
        Configuracion::actual();
        $this->admin->forceFill(['email_verified_at' => now(), 'terminos_version' => Configuracion::actual()->legal_version ?: '1.0', 'terminos_aceptados_en' => now()])->save();
    }

    public static function roles(): array
    {
        return [['admin'], ['cyber'], ['cliente']];
    }

    #[DataProvider('roles')]
    public function test_paginas_estaticas_de_todos_los_modulos_sin_errores_500_ni_json_impreso(string $rol): void
    {
        $u = $this->admin;
        if ($rol !== 'admin') {
            $cy = Cyber::create(['codigo' => 'QA', 'nombre' => 'Negocio QA', 'activo' => true]);
            $u = User::create(['usuario' => 'QA'.strtoupper($rol), 'name' => 'Cuenta QA', 'email' => $rol.'@example.test', 'password' => 'Prueba123456', 'rol' => $rol, 'cyber_id' => $rol === 'cyber' ? $cy->id : null, 'activo' => true]);
            $u->forceFill(['email_verified_at' => now(), 'terminos_version' => Configuracion::actual()->legal_version ?: '1.0', 'terminos_aceptados_en' => now()])->save();
            if ($rol === 'cliente') {
                Cliente::create(['user_id' => $u->id, 'primer_nombre' => 'Persona', 'primer_apellido' => 'QA', 'pais' => 'NI', 'activo' => true]);
            }
        }
        $this->actingAs($u);
        $fallos = [];
        foreach (Route::getRoutes() as $ruta) {
            if (! in_array('GET', $ruta->methods(), true) || str_contains($ruta->uri(), '{') || $ruta->uri() === 'up' || str_ends_with((string) $ruta->getName(), '.pdf') || $ruta->getName() === 'autoservicio.afiche') {
                continue;
            }
            $respuesta = $this->get('/'.$ruta->uri(), ['Accept' => 'text/html', 'Sec-Fetch-Dest' => 'document']);
            if ($respuesta->status() >= 500) {
                $detalle = '';
                $this->withoutExceptionHandling();
                try {
                    $this->get('/'.$ruta->uri(), ['Accept' => 'text/html', 'Sec-Fetch-Dest' => 'document']);
                } catch (\Throwable $e) {
                    $detalle = mb_substr($e->getMessage(), 0, 250);
                } finally {
                    $this->withExceptionHandling();
                }
                $fallos[] = [$ruta->getName(), $respuesta->status(), $detalle];
            }
            if (str_contains((string) $respuesta->headers->get('Content-Type'), 'application/json')) {
                $fallos[] = [$ruta->getName(), 'JSON visible'];
            }
        }
        $this->assertSame([], $fallos, json_encode($fallos, JSON_UNESCAPED_UNICODE));
    }

    public static function codigos(): array
    {
        return array_map(fn ($v) => [$v], [400, 401, 403, 404, 405, 409, 413, 422, 429, 500, 503]);
    }

    #[DataProvider('codigos')]
    public function test_errores_del_navegador_son_html_y_no_exponen_codigo(int $codigo): void
    {
        $this->actingAs($this->admin);
        config(['app.debug' => true]);
        Route::middleware('web')->get('/pruebas/fallo', fn () => abort($codigo, 'DETALLE_INTERNO_SQLSTATE_PRUEBA'));
        $r = $this->get('/pruebas/fallo', ['Accept' => 'text/html', 'Sec-Fetch-Dest' => 'document'])->assertStatus($codigo);
        $r->assertHeader('Content-Type', 'text/html; charset=utf-8')->assertDontSee('DETALLE_INTERNO_SQLSTATE_PRUEBA')->assertDontSee('Stack trace');
        $this->get('/pruebas/fallo', ['Accept' => 'text/html', 'Sec-Fetch-Dest' => 'iframe'])->assertStatus($codigo)->assertHeader('Content-Type', 'text/html; charset=utf-8')->assertDontSee('DETALLE_INTERNO_SQLSTATE_PRUEBA');
    }

    public function test_api_conserva_errores_json_y_oculta_excepciones_internas(): void
    {
        $this->actingAs($this->admin);
        config(['app.debug' => true]);
        Route::middleware('web')->get('/pruebas/fallo-json', fn () => throw new \RuntimeException('SECRETO_INTERNO_PRUEBA'));
        $this->getJson('/pruebas/fallo-json')->assertStatus(500)->assertJsonStructure(['message'])->assertDontSee('SECRETO_INTERNO_PRUEBA')->assertDontSee('trace');
        $this->get('/pruebas/fallo-json', ['Accept' => 'text/html', 'Sec-Fetch-Dest' => 'iframe'])->assertStatus(500)->assertDontSee('SECRETO_INTERNO_PRUEBA')->assertHeader('Content-Type', 'text/html; charset=utf-8');
        auth()->logout();
        $this->postJson(route('login.iniciar'), [])->assertUnprocessable()->assertJsonValidationErrors(['usuario', 'password']);
    }

    public function test_errores_conservan_cabeceras_de_seguridad_y_tiempo_de_reintento(): void
    {
        $this->actingAs($this->admin);
        Route::middleware('web')->get('/pruebas/limite', fn () => response()->json(['message' => 'Límite temporal'], 429)->header('Retry-After', '42'));
        $this->get('/pruebas/limite', ['Accept' => 'text/html', 'Sec-Fetch-Dest' => 'document'])->assertStatus(429)->assertHeader('Retry-After', '42')->assertHeader('X-Frame-Options', 'SAMEORIGIN')->assertSee('42 segundos');
    }

    public function test_errores_de_formulario_no_guardan_claves_ni_codigos_en_la_sesion(): void
    {
        $datos = array_fill_keys(Navegacion::SECRETOS, 'SECRETO_NO_GUARDAR');
        $datos['usuario'] = '';
        $r = $this->post(route('login.iniciar'), $datos, ['Accept' => 'text/html', 'Sec-Fetch-Dest' => 'document'])->assertRedirectToRoute('login');
        foreach (Navegacion::SECRETOS as $campo) {
            $r->assertSessionMissing('_old_input.'.$campo);
        }
    }

    public static function destinos(): array
    {
        return [['chat.lista', 'chat.index'], ['csrf.refrescar', 'dashboard'], ['autoservicio.lista', 'autoservicio.panel'], ['clientes.index', 'clientes.index']];
    }

    #[DataProvider('destinos')]
    public function test_login_no_regresa_a_json_guardado_en_sesiones_antiguas(string $anterior, string $destino): void
    {
        $this->withSession(['url.intended' => route($anterior)])->post(route('login.iniciar'), ['usuario' => $this->admin->usuario, 'password' => 'Prueba123456'])->assertRedirectToRoute($destino)->assertSessionMissing('url.intended');
    }

    public function test_login_rechaza_destinos_externos_y_regresa_al_formulario_ante_errores(): void
    {
        $this->withSession(['url.intended' => 'https://otro.example.test', '_previous' => ['url' => route('chat.lista')]])->post(route('login.iniciar'), ['usuario' => 'AUDITOR', 'password' => 'incorrecta'], ['Accept' => 'text/html', 'Sec-Fetch-Dest' => 'document'])->assertRedirectToRoute('login')->assertSessionHasErrors('usuario')->assertSessionMissing('_old_input.password');
        $this->post(route('login.iniciar'), [], ['Accept' => 'text/html', 'Sec-Fetch-Dest' => 'document'])->assertRedirectToRoute('login')->assertSessionHasErrors(['usuario', 'password']);
        $this->post(route('login.iniciar'), ['usuario' => 'AUDITOR', 'password' => 'Prueba123456'])->assertRedirectToRoute('dashboard');
    }
}
