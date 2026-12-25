<?php

namespace Tests\Feature;

use App\Http\Middleware\AceptaTerminos;
use App\Http\Middleware\CorreoVerificado;
use App\Models\Cyber;
use App\Models\Reciclaje\Boleta;
use App\Models\Reciclaje\Carga;
use App\Models\Reciclaje\Certificado;
use App\Models\Reciclaje\Cliente;
use App\Models\Reciclaje\Despacho;
use App\Models\Reciclaje\Etiqueta;
use App\Models\Reciclaje\InformeEstanon;
use App\Models\Reciclaje\Insumo;
use App\Models\Reciclaje\OrdenTrabajo;
use App\Models\Reciclaje\Personal;
use App\Models\Reciclaje\Pintura;
use App\Models\Reciclaje\Proveedor;
use App\Models\Reciclaje\Solvente;
use App\Models\Reciclaje\Transporte;
use App\Models\User;
use App\Services\Reciclaje\Pdf;
use App\Support\Reciclaje;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/** Módulos de reciclaje (antes REI) dentro de MiCV: cada recicladora es un negocio con sus módulos y sus datos. */
class ReciclajeTest extends TestCase
{
    use RefreshDatabase;

    private Cyber $rec;

    private User $jefe;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware([CorreoVerificado::class, AceptaTerminos::class]);
        // Chromium se prueba aparte: aquí el PDF es falso para que las pruebas sean rápidas.
        $this->app->instance(Pdf::class, new class extends Pdf {
            public function generar(string $html, array $o = []): string
            {
                return '%PDF-1.4 prueba '.strlen($html);
            }
        });
        $this->admin = User::create(['usuario' => 'ADMINREC', 'name' => 'Admin', 'email' => 'admin-rec@example.test', 'password' => 'Prueba12345678', 'rol' => 'admin', 'activo' => true]);
        $this->rec = $this->negocio('REI', 'Reciclaje de Envases Industriales', array_keys(Reciclaje::MODULOS));
        $this->jefe = $this->usuario($this->rec, 'BERNY', 'Berny Rodríguez');
    }

    private function negocio(string $codigo, string $nombre, array $modulos): Cyber
    {
        return Cyber::create(['codigo' => $codigo, 'nombre' => $nombre, 'tipo_negocio' => 'reciclaje', 'naturaleza' => 'juridica', 'pais' => 'CR',
            'perfil_uso' => 'reciclaje', 'modulos' => $modulos, 'activo' => true, 'color_primario' => '#0B3C74', 'color_secundario' => '#C9971F']);
    }

    private function usuario(Cyber $c, string $usuario, string $nombre, ?User $encargado = null, ?array $permisos = null): User
    {
        $u = User::create(['usuario' => $usuario, 'name' => $nombre, 'email' => strtolower($usuario).'@example.test', 'password' => 'Prueba12345678', 'rol' => 'cyber', 'activo' => true]);
        $u->forceFill(['cyber_id' => $c->id, 'encargado_id' => $encargado?->id, 'permisos' => $permisos])->save();

        return $u->fresh();
    }

    /** Arma una operación completa por la web, como la haría la recicladora. */
    private function operacion(User $u): array
    {
        $this->actingAs($u);
        $this->post(route('reciclaje.clientes.store'), ['nombre' => 'Pinturas del Valle', 'contacto' => 'Ana Mora', 'telefono' => '8888-0000', 'activo' => 1,
            'contactos' => [['nombre' => 'Luis Recibe', 'cargo' => 'Bodega', 'puede_recibir' => 1, 'activo' => 1]]])->assertRedirect()->assertSessionHasNoErrors();
        $cliente = Cliente::firstOrFail();
        $this->post(route('reciclaje.transportes.store'), ['transportista' => 'Transportes Mora', 'conductor' => 'José', 'placa' => 'C-123', 'activo' => 1])->assertSessionHasNoErrors();
        $this->post(route('reciclaje.personal.store'), ['nombre' => 'Berny Rodríguez', 'cedula' => '1-1111-1111', 'puestos' => ['gerente', 'responsable_proceso'], 'activo' => 1])->assertSessionHasNoErrors();
        $this->post(route('reciclaje.proveedores.store'), ['nombre' => 'Recolector Norte', 'cedula' => '3-101', 'tipo' => 'metal', 'activo' => 1])->assertSessionHasNoErrors();
        $persona = Personal::firstOrFail();
        $proveedor = Proveedor::firstOrFail();
        $transporte = Transporte::firstOrFail();

        $this->post(route('reciclaje.boletas.store'), ['numero' => '0001', 'fecha' => now()->toDateString(), 'nombre_tipo' => 'proveedor', 'nombre_id' => $proveedor->id,
            'firma_reciclaje_personal_id' => $persona->id, 'firma_cliente_tipo' => 'proveedor', 'firma_cliente_id' => $proveedor->id,
            'item' => [Boleta::tiposEnvase()[0]], 'cant' => [10], 'recoleccion' => [1], 'peso' => [120]])->assertSessionHasNoErrors();

        $this->post(route('reciclaje.despachos.store'), ['numero_viaje' => 1, 'fecha' => now()->toDateString(), 'factura' => 'F-1', 'orden_compra' => 'OC-9',
            'cliente_id' => $cliente->id, 'cliente_contacto_id' => $cliente->contactos()->first()->id, 'transporte_id' => $transporte->id,
            'tipo_envase' => 'metalico', 'capacidad' => '200 L'])->assertSessionHasNoErrors();

        $this->post(route('reciclaje.informes-estanones.store'), ['mes' => now()->format('Y-m'), 'proveedor_id' => $proveedor->id])->assertSessionHasNoErrors();
        $this->post(route('reciclaje.cargas.store'), ['titulo' => 'Viaje a Limón', 'fecha' => now()->toDateString()])->assertSessionHasNoErrors();
        $carga = Carga::firstOrFail();
        $this->post(route('reciclaje.cargas.productos.store', $carga), ['nombre' => 'Estañón azul'])->assertSessionHasNoErrors();
        $this->post(route('reciclaje.cargas.bloques.store', $carga), [])->assertSessionHasNoErrors();
        $this->post(route('reciclaje.cargas.items.store', [$carga, $carga->bloques()->first()]), ['carga_producto_id' => $carga->productos()->first()->id, 'cantidad' => 40])->assertSessionHasNoErrors();

        $this->post(route('reciclaje.solventes.store'), ['tipo' => 'thinner', 'nombre' => 'Thinner lavado', 'proposito' => 'lavar', 'galones_total' => 55])->assertSessionHasNoErrors();
        $solvente = Solvente::firstOrFail();
        $this->post(route('reciclaje.solventes.consumo', $solvente), ['fecha' => now()->toDateString(), 'persona' => 'José', 'galones' => 5, 'estanones_lavados' => 20])->assertSessionHasNoErrors();
        $this->post(route('reciclaje.pinturas.store'), ['nombre' => 'Esmalte azul', 'color' => 'Azul', 'cubetas_total' => 10, 'alerta_minima' => 1])->assertSessionHasNoErrors();
        $pintura = Pintura::firstOrFail();
        $this->post(route('reciclaje.pinturas.entrada', $pintura), ['fecha' => now()->toDateString(), 'cubetas' => 2])->assertSessionHasNoErrors();
        $this->post(route('reciclaje.pinturas.gasto', $pintura), ['fecha' => now()->toDateString(), 'cubetas' => 1, 'estanones_pintados' => 30])->assertSessionHasNoErrors();
        $this->post(route('reciclaje.insumos.store'), ['nombre' => 'Trapos', 'categoria' => 'trapos', 'unidad' => 'kg', 'alerta_minima' => 2])->assertSessionHasNoErrors();
        $insumo = Insumo::firstOrFail();
        $this->post(route('reciclaje.insumos.movimiento', $insumo), ['fecha' => now()->toDateString(), 'tipo' => 'entrada', 'cantidad' => 10])->assertSessionHasNoErrors();
        $this->post(route('reciclaje.desechos.store'), ['fecha' => now()->toDateString(), 'peso' => 15, 'tipo_residuo' => 'Lodos de pintura'])->assertSessionHasNoErrors();
        $this->post(route('reciclaje.pichingas.tipo'), ['nombre' => 'Pichinga 5 gl'])->assertSessionHasNoErrors();
        $this->post(route('reciclaje.pichingas.store'), ['fecha' => now()->toDateString(), 'tipo' => 'Pichinga 5 gl', 'cantidad' => 12, 'movimiento' => 'lavada', 'responsable' => 'José', 'cuenta' => 1])->assertSessionHasNoErrors();

        return compact('cliente', 'proveedor', 'persona', 'transporte', 'carga', 'solvente', 'pintura', 'insumo');
    }

    public function test_la_recicladora_trabaja_todos_sus_modulos_y_cada_pagina_y_pdf_abre(): void
    {
        $d = $this->operacion($this->jefe);

        // El despacho arma solo la orden, el certificado y la etiqueta; el lote usa el código del negocio.
        $despacho = Despacho::firstOrFail();
        $orden = OrdenTrabajo::firstOrFail();
        $this->assertStringStartsWith('REI-', (string) $orden->codigo_lote);
        $this->assertSame(1, Certificado::count());
        $etiqueta = Etiqueta::firstOrFail();
        $this->assertSame('Berny Rodríguez', $etiqueta->proveedor);
        $this->assertSame('RECICLAJE DE ENVASES INDUSTRIALES', $etiqueta->empresa);
        $this->assertSame($this->rec->id, (int) $despacho->cyber_id);

        // Todas las páginas GET de reciclaje responden (las de PDF, con PDF).
        $params = ['boleta' => Boleta::first(), 'orden' => $orden, 'despacho' => $despacho, 'certificado' => Certificado::first(), 'etiqueta' => $etiqueta,
            'carga' => $d['carga'], 'cliente' => $d['cliente'], 'proveedor' => $d['proveedor'], 'persona' => $d['persona'], 'transporte' => $d['transporte'],
            'solvente' => $d['solvente'], 'pintura' => $d['pintura'], 'insumo' => $d['insumo'], 'informe' => InformeEstanon::first(), 'desecho' => \App\Models\Reciclaje\Desecho::first()];
        $vistas = 0;
        foreach (Route::getRoutes() as $r) {
            if (!str_starts_with((string) $r->getName(), 'reciclaje.') || !in_array('GET', $r->methods(), true) || $r->getName() === 'reciclaje.negocio') {
                continue;
            }
            $faltan = array_diff($r->parameterNames(), array_keys($params));
            $this->assertSame([], $faltan, $r->getName());
            $url = route($r->getName(), array_intersect_key($params, array_flip($r->parameterNames())));
            $res = $this->actingAs($this->jefe)->get($url);
            $this->assertSame(200, $res->getStatusCode(), $r->getName().' → '.$res->getStatusCode());
            if (str_contains($r->getName(), 'pdf')) {
                $this->assertStringStartsWith('%PDF-', $res->getContent(), $r->getName());
            }
            $vistas++;
        }
        $this->assertGreaterThan(55, $vistas);

        // Ninguna acción (guardar, actualizar, borrar) revienta, ni con datos vacíos.
        $acciones = 0;
        foreach (Route::getRoutes() as $r) {
            $metodo = collect($r->methods())->first(fn ($m) => in_array($m, ['POST', 'PUT', 'PATCH', 'DELETE'], true));
            if (!$metodo || !str_starts_with((string) $r->getName(), 'reciclaje.') || str_ends_with((string) $r->getName(), '.destroy') || str_contains((string) $r->getName(), 'borrar')) {
                continue;
            }
            $extra = ['producto' => $d['carga']->productos()->first(), 'bloque' => $d['carga']->bloques()->first(), 'item' => \App\Models\Reciclaje\CargaBloqueItem::first(),
                'consumo' => \App\Models\Reciclaje\SolventeConsumo::first(), 'gasto' => \App\Models\Reciclaje\PinturaGasto::first(), 'entrada' => \App\Models\Reciclaje\PinturaEntrada::first(),
                'movimiento' => \App\Models\Reciclaje\InsumoMovimiento::first(), 'tipo' => \App\Models\Reciclaje\PichingaTipo::first(), 'pichinga' => \App\Models\Reciclaje\PichingaMovimiento::first()];
            $todo = $params + $extra;
            $url = route($r->getName(), array_intersect_key($todo, array_flip($r->parameterNames())));
            $res = $this->actingAs($this->jefe)->call($metodo, $url, ['_token' => csrf_token()]);
            $this->assertNotSame(500, $res->getStatusCode(), $r->getName().' revienta');
            $acciones++;
        }
        $this->assertGreaterThan(25, $acciones);

        // Menú y ruta de navegación.
        $html = $this->actingAs($this->jefe)->get(route('reciclaje.boletas.index'))->assertOk()->getContent();
        $this->assertStringContainsString('href="'.route('reciclaje.inicio').'"', $html); // «Panel» de la recicladora en su menú
        $this->assertStringContainsString('aria-label="Ruta de navegación"', $html);
    }

    public function test_cada_recicladora_ve_solo_sus_datos(): void
    {
        $this->operacion($this->jefe);
        $otra = $this->negocio('ECO', 'Eco Reciclaje', ['rec_boletas', 'rec_despachos', 'rec_clientes']);
        $ajeno = $this->usuario($otra, 'ECOJEFE', 'María Eco');

        $boleta = Boleta::withoutGlobalScopes()->firstOrFail();
        $despacho = Despacho::withoutGlobalScopes()->firstOrFail();
        $this->actingAs($ajeno)->get(route('reciclaje.boletas.show', $boleta))->assertNotFound();
        $this->actingAs($ajeno)->get(route('reciclaje.pdf.despacho', $despacho))->assertNotFound();
        $this->actingAs($ajeno)->delete(route('reciclaje.boletas.destroy', $boleta))->assertNotFound();
        $this->actingAs($ajeno)->get(route('reciclaje.boletas.index'))->assertOk()->assertDontSee('Recolector Norte');
        $this->actingAs($ajeno)->get(route('reciclaje.clientes.index'))->assertOk()->assertDontSee('Pinturas del Valle');

        // Los números van por negocio: la otra recicladora también empieza en 0001.
        Reciclaje::usar($otra);
        $p = Proveedor::create(['nombre' => 'Proveedor Eco', 'activo' => true]);
        $per = Personal::create(['nombre' => 'Firmante Eco', 'activo' => true, 'puestos' => ['gerente']]);
        Reciclaje::usar(null);
        $this->actingAs($ajeno)->post(route('reciclaje.boletas.store'), ['numero' => '0001', 'fecha' => now()->toDateString(), 'nombre_tipo' => 'proveedor', 'nombre_id' => $p->id,
            'firma_reciclaje_personal_id' => $per->id, 'firma_cliente_tipo' => 'otro', 'firma_cliente_otro_nombre' => 'X',
            'item' => [Boleta::tiposEnvase()[0]], 'cant' => [3], 'entrega' => [1]])->assertSessionHasNoErrors();
        $this->assertSame(2, Boleta::withoutGlobalScopes()->where('numero', '0001')->count());
        // No puede usar el personal de otra recicladora para firmar.
        $this->actingAs($ajeno)->post(route('reciclaje.boletas.store'), ['numero' => '0002', 'fecha' => now()->toDateString(), 'nombre_tipo' => 'proveedor', 'nombre_id' => $p->id,
            'firma_reciclaje_personal_id' => Personal::withoutGlobalScopes()->where('cyber_id', $this->rec->id)->value('id'), 'firma_cliente_tipo' => 'otro', 'firma_cliente_otro_nombre' => 'X',
            'item' => [Boleta::tiposEnvase()[0]], 'cant' => [3], 'entrega' => [1]])->assertSessionHasErrors('firma_reciclaje_personal_id');
    }

    public function test_modulos_por_negocio_y_permisos_por_persona(): void
    {
        // Un negocio sin reciclaje no ve nada de esto, ni con «todos los módulos».
        $cyber = Cyber::create(['codigo' => 'CYB', 'nombre' => 'Cyber normal', 'tipo_negocio' => 'cyber', 'naturaleza' => 'natural', 'pais' => 'CR', 'perfil_uso' => 'integral', 'modulos' => null, 'activo' => true]);
        $otro = $this->usuario($cyber, 'CYBJEFE', 'Pedro Cyber');
        $this->assertFalse($cyber->moduloHabilitado('rec_boletas'));
        $this->actingAs($otro)->get(route('reciclaje.inicio'))->assertForbidden();
        $this->assertStringNotContainsString('Panel de reciclaje', $this->actingAs($otro)->get(route('dashboard'))->getContent());

        // El empleado solo entra a los módulos que su encargado le dio.
        $bodega = $this->usuario($this->rec, 'BODEGA', 'Juan Bodega', $this->jefe, ['rec_solventes', 'rec_pinturas']);
        $this->actingAs($bodega)->get(route('reciclaje.solventes.index'))->assertOk();
        $this->actingAs($bodega)->get(route('reciclaje.boletas.index'))->assertForbidden();
        $html = $this->actingAs($bodega)->get(route('reciclaje.inicio'))->assertOk()->getContent();
        $this->assertStringContainsString('Solventes', $html);
        // Borrar es solo del encargado o del administrador.
        Reciclaje::usar($this->rec);
        $s = Solvente::create(['nombre' => 'Thinner', 'tipo' => 'thinner', 'proposito' => 'lavar', 'galones_total' => 55, 'estado' => 'activo']);
        Reciclaje::usar(null);
        $this->actingAs($bodega)->delete(route('reciclaje.solventes.destroy', $s))->assertForbidden();
        $this->actingAs($this->jefe)->delete(route('reciclaje.solventes.destroy', $s))->assertRedirect();

        // El negocio sin el módulo no lo tiene aunque la persona tenga el permiso.
        $this->rec->update(['modulos' => ['rec_boletas']]);
        $bodega->refresh();
        $this->actingAs($bodega)->get(route('reciclaje.solventes.index'))->assertForbidden();

        // El administrador del sistema activa los módulos al negocio desde Negocios.
        $this->actingAs($this->admin)->put(route('admin.cybers.update', $this->rec), [
            'tipo_negocio' => 'reciclaje', 'naturaleza' => 'juridica', 'pais' => 'CR', 'perfil_uso' => 'reciclaje', 'codigo' => 'REI', 'nombre' => 'Reciclaje de Envases Industriales',
            'color_primario' => '#0B3C74', 'color_secundario' => '#C9971F', 'activo' => 1, 'modulos_reciclaje' => ['rec_boletas', 'rec_despachos', 'rec_cargas'],
        ])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame(['notas', 'pdf', 'nasa', 'rec_boletas', 'rec_despachos', 'rec_cargas'], $this->rec->fresh()->modulos);
        $this->actingAs($this->admin)->get(route('reciclaje.cargas.index'))->assertOk();
    }

    public function test_importa_los_datos_de_rei_desde_el_respaldo_sql(): void
    {
        $archivo = base_path('tests/Fixtures/rei_respaldo.sql');
        $this->artisan('reciclaje:importar', ['negocio' => 'REI', 'respaldo' => $archivo, '--usuarios' => true])->assertSuccessful();

        Reciclaje::usar($this->rec);
        $despacho = Despacho::with('ordenTrabajo')->firstOrFail();
        $this->assertSame('OT-2026-08-15001', $despacho->ordenTrabajo->numero);
        $this->assertSame('Cliente 2', Cliente::find($despacho->cliente_id)->nombre);
        $boleta = Boleta::firstOrFail();
        $this->assertSame('Recolector Norte', Proveedor::find($boleta->nombre_referencia_id)->nombre);
        $this->assertSame("línea1\nlínea2 'citada'", $boleta->observaciones);
        $this->assertSame('Frase "con comillas" y \\ barra', \App\Models\Reciclaje\PerfilNegocio::actual()->frase_pdf);
        Reciclaje::usar(null);

        // Los usuarios de REI entran con su misma contraseña; el administrador de REI ya era el encargado (BERNY existe).
        $ana = User::where('usuario', 'ANA')->firstOrFail();
        $this->assertSame($this->rec->id, (int) $ana->cyber_id);
        $this->assertSame(['rec_boletas', 'rec_despachos'], $ana->permisos);
        $this->assertTrue(\Illuminate\Support\Facades\Hash::check('ClaveREI123', $ana->password));
        $this->actingAs($ana->fresh())->get(route('reciclaje.boletas.show', $boleta))->assertOk()->assertSee('0457');
        $this->actingAs($ana->fresh())->get(route('reciclaje.cargas.index'))->assertForbidden();

        // Una sola vez: no duplica.
        $this->artisan('reciclaje:importar', ['negocio' => 'REI', 'respaldo' => $archivo])->assertFailed();
    }
}
