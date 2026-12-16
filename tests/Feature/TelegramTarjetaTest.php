<?php

namespace Tests\Feature;

use App\Http\Middleware\AceptaTerminos;
use App\Http\Middleware\CorreoVerificado;
use App\Jobs\EnviarTelegramCv;
use App\Models\Cliente;
use App\Models\Cyber;
use App\Models\TelegramCvCuenta;
use App\Models\TelegramCvEnvio;
use App\Models\User;
use App\Services\CvEnvioRetencion;
use App\Services\TarjetaPdf;
use App\Services\TelegramCvCliente;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class TelegramTarjetaTest extends TestCase
{
    use RefreshDatabase;

    private User $u;

    private Cliente $persona;

    private TelegramCvCuenta $cuenta;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware([CorreoVerificado::class, AceptaTerminos::class]);
        Storage::fake('local');
        Queue::fake();
        $this->u = $this->usuario('cliente');
        $this->actingAs($this->u);
        $this->persona = Cliente::create(['user_id' => $this->u->id, 'primer_nombre' => 'Ana', 'primer_apellido' => 'Prueba', 'profesion' => 'Atención al cliente', 'telefono' => '88887777', 'activo' => true]);
        $this->cuenta = TelegramCvCuenta::sistema();
        $this->cuenta->update(['api_id' => 12345, 'api_hash' => str_repeat('a', 32), 'sesion' => 'sesion-ficticia', 'telegram_id' => '8476238020', 'telefono' => '+50688887777', 'estado' => 'conectada']);
        $this->partialMock(TarjetaPdf::class, fn ($m) => $m->shouldReceive('generar')->andReturn('%PDF-1.4 tarjeta preparada'));
    }

    private function usuario(string $rol, ?Cyber $cyber = null, ?array $permisos = null): User
    {
        $id = Str::random(10);

        return User::create(['usuario' => $id, 'name' => 'Prueba '.$id, 'email' => $id.'@example.test', 'rol' => $rol, 'activo' => true, 'cyber_id' => $cyber?->id, 'permisos' => $permisos, 'password' => 'Prueba123456']);
    }

    private function datos(): array
    {
        return ['tipo' => 'tarjeta', 'cliente_id' => $this->persona->id, 'telefono' => '+50588881111', 'contacto' => 'Destino', 'mensaje' => 'Saludos', 'confirmar_contacto' => 1];
    }

    private function preparar(): TelegramCvEnvio
    {
        $this->mock(TelegramCvCliente::class, fn ($m) => $m->shouldReceive('operar')->once()->withArgs(fn ($c, $a, $d) => $a === 'resolver' && $d['destino'] === '+50588881111')->andReturn(['id' => '700001', 'access_hash' => '-90001', 'nombre' => 'Destino real']));
        $this->post(route('admin.telegram-cv.preparar'), $this->datos())->assertSessionHasNoErrors()->assertRedirect();

        return TelegramCvEnvio::firstOrFail();
    }

    public function test_formulario_de_tarjeta_y_boton_desde_editor_usan_cuenta_del_sistema(): void
    {
        $this->get(route('tarjetas.editar', $this->persona))->assertOk()->assertSee(route('tarjetas.telegram', $this->persona), false);
        $this->get(route('admin.telegram-cv.crear', ['tipo' => 'tarjeta', 'cliente_id' => $this->persona->id]))->assertOk()->assertSee('Tarjeta guardada')->assertSee('Enviar tarjeta')->assertDontSee('sesion-ficticia');
    }

    public function test_tarjeta_prepara_pdf_privado_y_solo_despacha_al_confirmar_una_vez(): void
    {
        $e = $this->preparar();
        $this->assertSame('tarjeta', $e->tipo);
        $this->assertStringStartsWith('Tarjeta_', $e->cv_nombre);
        Storage::disk('local')->assertExists($e->cv_ruta);
        Queue::assertNothingPushed();
        $this->assertSame('Destino real', $e->destinatario);
        $this->assertArrayHasKey('diseno', $e->cv_opciones);
        $this->get(route('admin.telegram-cv.ver', $e))->assertOk()->assertSee('Tarjeta de presentación adjunta');
        $this->get(route('admin.telegram-cv.pdf', $e))->assertOk()->assertDownload($e->cv_nombre)->assertStreamedContent('%PDF-1.4 tarjeta preparada');
        $this->post(route('admin.telegram-cv.confirmar', $e), ['confirmar' => 1])->assertRedirect();
        $this->post(route('admin.telegram-cv.confirmar', $e), ['confirmar' => 1])->assertRedirect();
        Queue::assertPushed(EnviarTelegramCv::class, 1);
    }

    public function test_job_envia_solo_pdf_revisado_y_retiro_temporal_conserva_historial_y_opciones(): void
    {
        $e = $this->preparar();
        $e->update(['estado' => 'en_cola', 'encolado_en' => now()]);
        $adapter = \Mockery::mock(TelegramCvCliente::class);
        $adapter->shouldReceive('operar')->once()->withArgs(fn ($c, $a, $d) => $a === 'enviar' && $d['tipo'] === 'tarjeta' && $d['archivo_sha256'] === $e->cv_sha256 && str_ends_with($d['archivo'], 'cv.pdf'))->andReturn(['mensaje_id' => '101']);
        (new EnviarTelegramCv($e->id))->handle($adapter);
        $e->refresh();
        $this->assertSame('enviado', $e->estado);
        app(CvEnvioRetencion::class)->borrar($e);
        Storage::disk('local')->assertMissing($e->cv_ruta);
        $this->assertNotNull($e->fresh()->cv_eliminado_en);
        $opciones = $e->cv_opciones;
        $this->persona->update(['primer_nombre' => 'Actual']);
        $this->partialMock(TarjetaPdf::class, fn ($m) => $m->shouldReceive('generar')->once()->withArgs(fn ($c, $op) => $c->primer_nombre === 'Actual' && $op === $opciones)->andReturn('%PDF-1.4 tarjeta actual'));
        $this->get(route('admin.telegram-cv.pdf', $e))->assertOk()->assertContent('%PDF-1.4 tarjeta actual')->assertHeader('X-MiCV-CV', 'regenerado-datos-actuales');
        Storage::disk('local')->assertMissing($e->cv_ruta);
    }

    public function test_cliente_no_puede_adjuntar_tarjeta_de_otra_persona(): void
    {
        $otro = Cliente::create(['primer_nombre' => 'Otra', 'primer_apellido' => 'Persona', 'activo' => true]);
        $d = $this->datos();
        $d['cliente_id'] = $otro->id;
        $this->post(route('admin.telegram-cv.preparar'), $d)->assertNotFound();
        $this->get(route('admin.telegram-cv.crear', ['tipo' => 'tarjeta', 'cliente_id' => $otro->id]))->assertNotFound();
        $this->assertSame(0, TelegramCvEnvio::count());
    }

    public function test_job_bloquea_pdf_alterado_y_cliente_desactivado(): void
    {
        $e = $this->preparar();
        $e->update(['estado' => 'en_cola']);
        Storage::disk('local')->put($e->cv_ruta, '%PDF-1.4 alterado');
        $adapter = \Mockery::mock(TelegramCvCliente::class);
        $adapter->shouldNotReceive('operar');
        (new EnviarTelegramCv($e->id))->handle($adapter);
        $this->assertSame('fallido', $e->fresh()->estado);
        $e->update(['estado' => 'en_cola']);
        $this->persona->update(['activo' => false]);
        (new EnviarTelegramCv($e->id))->handle($adapter);
        $this->assertSame('fallido', $e->fresh()->estado);
    }

    public function test_cyber_con_permiso_solo_tarjetas_puede_enviar_tarjetas_pero_no_cv_y_pierde_permiso_antes_del_job(): void
    {
        $cy = Cyber::create(['codigo' => 'TARJETAS', 'nombre' => 'Negocio', 'activo' => true]);
        $u = $this->usuario('cyber', $cy, ['tarjetas']);
        $this->persona->cybers()->attach($cy->id);
        $this->actingAs($u);
        $this->get(route('admin.telegram-cv.crear', ['tipo' => 'tarjeta', 'cliente_id' => $this->persona->id]))->assertOk();
        $d = $this->datos();
        $d['tipo'] = 'cv';
        $this->post(route('admin.telegram-cv.preparar'), $d)->assertForbidden();
        $e = $this->preparar();
        $e->update(['estado' => 'en_cola']);
        $u->update(['permisos' => []]);
        $adapter = \Mockery::mock(TelegramCvCliente::class);
        $adapter->shouldNotReceive('operar');
        (new EnviarTelegramCv($e->id))->handle($adapter);
        $this->assertSame('fallido',$e->fresh()->estado);
    }
}
