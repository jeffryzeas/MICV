<?php

namespace Tests\Feature;

use App\Http\Middleware\AceptaTerminos;
use App\Http\Middleware\CorreoVerificado;
use App\Models\Cyber;
use App\Models\Reciclaje\Aviso;
use App\Models\Reciclaje\Boleta;
use App\Models\Reciclaje\Personal;
use App\Models\Reciclaje\PichingaMovimiento;
use App\Models\Reciclaje\Solvente;
use App\Models\Reciclaje\SolventeConsumo;
use App\Models\User;
use App\Models\WhatsApp\Cuenta;
use App\Models\WhatsApp\Plantilla;
use App\Services\Reciclaje\Excel;
use App\Support\Reciclaje;
use App\Support\Reciclaje\Sms;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as Peticion;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Tests\TestCase;

/** Reciclaje: Excel de boletas, reporte diario al jefe por WhatsApp (los textos de «Mensajes / SMS») y cumpleaños. */
class ReciclajeAvisosTest extends TestCase
{
    use RefreshDatabase;

    private Cyber $rec;

    private User $jefe;

    private array $enviados = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware([CorreoVerificado::class, AceptaTerminos::class]);
        Http::preventStrayRequests();
        Carbon::setTestNow(Carbon::parse('2026-12-21 17:30:00', 'America/Costa_Rica'));
        $this->rec = Cyber::create(['codigo' => 'REI', 'nombre' => 'Reciclaje de Envases', 'tipo_negocio' => 'reciclaje', 'naturaleza' => 'juridica', 'pais' => 'CR',
            'perfil_uso' => 'reciclaje', 'modulos' => array_keys(Reciclaje::MODULOS), 'activo' => true]);
        $this->jefe = User::create(['usuario' => 'BERNY', 'name' => 'Berny', 'email' => 'berny@example.test', 'password' => 'Prueba12345678', 'rol' => 'cyber', 'activo' => true]);
        $this->jefe->forceFill(['cyber_id' => $this->rec->id])->save();
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        Reciclaje::usar(null);
        parent::tearDown();
    }

    private function whatsapp(): void
    {
        Cuenta::actual()->fill(['token' => str_repeat('EAAB', 20), 'phone_number_id' => '1111111111', 'waba_id' => '2222222222', 'numero' => '+506 8888 0000', 'conectado_en' => now(), 'metodo' => 'manual'])->save();
        Plantilla::create(['nombre' => Plantilla::SISTEMA['rec_resumen'], 'idioma' => 'es', 'categoria' => 'UTILITY', 'estado' => 'APPROVED',
            'cuerpo' => 'Buenas tardes {{1}}. Ya están listos los mensajes del día {{2}} de {{3}}. Toque «Ver mensajes» y se los enviamos por este chat.',
            'botones' => [['type' => 'QUICK_REPLY', 'text' => 'Ver mensajes']], 'variables' => [1 => 'libre', 2 => 'libre', 3 => 'libre']]);
        Plantilla::create(['nombre' => Plantilla::SISTEMA['rec_cumple'], 'idioma' => 'es', 'categoria' => 'MARKETING', 'estado' => 'APPROVED',
            'cuerpo' => '¡Feliz cumpleaños, {{1}}! De parte de {{2}}.', 'variables' => [1 => 'libre', 2 => 'libre']]);
        Http::fake(['graph.facebook.com/*/messages' => function (Peticion $r) {
            $this->enviados[] = $r->data();

            return Http::response(['messages' => [['id' => 'wamid.'.Str::random(12)]]]);
        }]);
    }

    private function webhook(array $mensaje, string $de = '50688881111')
    {
        $cuerpo = json_encode(['object' => 'whatsapp_business_account', 'entry' => [['id' => '2222222222', 'changes' => [['field' => 'messages', 'value' => [
            'messaging_product' => 'whatsapp', 'metadata' => ['phone_number_id' => '1111111111'],
            'contacts' => [['wa_id' => $de, 'profile' => ['name' => 'Berny']]],
            'messages' => [$mensaje + ['from' => $de, 'id' => 'wamid.'.Str::random(10), 'timestamp' => (string) time()]],
        ]]]]]]);

        return $this->call('POST', route('webhooks.whatsapp.recibir'), [], [], [], $this->transformHeadersToServerVars(['Content-Type' => 'application/json']), $cuerpo);
    }

    /** Un día con movimiento: pichingas y un solvente usado. */
    private function dia(): void
    {
        Reciclaje::usar($this->rec);
        PichingaMovimiento::create(['fecha' => now()->toDateString(), 'tipo' => 'Pichinga 5 gl', 'cantidad' => 40, 'movimiento' => 'lavada', 'cuenta' => true, 'responsable' => 'José']);
        $s = Solvente::create(['nombre' => 'Thinner lavado', 'tipo' => 'thinner', 'proposito' => 'lavar', 'galones_total' => 55, 'estado' => 'activo']);
        SolventeConsumo::create(['solvente_id' => $s->id, 'fecha' => now()->toDateString(), 'persona' => 'José', 'galones' => 6, 'estanones_lavados' => 20]);
        Reciclaje::usar(null);
    }

    public function test_excel_de_boletas_bien_estructurado(): void
    {
        $hojas = null;
        $this->mock(Excel::class)->shouldReceive('descargar')->once()->andReturnUsing(function ($titulo, $periodo, $h) use (&$hojas) {
            $hojas = $h;

            return response('xlsx');
        });
        Reciclaje::usar($this->rec);
        Boleta::create(['numero' => '0001', 'fecha' => now()->toDateString(), 'nombre' => 'Recolector Norte', 'nombre_tipo' => 'proveedor', 'movimiento' => 'entrada',
            'detalles' => [['item' => 'Estañones de Metal Primera', 'cant' => '10', 'recoleccion' => true, 'peso' => '120'], ['item' => 'Pichingas 5 gl', 'cant' => '4', 'entrega' => true],
                ['item' => 'Cubetas', 'cant' => null]]]);
        Reciclaje::usar(null);

        $this->actingAs($this->jefe)->get(route('reciclaje.boletas.excel'))->assertOk();
        $this->assertSame(['Boletas', 'Detalle de envases', 'Por cliente o proveedor', 'Por tipo de envase'], array_column($hojas, 'nombre'));
        $b = $hojas[0]['filas'][0];
        $this->assertSame(['0001', now()->toDateString(), 'Recolector Norte', 'Proveedor'], array_slice($b, 0, 4));
        $this->assertSame([10, 4, 120.0], [$b[8], $b[9], $b[10]]); // recolectados, entregados, peso
        $this->assertCount(2, $hojas[1]['filas']); // la fila vacía de la boleta impresa no cuenta
        $this->assertSame(['Recolección', 'Entrega'], array_column($hojas[1]['filas'], 5));
        $this->assertTrue($hojas[0]['totales']);
    }

    public function test_reporte_al_jefe_con_los_mismos_textos_de_mensajes_sms(): void
    {
        $this->whatsapp();
        $this->dia();
        $this->actingAs($this->jefe)->put(route('reciclaje.avisos.guardar'), ['aviso_activo' => 1, 'aviso_hora' => '17:00',
            'destinos' => [['nombre' => 'Berny Rodríguez', 'telefono' => '8888 1111']], 'incluir' => ['resumen', 'pichingas', 'solventes']])->assertSessionHasNoErrors();
        $this->actingAs($this->jefe)->get(route('reciclaje.avisos.index'))->assertOk()->assertSee('Ver mensajes')->assertSee('Lavado del día');

        // El jefe no ha escrito en 24 h: le llega el aviso con el botón «Ver mensajes» (sin PDF).
        $this->actingAs($this->jefe)->post(route('reciclaje.avisos.enviar'))->assertSessionHas('ok');
        $this->assertCount(1, $this->enviados);
        $t = $this->enviados[0];
        $this->assertSame('50688881111', $t['to']);
        $this->assertSame(Plantilla::SISTEMA['rec_resumen'], $t['template']['name']);
        $this->assertSame('body', $t['template']['components'][0]['type']);
        $this->assertSame('Berny', $t['template']['components'][0]['parameters'][0]['text']);
        $aviso = Aviso::withoutGlobalScopes()->firstOrFail();
        $this->assertSame('esperando', $aviso->estado);
        $this->assertSame('rec:'.$aviso->id, $t['template']['components'][1]['parameters'][0]['payload']);
        $this->assertFalse(collect($this->enviados)->contains(fn ($x) => ($x['type'] ?? '') === 'document'));

        // Toca «Ver mensajes»: le llegan los textos idénticos a los de «Mensajes / SMS».
        $this->webhook(['type' => 'button', 'button' => ['text' => 'Ver mensajes', 'payload' => 'rec:'.$aviso->id]])->assertOk();
        Reciclaje::usar($this->rec);
        $esperados = [Sms::resumenDia(now()), Sms::pichingas(now(), null), Solvente::first()->textoSms()];
        Reciclaje::usar(null);
        $textos = collect($this->enviados)->where('type', 'text')->pluck('text.body')->all();
        $this->assertSame($esperados, $textos);
        $this->assertSame('enviado', $aviso->fresh()->estado);
        // Si Meta repite el botón no se mandan otra vez.
        $this->webhook(['type' => 'button', 'button' => ['text' => 'Ver mensajes', 'payload' => 'rec:'.$aviso->id]])->assertOk();
        $this->assertCount(3, collect($this->enviados)->where('type', 'text'));

        // Con la ventana de 24 h abierta, los textos salen directo (sin aviso).
        $this->enviados = [];
        $this->actingAs($this->jefe)->post(route('reciclaje.avisos.enviar'))->assertSessionHas('ok');
        $this->assertSame(['text', 'text', 'text'], array_column($this->enviados, 'type'));
    }

    public function test_el_reporte_sale_solo_una_vez_cada_tarde(): void
    {
        $this->whatsapp();
        $this->dia();
        Reciclaje::usar($this->rec);
        \App\Models\Reciclaje\PerfilNegocio::firstOrCreate([], ['nombre' => 'Reciclaje de Envases'])->update(['aviso_activo' => true, 'aviso_hora' => '17:00',
            'aviso_destinos' => [['nombre' => 'Berny', 'telefono' => '+506 8888 1111']]]);
        Reciclaje::usar(null);

        $this->artisan('reciclaje:avisos')->assertSuccessful();
        $this->artisan('reciclaje:avisos')->assertSuccessful();
        $this->assertSame(1, Aviso::withoutGlobalScopes()->where('tipo', 'resumen')->count());
        $this->assertCount(1, $this->enviados);

        // Antes de la hora no sale; otro negocio sin el módulo tampoco.
        Carbon::setTestNow(Carbon::parse('2026-12-22 16:00:00', 'America/Costa_Rica'));
        $this->artisan('reciclaje:avisos')->assertSuccessful();
        $this->assertSame(1, Aviso::withoutGlobalScopes()->where('tipo', 'resumen')->count());
    }

    public function test_cumpleanos_con_felicitacion_por_whatsapp_una_vez_por_ano(): void
    {
        $this->whatsapp();
        Reciclaje::usar($this->rec);
        $ana = Personal::create(['nombre' => 'Ana Mora', 'telefono' => '8888 2222', 'activo' => true, 'puestos' => ['operario'], 'fecha_nacimiento' => '1990-12-21']);
        Personal::create(['nombre' => 'Luis Brenes', 'telefono' => '8888 3333', 'activo' => true, 'puestos' => ['chofer'], 'fecha_nacimiento' => '1985-12-28']);
        Reciclaje::usar(null);

        $this->actingAs($this->jefe)->get(route('reciclaje.cumpleanos.index'))->assertOk()
            ->assertSee('Hoy cumplen años')->assertSee('Ana Mora')->assertSee('En 7 días')->assertSee('cumple 36');
        $this->actingAs($this->jefe)->get(route('reciclaje.inicio'))->assertSee('Hoy cumple años');

        $this->actingAs($this->jefe)->post(route('reciclaje.cumpleanos.felicitar'), ['tipo' => 'personal', 'id' => $ana->id])->assertSessionHas('ok');
        $this->assertSame(Plantilla::SISTEMA['rec_cumple'], $this->enviados[0]['template']['name']);
        $this->assertSame(['Ana', 'Reciclaje de Envases'], array_column($this->enviados[0]['template']['components'][0]['parameters'], 'text'));
        $this->actingAs($this->jefe)->post(route('reciclaje.cumpleanos.felicitar'), ['tipo' => 'personal', 'id' => $ana->id])->assertSessionHas('ok');
        $this->assertCount(1, $this->enviados); // «Ya se le felicitó este año»

        // Automático: no la repite; el texto para SMS usa el nombre y el negocio.
        Reciclaje::usar($this->rec);
        \App\Models\Reciclaje\PerfilNegocio::firstOrFail()->update(['cumple_activo' => true, 'cumple_hora' => '08:00', 'cumple_mensaje' => 'Feliz día {nombre}, de {negocio}']);
        $this->assertSame('Feliz día Ana, de Reciclaje de Envases', \App\Services\Reciclaje\Avisos::textoCumple('Ana Mora'));
        Reciclaje::usar(null);
        $this->artisan('reciclaje:avisos')->assertSuccessful();
        $this->assertCount(1, $this->enviados);
    }
}
