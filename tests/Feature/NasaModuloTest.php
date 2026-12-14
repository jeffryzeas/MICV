<?php

namespace Tests\Feature;

use App\Http\Middleware\AceptaTerminos;
use App\Http\Middleware\CorreoVerificado;
use App\Models\Configuracion;
use App\Models\Cyber;
use App\Models\NasaFavorito;
use App\Models\User;
use App\Services\Nasa\Apod;
use App\Services\Nasa\Cliente;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Tests\TestCase;

class NasaModuloTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware([CorreoVerificado::class, AceptaTerminos::class]);
        Cache::flush();
        Http::preventStrayRequests();
        $this->admin = $this->usuario('admin');
    }

    private function usuario(string $rol, ?Cyber $cy = null, ?array $permisos = null, ?int $encargado = null): User
    {
        $s = Str::random(8);

        return User::create(['usuario' => $s, 'email' => $s.'@example.test', 'name' => 'Prueba', 'password' => 'Prueba12345678', 'rol' => $rol, 'cyber_id' => $cy?->id, 'activo' => true, 'permisos' => $permisos, 'encargado_id' => $encargado]);
    }

    private function apodFalsa(array $extra = []): array
    {
        return $extra + [
            'date' => '2026-12-12',
            'title' => 'The Horsehead Nebula',
            'hdurl' => 'https://assets.science.nasa.gov/content/dam/science/apod/2026/horse.jpg',
            'url' => 'https://science.nasa.gov/apod/2026/12/12/',
            'media_type' => 'image',
            'explanation' => '<p><strong>Explanation:</strong> A dark &amp; dusty cloud.</p><p>Tomorrow\'s picture: something else</p>',
            'copyright' => 'Image Credit &amp; Copyright: Ana Pérez',
        ];
    }

    public function test_acceso_lo_decide_el_admin(): void
    {
        $cy = Cyber::create(['codigo' => Str::upper(Str::random(8)), 'nombre' => 'Negocio', 'activo' => true]);
        $encargado = $this->usuario('cyber', $cy);
        $cajero = $this->usuario('cyber', $cy, ['pos.vender'], $encargado->id);
        $cliente = $this->usuario('cliente');
        $ids = fn (User $u) => collect(\App\Support\Menu::para($u))->pluck('id')->all();

        $this->actingAs($this->admin)->get(route('nasa.index'))->assertOk()->assertSee('Centro espacial NASA');
        $this->assertContains('nasa', $ids($this->admin));
        foreach ([$encargado, $cajero, $cliente] as $u) {
            $this->actingAs($u)->get(route('nasa.index'))->assertForbidden();
            $this->assertNotContains('nasa', $ids($u));
        }

        $this->actingAs($encargado)->post(route('nasa.configuracion.guardar'), ['nasa_negocios' => 1])->assertForbidden();
        $this->actingAs($this->admin)->post(route('nasa.configuracion.guardar'), ['nasa_negocios' => 1])->assertRedirect();
        $this->assertTrue(Configuracion::actual()->nasa_negocios);

        $this->actingAs($encargado)->get(route('nasa.index'))->assertOk()->assertDontSee(route('nasa.configuracion'));
        $this->actingAs($cajero)->get(route('nasa.index'))->assertForbidden(); // le falta el permiso
        $cajero->update(['permisos' => ['pos.vender', 'nasa']]);
        $this->actingAs($cajero->fresh())->get(route('nasa.apod'))->assertOk();
        $this->actingAs($cliente)->get(route('nasa.index'))->assertForbidden();
        $this->actingAs($encargado)->get(route('nasa.configuracion'))->assertForbidden();

        $this->actingAs($this->admin)->post(route('nasa.configuracion.guardar'), ['nasa_clientes' => 1]);
        $this->actingAs($cliente)->get(route('nasa.exoplanetas'))->assertOk();
        $this->assertContains('nasa', $ids($cliente));
        $this->actingAs($encargado)->get(route('nasa.index'))->assertForbidden(); // se desmarcó negocios
    }

    public function test_todas_las_paginas_cargan(): void
    {
        $this->actingAs($this->admin);
        foreach (['index', 'apod', 'asteroides', 'tierra', 'clima', 'biblioteca', 'exoplanetas', 'favoritos', 'configuracion'] as $p) {
            $this->get(route('nasa.'.$p))->assertOk()->assertSee('data-nasa="'.$p.'"', false);
        }
    }

    public function test_la_llave_se_guarda_cifrada_y_se_puede_quitar(): void
    {
        $llave = str_repeat('Ab3', 14);
        $this->actingAs($this->admin)->post(route('nasa.configuracion.guardar'), ['nasa_api_key' => 'con espacios!'])->assertSessionHasErrors('nasa_api_key');
        $this->actingAs($this->admin)->post(route('nasa.configuracion.guardar'), ['nasa_api_key' => $llave])->assertSessionHasNoErrors();
        $this->assertSame($llave, Cliente::llave());
        $this->assertFalse(Cliente::usaDemo());
        $this->assertStringNotContainsString($llave, (string) DB::table('configuracion')->value('nasa_api_key'));
        $this->assertArrayNotHasKey('nasa_api_key', Configuracion::actual()->toArray());
        $this->actingAs($this->admin)->get(route('nasa.configuracion'))->assertOk()->assertDontSee($llave);

        $this->actingAs($this->admin)->post(route('nasa.configuracion.guardar'), ['quitar_llave' => 1]);
        $this->assertSame('DEMO_KEY', Cliente::llave());
    }

    public function test_apod_nueva_api_limpia_el_texto_y_descarta_el_relleno(): void
    {
        Http::fake(['science.nasa.gov/*' => Http::response([$this->apodFalsa()], 200, ['X-WP-Total' => '11000', 'X-WP-TotalPages' => '11000'])]);
        $j = $this->actingAs($this->admin)->getJson(route('nasa.api.apod', ['modo' => 'hoy']))->assertOk()->json('foto');
        $this->assertSame('The Horsehead Nebula', $j['titulo']);
        $this->assertSame('A dark & dusty cloud.', $j['explicacion']);
        $this->assertSame('Ana Pérez', $j['credito']);
        $this->assertSame('imagen', $j['tipo']);
        $this->assertStringEndsWith('?w=900', $j['imagen']);
        Http::assertSent(fn ($r) => str_starts_with($r->url(), 'https://science.nasa.gov/wp-json/wp/v2/apod-basic') && !str_contains($r->url(), 'api_key'));

        $this->assertNull(Apod::normalizar(['title' => 'NASA Science', 'date' => '2026-12-12']));
        $video = Apod::normalizar($this->apodFalsa(['hdurl' => null, 'media_type' => 'video', 'url' => 'https://www.youtube.com/embed/abcDEF123?rel=0']));
        $this->assertSame('video', $video['tipo']);
        $this->assertSame('https://www.youtube-nocookie.com/embed/abcDEF123?rel=0', $video['video']['embed']);
    }

    public function test_apod_por_fecha_usa_la_ruta_corta_y_valida(): void
    {
        Http::fake(['science.nasa.gov/*' => Http::response($this->apodFalsa(['date' => '2024-02-29']))]);
        $this->actingAs($this->admin)->getJson(route('nasa.api.apod', ['modo' => 'fecha', 'fecha' => '2024-02-29']))->assertOk()->assertJsonPath('foto.fecha', '2024-02-29');
        Http::assertSent(fn ($r) => str_ends_with(strtok($r->url(), '?'), '/apod-basic/240229'));
        $this->actingAs($this->admin)->getJson(route('nasa.api.apod', ['modo' => 'fecha', 'fecha' => '1990-01-01']))->assertStatus(424)->assertJsonPath('ok', false);
    }

    public function test_si_la_nasa_falla_muestra_la_ultima_copia(): void
    {
        Http::fakeSequence('science.nasa.gov/*')->push([$this->apodFalsa()])->push('caída', 500)->push('caída', 500)->push('caída', 500);
        $this->actingAs($this->admin)->getJson(route('nasa.api.apod'))->assertOk()->assertJsonPath('desactualizado', false);
        Cliente::vaciar();
        $this->actingAs($this->admin)->getJson(route('nasa.api.apod'))->assertOk()
            ->assertJsonPath('desactualizado', true)->assertJsonPath('foto.titulo', 'The Horsehead Nebula');
        $this->assertFalse(Cliente::estado()['apod']['ok']);
    }

    public function test_limite_agotado_da_un_mensaje_claro_y_guarda_el_limite(): void
    {
        Http::fake(['api.nasa.gov/*' => Http::response(['error' => ['code' => 'OVER_RATE_LIMIT']], 429, ['X-RateLimit-Limit' => '30', 'X-RateLimit-Remaining' => '0'])]);
        $r = $this->actingAs($this->admin)->getJson(route("nasa.api.asteroides", ["que" => "semana"])); $r->assertStatus(424);
        $this->assertStringContainsString('DEMO_KEY', $r->json('message'));
        $this->assertSame(0, Cliente::limite()['quedan']);
        Http::assertSent(fn ($r) => str_contains($r->url(), 'api_key=DEMO_KEY'));
    }

    public function test_asteroides_de_la_semana(): void
    {
        $neo = fn ($id, $km, $pel) => [
            'id' => $id, 'name' => "($id AB)", 'absolute_magnitude_h' => 22.1, 'is_potentially_hazardous_asteroid' => $pel, 'is_sentry_object' => false,
            'nasa_jpl_url' => 'http://ssd.jpl.nasa.gov/tools/sbdb_lookup.html#/?sstr='.$id,
            'estimated_diameter' => ['meters' => ['estimated_diameter_min' => 100, 'estimated_diameter_max' => 220]],
            'close_approach_data' => [['close_approach_date' => now()->format('Y-m-d'), 'close_approach_date_full' => now()->format('Y-M-d').' 10:00', 'epoch_date_close_approach' => now()->getTimestampMs(),
                'relative_velocity' => ['kilometers_per_second' => '12.5', 'kilometers_per_hour' => '45000'], 'miss_distance' => ['lunar' => (string) ($km / 384400), 'kilometers' => (string) $km], 'orbiting_body' => 'Earth']],
        ];
        Http::fake(['api.nasa.gov/neo/*' => Http::response(['near_earth_objects' => [now()->format('Y-m-d') => [$neo('3542519', 2000000, false), $neo('2465633', 700000, true)]]], 200, ['X-RateLimit-Limit' => '1000', 'X-RateLimit-Remaining' => '998'])]);
        $j = $this->actingAs($this->admin)->getJson(route('nasa.api.asteroides', ['que' => 'semana']))->assertOk()->json();
        $this->assertSame(2, $j['resumen']['total']);
        $this->assertSame(1, $j['resumen']['peligrosos']);
        $this->assertSame('2465633', $j['resumen']['mas_cerca']['id']);
        $this->assertStringStartsWith('https://', $j['asteroides'][0]['jpl']);
        $this->assertMatchesRegularExpression('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}$/', $j['asteroides'][0]['fecha']);
        $this->assertSame(2, collect($j['por_dia'])->sum('total'));
        $this->assertSame(998, Cliente::limite()['quedan']);
    }

    public function test_tablas_del_jpl_y_coordenadas_de_bolidos(): void
    {
        Http::fake([
            'ssd-api.jpl.nasa.gov/fireball.api*' => Http::response(['fields' => ['date', 'energy', 'impact-e', 'lat', 'lat-dir', 'lon', 'lon-dir', 'alt', 'vel'], 'data' => [['2026-11-30 10:00:00', '5.1', '0.18', '10.5', 'S', '84.2', 'W', '30.1', null]]]),
            'ssd-api.jpl.nasa.gov/cad.api*' => Http::response(['fields' => ['des', 'cd', 'dist', 'v_rel', 'h', 'diameter', 'fullname'], 'data' => [['2026 XA', '2026-Dec-20 04:00', '0.002', '9.1', '27.5', null, '  (2026 XA)']]]),
        ]);
        $b = $this->actingAs($this->admin)->getJson(route('nasa.api.asteroides', ['que' => 'bolidos']))->assertOk()->json('bolidos.0');
        $this->assertSame(-10.5, $b['lat']);
        $this->assertSame(-84.2, $b['lon']);
        $this->assertNull($b['velocidad_kms']);
        $c = $this->actingAs($this->admin)->getJson(route('nasa.api.asteroides', ['que' => 'cercanos']))->assertOk()->json('acercamientos.0');
        $this->assertSame('(2026 XA)', $c['nombre']);
        $this->assertEqualsWithDelta(0.78, $c['distancia_lunar'], 0.01);
        $this->assertGreaterThan(0, $c['diametro_aprox_m']);
    }

    public function test_eventos_naturales_y_clima_espacial(): void
    {
        Http::fake([
            'eonet.gsfc.nasa.gov/*' => Http::response(['events' => [[
                'id' => 'EONET_1', 'title' => 'Volcán Arenal', 'categories' => [['id' => 'volcanoes', 'title' => 'Volcanoes']], 'sources' => [['id' => 'SIVolcano', 'url' => 'https://volcano.si.edu/x']],
                'geometry' => [['date' => '2026-12-01T00:00:00Z', 'type' => 'Point', 'coordinates' => [-84.7, 10.46]]],
            ]]]),
            'api.nasa.gov/DONKI/FLR*' => Http::response([['flrID' => 'F1', 'beginTime' => '2026-12-10T01:00Z', 'peakTime' => '2026-12-10T01:20Z', 'classType' => 'X1.2', 'link' => 'https://webtools.ccmc.gsfc.nasa.gov/x'], ['flrID' => 'F2', 'beginTime' => '2026-12-11T01:00Z', 'classType' => 'M5.0']]),
            'api.nasa.gov/DONKI/*' => Http::response([]),
        ]);
        $e = $this->actingAs($this->admin)->getJson(route('nasa.api.tierra', ['que' => 'eventos']))->assertOk()->json();
        $this->assertSame('Volcanes', $e['eventos'][0]['categoria_nombre']);
        $this->assertSame(10.46, $e['eventos'][0]['lat']);
        $r = $this->actingAs($this->admin)->getJson(route('nasa.api.clima', ['que' => 'resumen']))->assertOk()->json();
        $this->assertSame(2, $r['llamaradas']);
        $this->assertSame('X1.2', $r['mas_fuerte']['clase']);
        $this->assertSame(1, $r['llamaradas_x']);
    }

    public function test_favoritos_se_agregan_quitan_y_son_privados(): void
    {
        $dato = ['tipo' => 'apod', 'ref' => '261212', 'titulo' => 'Horsehead', 'imagen' => 'https://assets.science.nasa.gov/a.jpg', 'enlace' => 'https://www.youtube.com/x', 'datos' => ['fecha' => '2026-12-12']];
        $this->actingAs($this->admin)->postJson(route('nasa.api.favorito'), $dato)->assertOk()->assertJsonPath('favorito', true);
        $f = NasaFavorito::first();
        $this->assertNull($f->enlace); // un enlace fuera de la NASA no se guarda
        $this->actingAs($this->admin)->postJson(route('nasa.api.favorito'), ['imagen' => 'https://malo.example/x.jpg'] + $dato)->assertOk()->assertJsonPath('favorito', false);
        $this->assertSame(0, NasaFavorito::count());
        $this->actingAs($this->admin)->postJson(route('nasa.api.favorito'), $dato);
        $this->actingAs($this->admin)->getJson(route('nasa.api.favoritos'))->assertExactJson(['apod:261212']);
        $this->actingAs($this->admin)->get(route('nasa.favoritos'))->assertSee('Horsehead');

        Configuracion::actual()->update(['nasa_clientes' => true]);
        $otro = $this->usuario('cliente');
        $this->actingAs($otro)->getJson(route('nasa.api.favoritos'))->assertExactJson([]);
        $this->actingAs($otro)->postJson(route('nasa.api.favorito'), ['tipo' => 'virus'] + $dato)->assertStatus(422);
    }

    public function test_cabeceras_de_seguridad_permiten_imagenes_de_la_nasa_solo_en_el_modulo(): void
    {
        $csp = $this->actingAs($this->admin)->get(route('nasa.apod'))->headers->get('Content-Security-Policy');
        $this->assertStringContainsString('https://*.nasa.gov', $csp);
        $this->assertStringContainsString('youtube-nocookie', $csp);
        $otro = $this->actingAs($this->admin)->get(route('dashboard'))->headers->get('Content-Security-Policy');
        $this->assertStringNotContainsString('nasa.gov', (string) $otro);
    }
}
