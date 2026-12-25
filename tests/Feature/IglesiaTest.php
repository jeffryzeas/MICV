<?php

namespace Tests\Feature;

use App\Models\Cliente;
use App\Models\Cyber;
use App\Models\Iglesia\Acta;
use App\Models\Iglesia\Afiche;
use App\Models\Iglesia\Asistencia;
use App\Models\Iglesia\Campo;
use App\Models\Iglesia\Cargo;
use App\Models\Iglesia\Ceremonia;
use App\Models\Iglesia\Clase;
use App\Models\Iglesia\Directiva;
use App\Models\Iglesia\Documento;
use App\Models\Iglesia\Miembro;
use App\Models\Iglesia\Movimiento;
use App\Models\Iglesia\Nino;
use App\Models\User;
use App\Support\Iglesia;
use App\Support\Negocios;
use App\Support\Permisos;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

class IglesiaTest extends TestCase
{
    use RefreshDatabase;

    private Cyber $igl;

    private User $pastor;

    private int $n = 0;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware([\App\Http\Middleware\CorreoVerificado::class, \App\Http\Middleware\AceptaTerminos::class]);
        $this->igl = $this->iglesia('MONTE', 'Iglesia Monte Sion');
        $this->pastor = $this->usuario($this->igl);
    }

    protected function tearDown(): void
    {
        Iglesia::usar(null);
        parent::tearDown();
    }

    private function iglesia(string $cod, string $nombre): Cyber
    {
        return Cyber::create(['codigo' => $cod, 'nombre' => $nombre, 'tipo_negocio' => 'iglesia', 'pais' => 'NI', 'perfil_uso' => 'iglesia', 'activo' => true,
            'modulos' => array_merge(Negocios::modulos('iglesia'), array_keys(Iglesia::MODULOS))]);
    }

    private function usuario(Cyber $c, array $x = []): User
    {
        $this->n++;

        return User::forceCreate($x + ['name' => 'Usuario '.$this->n, 'usuario' => 'IGL'.$this->n, 'email' => "igl{$this->n}@x.test", 'password' => 'Prueba12345678', 'rol' => 'cyber', 'cyber_id' => $c->id, 'activo' => true, 'email_verified_at' => now()]);
    }

    private function ficha(array $x = []): array
    {
        return $x + ['primer_nombre' => 'María', 'primer_apellido' => 'López', 'sexo' => 'F', 'pais' => 'NI', 'tipo_documento' => 'cedula', 'numero_documento' => '', 'estado' => 'catecumeno', 'fecha_ingreso' => '2024-01-10'];
    }

    private function miembro(array $x = [], ?User $u = null): Miembro
    {
        $this->actingAs($u ?? $this->pastor)->post(route('iglesia.miembros.store'), $this->ficha($x))->assertSessionHasNoErrors()->assertRedirect();
        $this->nuevaPeticion();

        return Miembro::withoutGlobalScopes()->latest('id')->first();
    }

    /** Entre peticiones de prueba se olvida la iglesia calculada (en el sitio cada petición empieza de cero). */
    private function nuevaPeticion(): void
    {
        request()->attributes->remove('iglesia.negocio');
        request()->attributes->remove('iglesia.perfil');
    }

    public function test_miembro_pasa_a_mi_cv_y_su_historial_cambia_el_estado(): void
    {
        $m = $this->miembro(['numero_documento' => '001-150890-0001P', 'en_micv' => 1]);
        if (!$m->cliente_id) {
            $this->fail('No se creó la ficha en Mi CV: '.json_encode($m->toArray()));
        }
        $this->assertSame('1990-08-15', $m->fecha_nacimiento->toDateString());
        $c = Cliente::find($m->cliente_id);
        $this->assertSame('María', $c->primer_nombre);
        $this->assertTrue($c->cybers()->whereKey($this->igl->id)->exists());

        $hecho = fn ($t) => $this->actingAs($this->pastor)->post(route('iglesia.miembros.hecho', $m->id), ['tipo' => $t, 'fecha' => now()->toDateString(), 'detalle' => 'x'])->assertSessionHasNoErrors();
        $hecho('bautismo');
        $this->assertSame('activo', $m->refresh()->estado);
        $hecho('descarrio');
        $this->assertSame('pasivo', $m->refresh()->estado);
        $hecho('reconciliacion');
        $this->assertSame('activo', $m->refresh()->estado);
        $hecho('espiritu_santo');
        $this->assertTrue($m->refresh()->espiritu_santo);
        $this->assertNotNull($m->bautizado_en);

        // Quitar el último cambio de estado lo devuelve al anterior.
        $hecho('descarrio');
        $h = $m->historial()->reorder('id', 'desc')->first();
        $this->actingAs($this->pastor)->delete(route('iglesia.miembros.hecho.borrar', [$m->id, $h->id]));
        $this->assertSame('activo', $m->refresh()->estado);
    }

    public function test_no_pisa_los_datos_de_quien_ya_estaba_en_mi_cv_ni_pasa_a_menores(): void
    {
        $c = Cliente::create(['tipo_documento' => 'cedula', 'numero_documento' => '0011508900001P', 'pais' => 'NI', 'primer_nombre' => 'Mariela', 'primer_apellido' => 'Lopez', 'telefono' => '88880000', 'activo' => true]);
        $m = $this->miembro(['numero_documento' => '001-150890-0001P', 'telefono' => '77771111', 'direccion' => 'Barrio Nuevo', 'en_micv' => 1]);
        $this->assertSame($c->id, $m->cliente_id);
        $this->assertSame('Mariela', $c->refresh()->primer_nombre);
        $this->assertSame('88880000', $c->telefono);
        $this->assertSame('Barrio Nuevo', $c->direccion);

        $antes = Cliente::count();
        $joven = $this->miembro(['primer_nombre' => 'Luis', 'sexo' => 'M', 'fecha_nacimiento' => now()->subYears(12)->toDateString(), 'en_micv' => 1]);
        $this->assertNull($joven->cliente_id);
        $this->assertSame($antes, Cliente::count());
    }

    public function test_documento_invalido_o_repetido_no_entra(): void
    {
        $this->actingAs($this->pastor)->post(route('iglesia.miembros.store'), $this->ficha(['numero_documento' => '001-999990-0001P']))->assertSessionHasErrors('numero_documento');
        $this->miembro(['numero_documento' => '001-150890-0001P']);
        $this->actingAs($this->pastor)->post(route('iglesia.miembros.store'), $this->ficha(['numero_documento' => '001-150890-0001P', 'primer_nombre' => 'Otra']))->assertSessionHasErrors('numero_documento');
    }

    public function test_una_iglesia_no_ve_ni_toca_a_otra(): void
    {
        $m = $this->miembro();
        $otra = $this->iglesia('BETEL', 'Iglesia Betel');
        $ajeno = $this->usuario($otra);
        $this->actingAs($ajeno)->get(route('iglesia.miembros.show', $m->id))->assertNotFound();
        $this->actingAs($ajeno)->put(route('iglesia.miembros.update', $m->id), $this->ficha(['primer_nombre' => 'Hack']))->assertNotFound();
        $this->actingAs($ajeno)->get(route('iglesia.miembros.index'))->assertOk()->assertDontSee('María');
        $this->actingAs($ajeno)->post(route('iglesia.finanzas.store'), ['tipo' => 'diezmo', 'monto' => 10, 'moneda' => 'NIO', 'fecha' => now()->toDateString(), 'metodo' => 'efectivo', 'miembro_id' => $m->id])->assertSessionHasErrors('miembro_id');
        $this->assertSame('María', $m->refresh()->primer_nombre);
        // Un cyber normal no entra a los módulos de iglesia.
        $cy = Cyber::create(['codigo' => 'CYB', 'nombre' => 'Cyber', 'pais' => 'NI', 'perfil_uso' => 'integral', 'modulos' => null, 'activo' => true]);
        $this->actingAs($this->usuario($cy))->get(route('iglesia.inicio'))->assertForbidden();
    }

    public function test_usuario_de_campo_solo_ve_su_campo(): void
    {
        $madre = $this->miembro(['primer_nombre' => 'Central']);
        $this->actingAs($this->pastor)->post(route('iglesia.campos.store'), ['nombre' => 'El Rosario', 'obrero_id' => $madre->id])->assertSessionHasNoErrors();
        $campo = Campo::withoutGlobalScopes()->first();
        $this->assertSame('Obrera', Cargo::withoutGlobalScopes()->first()->cargo);
        $this->actingAs($this->pastor)->post(route('iglesia.campos.usuario', $campo->id), ['name' => 'Obrero Pérez', 'usuario' => 'obrero1', 'email' => 'obrero@x.test', 'password' => 'Prueba12345678', 'password_confirmation' => 'Prueba12345678', 'perfil' => 'obrero'])->assertSessionHasNoErrors();
        $obrero = User::where('usuario', 'OBRERO1')->first();
        $this->assertSame($campo->id, (int) $obrero->iglesia_campo_id);
        $this->assertSame($this->pastor->id, (int) $obrero->encargado_id);
        $obrero->forceFill(['email_verified_at' => now()])->save();

        $this->actingAs($obrero)->get(route('iglesia.miembros.show', $madre->id))->assertNotFound();
        $this->actingAs($obrero)->get(route('iglesia.campos.index'))->assertForbidden();
        $this->actingAs($obrero)->get(route('iglesia.perfil'))->assertForbidden();
        // Aunque mande otro campo, lo suyo queda en el suyo.
        $suyo = $this->miembro(['primer_nombre' => 'Rural', 'campo_id' => ''], $obrero);
        $this->assertSame($campo->id, (int) $suyo->campo_id);
        $this->actingAs($obrero)->get(route('iglesia.miembros.index'))->assertOk()->assertSee('Rural')->assertDontSee('Central');
        $this->actingAs($obrero)->delete(route('iglesia.miembros.destroy', $suyo->id))->assertForbidden();
        $this->actingAs($this->pastor)->get(route('iglesia.miembros.index'))->assertOk()->assertSee('Rural')->assertSee('Central');
        // Al quitarlo del campo su cuenta no queda abierta a toda la iglesia.
        $this->actingAs($this->pastor)->delete(route('iglesia.campos.usuario.quitar', [$campo->id, $obrero->id]));
        $this->assertFalse($obrero->refresh()->activo);
    }

    public function test_maestro_solo_ve_a_los_ninos_de_sus_clases(): void
    {
        $maestro = $this->usuario($this->igl, ['encargado_id' => $this->pastor->id, 'permisos' => Permisos::perfil('maestro')]);
        $this->actingAs($this->pastor);
        foreach ([['Corderitos', $maestro->id], ['Exploradores', null]] as [$nom, $id]) {
            $this->post(route('iglesia.clases.store'), ['nombre' => $nom, 'maestro_user_id' => $id])->assertSessionHasNoErrors();
        }
        [$suya, $otra] = Clase::withoutGlobalScopes()->orderBy('id')->get()->all();
        $nino = fn ($nom, $clase, $x = []) => $x + ['nombres' => $nom, 'apellidos' => 'Ruiz', 'sexo' => 'M', 'fecha_nacimiento' => now()->subYears(7)->toDateString(), 'responsable' => 'Ana', 'clase_id' => $clase->id];
        $this->post(route('iglesia.ninos.store'), $nino('Samuel', $suya, ['salud' => 'Alergia al maní']))->assertSessionHasNoErrors();
        $this->post(route('iglesia.ninos.store'), $nino('Daniel', $otra))->assertSessionHasNoErrors();
        $this->get(route('iglesia.inicio')); // consume el aviso «Ficha de Daniel guardada»
        [$a, $b] = Nino::withoutGlobalScopes()->orderBy('id')->get()->all();
        $this->assertStringNotContainsString('maní', (string) \DB::table('igl_ninos')->value('salud'));

        $this->actingAs($maestro)->get(route('iglesia.ninos.index'))->assertOk()->assertSee('Samuel')->assertDontSee('Daniel');
        $this->actingAs($maestro)->get(route('iglesia.ninos.show', $a->id))->assertOk();
        $this->actingAs($maestro)->get(route('iglesia.ninos.show', $b->id))->assertNotFound();
        $this->actingAs($maestro)->post(route('iglesia.clases.asistencia.guardar', $otra->id), ['fecha' => now()->toDateString()])->assertNotFound();
        $this->actingAs($maestro)->get(route('iglesia.miembros.index'))->assertForbidden();
        for ($i = 0; $i < 2; $i++) { // guardar dos veces la misma lista no duplica
            $this->actingAs($maestro)->post(route('iglesia.clases.asistencia.guardar', $suya->id), ['fecha' => now()->toDateString(), 'a' => [$a->id => ['biblia'], $b->id => ['presente']]])->assertSessionHasNoErrors();
        }
        $this->assertSame(1, Asistencia::withoutGlobalScopes()->count());
        $this->assertTrue(Asistencia::withoutGlobalScopes()->first()->presente);
        $this->actingAs($maestro)->post(route('iglesia.ninos.seguimiento', $a->id), ['tipo' => 'visita', 'fecha' => now()->toDateString(), 'detalle' => 'Se visitó a la familia'])->assertSessionHasNoErrors();
        $this->actingAs($maestro)->get(route('iglesia.ninos.show', $a->id))->assertSee('Se visitó a la familia');
    }

    public function test_finanzas_no_mezclan_monedas_y_lo_anulado_no_suma(): void
    {
        $m = $this->miembro();
        $da = fn ($t, $n, $mon = 'NIO', $x = []) => $this->actingAs($this->pastor)->post(route('iglesia.finanzas.store'), $x + ['tipo' => $t, 'monto' => $n, 'moneda' => $mon, 'fecha' => now()->toDateString(), 'metodo' => 'efectivo'])->assertSessionHasNoErrors();
        $da('diezmo', 500, 'NIO', ['miembro_id' => $m->id]);
        $da('ofrenda', 250.5);
        $da('donacion', 20, 'USD');
        $da('gasto', 100, 'NIO', ['concepto' => 'Luz']);
        $da('ofrenda', 9999);
        $mal = Movimiento::withoutGlobalScopes()->latest('id')->first();
        $this->actingAs($this->pastor)->post(route('iglesia.finanzas.anular', $mal->id), ['motivo' => 'Error'])->assertSessionHasNoErrors();
        $this->actingAs($this->pastor)->get(route('iglesia.finanzas.index'))->assertOk()->assertSee('C$ 750.50')->assertSee('$ 20.00')->assertSee('C$ 650.50');
        $this->actingAs($this->pastor)->post(route('iglesia.finanzas.store'), ['tipo' => 'gasto', 'monto' => 5, 'moneda' => 'NIO', 'fecha' => now()->toDateString(), 'metodo' => 'efectivo'])->assertSessionHasErrors('concepto');
        $this->assertSame(5, Movimiento::withoutGlobalScopes()->distinct()->count('numero'));
    }

    public function test_bautismo_certificado_y_validacion_publica(): void
    {
        $m = $this->miembro();
        $this->actingAs($this->pastor)->put(route('iglesia.perfil.guardar'), ['nombre' => 'Iglesia Monte Sion', 'pastor_nombre' => 'Rev. Carlos Méndez', 'moneda' => 'NIO'])->assertSessionHasNoErrors();
        $this->actingAs($this->pastor)->post(route('iglesia.ceremonias.store'), ['tipo' => 'bautismo', 'fecha' => '2025-04-20', 'lugar' => 'Río Estelí', 'miembro_id' => $m->id])->assertSessionHasNoErrors();
        $this->assertSame('activo', $m->refresh()->estado);
        $c = Ceremonia::withoutGlobalScopes()->first();
        $txt = $this->actingAs($this->pastor)->postJson(route('iglesia.documentos.texto'), ['tipo' => 'cert_bautismo', 'ceremonia_id' => $c->id])->assertOk()->json('texto');
        $this->assertStringContainsString('sumergida', $txt);
        $this->assertStringContainsString('20 de abril de 2025', $txt);
        $this->actingAs($this->pastor)->post(route('iglesia.documentos.store'), ['tipo' => 'cert_bautismo', 'ceremonia_id' => $c->id, 'fecha' => now()->toDateString(), 'cuerpo' => $txt, 'diseno' => 'clasico', 'firma1' => 'Rev. Carlos Méndez'])->assertSessionHasNoErrors();
        $d = Documento::withoutGlobalScopes()->first();
        $this->assertSame('María López', $d->titular);

        // Cambiar la ficha no cambia lo ya emitido.
        $m->update(['primer_nombre' => 'Otra']);
        auth()->logout();
        $this->nuevaPeticion();
        $this->get(route('iglesia.validar', $d->codigo))->assertOk()->assertSee('Documento válido')->assertSee('María López')->assertSee('Iglesia Monte Sion');
        $this->get(route('iglesia.validar', 'NOEXISTE9999'))->assertNotFound()->assertSee('No encontramos');
        $this->assertSame(1, $d->refresh()->consultas);
        $this->actingAs($this->pastor)->post(route('iglesia.documentos.anular', $d->id), ['motivo' => 'Nombre mal escrito'])->assertSessionHasNoErrors();
        $this->get(route('iglesia.validar', $d->codigo))->assertSee('Documento anulado');
        $this->actingAs($this->pastor)->delete(route('iglesia.ceremonias.destroy', $c->id))->assertSessionHasNoErrors();
    }

    public function test_presentacion_de_nino_protege_su_nombre_y_matrimonio_enlaza_a_los_dos(): void
    {
        $this->actingAs($this->pastor)->post(route('iglesia.ceremonias.store'), ['tipo' => 'presentacion', 'fecha' => '2026-02-01', 'nombre' => 'Mateo José Rivas Soto', 'padre' => 'Luis Rivas', 'madre' => 'Ana Soto'])->assertSessionHasNoErrors();
        $c = Ceremonia::withoutGlobalScopes()->first();
        $this->actingAs($this->pastor)->post(route('iglesia.documentos.store'), ['tipo' => 'cert_presentacion', 'ceremonia_id' => $c->id, 'fecha' => now()->toDateString(), 'cuerpo' => 'Fue presentado.', 'firma1' => 'Pastor'])->assertSessionHasNoErrors();
        $this->get(route('iglesia.validar', Documento::withoutGlobalScopes()->first()->codigo))->assertOk()->assertSee('Mateo S.')->assertDontSee('Rivas');

        $el = $this->miembro(['primer_nombre' => 'Pedro', 'sexo' => 'M', 'fecha_nacimiento' => '1990-01-01']);
        $ella = $this->miembro(['primer_nombre' => 'Ruth', 'fecha_nacimiento' => '1992-01-01']);
        $this->actingAs($this->pastor)->post(route('iglesia.ceremonias.store'), ['tipo' => 'matrimonio', 'fecha' => '2026-03-01', 'miembro_id' => $el->id, 'miembro2_id' => $ella->id])->assertSessionHasNoErrors();
        $this->assertSame('Casado', $el->refresh()->estado_civil);
        $this->assertSame('Casada', $ella->refresh()->estado_civil);
        $this->assertSame($ella->id, (int) $el->conyuge_id);
        $this->assertSame($el->id, (int) $ella->conyuge_id);
        $menor = $this->miembro(['primer_nombre' => 'Joven', 'fecha_nacimiento' => '2010-01-01']);
        $this->actingAs($this->pastor)->post(route('iglesia.ceremonias.store'), ['tipo' => 'matrimonio', 'fecha' => '2026-03-01', 'nombre' => 'X', 'miembro2_id' => $menor->id])->assertSessionHasErrors('fecha');
    }

    public function test_directiva_acta_y_carta_de_traslado(): void
    {
        $m = $this->miembro();
        $this->actingAs($this->pastor)->post(route('iglesia.directivas.store'), ['nombre' => 'Jóvenes 2026', 'tipo' => 'jovenes'])->assertSessionHasNoErrors();
        $d = Directiva::withoutGlobalScopes()->first();
        $this->post(route('iglesia.directivas.agregar', $d->id), ['miembro_id' => $m->id, 'cargo' => 'Presidente'])->assertSessionHasNoErrors();
        $this->get(route('iglesia.directivas.index'))->assertOk()->assertSee('Presidente');
        $this->get(route('iglesia.actas.create', ['directiva' => $d->id]))->assertOk()->assertSee('María López');
        $this->post(route('iglesia.actas.store'), ['titulo' => 'Reunión', 'clase' => 'ordinaria', 'fecha' => now()->toDateString(), 'directiva_id' => $d->id, 'asistentes' => "María\n\nJosé", 'acuerdos' => [['t' => 'Comprar sonido', 'r' => 'José', 'f' => '2027-01-10'], ['t' => '']], 'cerrar' => 1])->assertSessionHasNoErrors();
        $a = Acta::withoutGlobalScopes()->first();
        $this->assertSame(['María', 'José'], $a->asistentes);
        $this->assertCount(1, $a->acuerdos);
        $this->get(route('iglesia.actas.edit', $a->id))->assertForbidden();
        $this->put(route('iglesia.actas.update', $a->id), ['titulo' => 'Cambio'])->assertForbidden();

        $this->post(route('iglesia.documentos.store'), ['tipo' => 'carta_traslado', 'miembro_id' => $m->id, 'fecha' => now()->toDateString(), 'cuerpo' => 'Se traslada.', 'firma1' => 'Pastor', 'destinatario' => 'Iglesia Betel'])->assertSessionHasNoErrors();
        $this->assertSame('trasladado', $m->refresh()->estado);
    }

    public function test_afiche_se_guarda_y_la_foto_debe_ser_imagen(): void
    {
        $this->actingAs($this->pastor);
        foreach (array_keys(\App\Services\Iglesia\Afiches::DISENOS) as $k) {
            $this->post(route('iglesia.afiches.vista'), ['diseno' => $k, 'formato' => 'historia', 'titulo' => 'Cristo <b>viene</b>', 'fecha' => '2027-02-27', 'fecha_fin' => '2027-03-02'])->assertOk()->assertSee('Cristo &lt;b&gt;viene', false)->assertSee('27 feb al 2 mar');
        }
        $this->post(route('iglesia.afiches.store'), ['diseno' => 'fuego', 'formato' => 'cuadrado', 'titulo' => 'Vigilia', 'foto_data' => 'data:image/png;base64,'.base64_encode('no es imagen')])->assertSessionHasErrors('foto_data');
        $foto = 'data:image/jpeg;base64,'.base64_encode(UploadedFile::fake()->image('a.jpg', 60, 60)->getContent());
        $this->post(route('iglesia.afiches.store'), ['diseno' => 'fuego', 'formato' => 'cuadrado', 'titulo' => 'Vigilia', 'foto_data' => $foto])->assertSessionHasNoErrors();
        $this->assertNotNull(Afiche::withoutGlobalScopes()->first()->imagen);
    }

    public function test_todas_las_pantallas_abren(): void
    {
        $m = $this->miembro();
        $this->actingAs($this->pastor);
        $this->get(route('dashboard'))->assertRedirect(route('iglesia.inicio'));
        foreach (['inicio', 'miembros.index', 'miembros.create', 'directivas.index', 'campos.index', 'finanzas.index', 'ceremonias.index', 'ninos.index', 'ninos.create', 'documentos.index', 'actas.index', 'actas.create', 'afiches.index', 'afiches.create', 'cumpleanos', 'reportes', 'perfil'] as $r) {
            $this->get(route('iglesia.'.$r))->assertOk();
        }
        foreach (array_keys(\App\Services\Iglesia\Emisor::TIPOS) as $t) {
            $this->get(route('iglesia.documentos.create', ['tipo' => $t]))->assertOk();
        }
        foreach (array_keys(Ceremonia::TIPOS) as $t) {
            $this->get(route('iglesia.ceremonias.create', ['tipo' => $t]))->assertOk();
        }
        $this->get(route('iglesia.miembros.show', $m->id))->assertOk()->assertSee('María');
        $this->get(route('iglesia.miembros.edit', $m->id))->assertOk();
        $admin = User::forceCreate(['name' => 'Admin', 'usuario' => 'ADM', 'email' => 'a@x.test', 'password' => 'Prueba12345678', 'rol' => 'admin', 'activo' => true, 'email_verified_at' => now()]);
        $this->actingAs($admin)->get(route('iglesia.inicio'))->assertOk()->assertSee('Iglesia Monte Sion');
    }
}
