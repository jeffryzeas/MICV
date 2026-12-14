<?php

namespace Tests\Feature;

use App\Http\Middleware\AceptaTerminos;
use App\Http\Middleware\CorreoVerificado;
use App\Models\Cliente;
use App\Models\Cyber;
use App\Models\CvImportacion;
use App\Models\User;
use App\Services\ImportarCv\Analizador;
use App\Services\ImportarCv\Lector;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;
use Tests\TestCase;

class ImportarCvTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware([CorreoVerificado::class, AceptaTerminos::class]);
        $this->admin = $this->usuario('admin');
    }

    private function usuario(string $rol, ?Cyber $cy = null, ?array $permisos = null): User
    {
        $s = Str::random(8);

        return User::create(['usuario' => $s, 'email' => $s.'@example.test', 'name' => 'Prueba', 'password' => 'Prueba12345678', 'rol' => $rol, 'cyber_id' => $cy?->id, 'activo' => true, 'permisos' => $permisos]);
    }

    /** El lector devuelve este texto, como si viniera del PDF. */
    private function leeraTexto(string $texto, ?string $foto = null): void
    {
        $this->app->instance(Lector::class, new class($texto, $foto) extends Lector {
            public function __construct(private string $t, private ?string $f)
            {
            }

            public function leer(string $ruta, string $extension): array
            {
                return ['texto' => $this->t, 'metodo' => 'texto', 'foto' => $this->f, 'paginas' => 1];
            }
        });
    }

    private const CV_NI = <<<'TXT'
MARÍA JOSÉ LÓPEZ MARTÍNEZ
Técnico en Contabilidad
DATOS PERSONALES
Cédula: 001-150390-0012T
Estado civil: Soltera
Dirección: Barrio Altagracia, Managua
Teléfono: +505 8765-4321
Correo: maria.lopez90@gmail.com
PERFIL PROFESIONAL
Profesional responsable y organizada con experiencia en registros contables y atención al cliente.
FORMACIÓN ACADÉMICA
Licenciatura en Contaduría Pública y Finanzas
Universidad Nacional Autónoma de Nicaragua (UNAN-Managua)
2009 - 2014
EXPERIENCIA LABORAL
Auxiliar Contable
Distribuidora La Fe S.A.
Enero 2016 – Actualidad
• Registro de facturas y comprobantes.
Cajera
Supermercado La Colonia
Marzo 2014 – Diciembre 2015
IDIOMAS
Español: Nativo
Inglés: Intermedio
HABILIDADES
Microsoft Office, Trabajo en equipo, Puntualidad
REFERENCIAS PERSONALES
Lic. Juan Carlos Pérez
Contador General – Distribuidora La Fe
Tel. 8888-1234
TXT;

    public function test_analiza_un_cv_comun(): void
    {
        $r = (new Analizador())->analizar(self::CV_NI, 'cv.pdf');
        $d = $r['datos'];
        $this->assertSame(['María', 'José', 'López', 'Martínez'], [$d['primer_nombre'], $d['segundo_nombre'], $d['primer_apellido'], $d['segundo_apellido']]);
        $this->assertSame(['NI', 'cedula', '0011503900012T'], [$d['pais'], $d['tipo_documento'], $d['numero_documento']]);
        $this->assertSame('Técnico en Contabilidad', $d['profesion']);
        $this->assertSame('8765 4321', $d['telefono']);
        $this->assertSame('+505', $d['telefono_codigo_pais']);
        $this->assertSame('maria.lopez90@gmail.com', $d['correo']);
        $this->assertSame('Soltera', $d['estado_civil']);
        $this->assertSame('F', $d['sexo']);
        $this->assertSame('Nicaragüense', $d['nacionalidad']);
        $this->assertSame('universidad', $d['estudios'][0]['nivel']);
        $this->assertSame(2014, $d['estudios'][0]['anio']);
        $this->assertSame(['Auxiliar Contable', 'Distribuidora La Fe S.A.', '2016-01-01'], [$d['experiencias'][0]['cargo'], $d['experiencias'][0]['empresa'], $d['experiencias'][0]['fecha_inicio']]);
        $this->assertArrayNotHasKey('fecha_fin', $d['experiencias'][0]); // «Actualidad»
        $this->assertSame('2015-12-01', $d['experiencias'][1]['fecha_fin']);
        $this->assertSame([['idioma' => 'Español', 'nivel' => 'nativo'], ['idioma' => 'Inglés', 'nivel' => 'intermedio']], $d['idiomas']);
        $this->assertSame(['Microsoft Office', 'Trabajo en equipo', 'Puntualidad'], $d['habilidades']);
        $this->assertSame(['Lic.', 'Juan Carlos Pérez', '8888 1234'], [$d['referencias'][0]['tratamiento'], $d['referencias'][0]['nombre'], $d['referencias'][0]['telefono']]);
    }

    public function test_formatos_dificiles_de_otros_disenos(): void
    {
        $texto = <<<'TXT'
CARLOS ANDRÉS
MORA JIMÉNEZ
SOBRE MÍ
C O N TA C T O
+506 8812-3456
carlos.mora (2 gmail.com
D AT O S
CÉDULA | N AC I M I E N TO
3-0456-0789 | 12/05/1992 · 34 años
E STA D O C IVI L
Casado(a)
Técnico con 8 años de experiencia en mantenimiento preventivo y correctivo de vehículos livianos.
EXPERIENCIA | Jefe de Taller | 2019 - Presente
Autos Cartago S.A.
REFERENCIAS | Ing. Pablo Solano | Sra. Ana Brenes
Tel. 8899-0011
Tel. 7012-3344
TXT;
        $d = (new Analizador())->analizar($texto)['datos'];
        $this->assertSame('Carlos', $d['primer_nombre']);
        $this->assertSame('Jiménez', $d['segundo_apellido']);
        $this->assertSame(['CR', 'cedula_cr', '304560789'], [$d['pais'], $d['tipo_documento'], $d['numero_documento']]);
        $this->assertSame('1992-05-12', $d['fecha_nacimiento']);
        $this->assertSame('Casado(a)', $d['estado_civil']);
        $this->assertSame('carlos.mora@gmail.com', $d['correo']);
        $this->assertSame('8812 3456', $d['telefono']); // los teléfonos de las referencias no son de la persona
        $this->assertStringStartsWith('Técnico con 8 años', $d['perfil_profesional']);
        $this->assertSame(['Jefe de Taller', 'Autos Cartago S.A.', '2019-01-01'], [$d['experiencias'][0]['cargo'], $d['experiencias'][0]['empresa'], $d['experiencias'][0]['fecha_inicio']]);
        $this->assertSame(['Pablo Solano', '8899 0011'], [$d['referencias'][0]['nombre'], $d['referencias'][0]['telefono']]);
        $this->assertSame(['Ana Brenes', '7012 3344'], [$d['referencias'][1]['nombre'], $d['referencias'][1]['telefono']]);
    }

    public function test_cv_completo_se_registra_solo(): void
    {
        $this->leeraTexto(self::CV_NI);
        $j = $this->actingAs($this->admin)->post(route('clientes.importar.procesar'), ['archivo' => UploadedFile::fake()->create('cv.pdf', 30, 'application/pdf')], ['Accept' => 'application/json'])
            ->assertOk()->assertJsonPath('estado', 'creado')->json();
        $c = Cliente::firstOrFail();
        $this->assertSame('0011503900012T', $c->numero_documento);
        $this->assertSame('1990-03-15', $c->fecha_nacimiento->format('Y-m-d')); // sale de la cédula
        $this->assertSame('Managua', $c->municipio_nacimiento);
        $this->assertCount(2, $c->experiencias);
        $this->assertCount(1, $c->referencias);
        $this->assertSame(route('clientes.show', $c), $j['url']);
        $this->assertSame('creado', CvImportacion::first()->estado);
    }

    public function test_si_falta_algo_queda_por_revisar_y_se_completa_con_el_formulario_lleno(): void
    {
        $this->leeraTexto(str_replace('Cédula: 001-150390-0012T', '', self::CV_NI));
        $j = $this->actingAs($this->admin)->post(route('clientes.importar.procesar'), ['archivo' => UploadedFile::fake()->create('cv.pdf', 30, 'application/pdf')], ['Accept' => 'application/json'])
            ->assertOk()->assertJsonPath('estado', 'revisar')->json();
        $this->assertSame(0, Cliente::count());
        $i = CvImportacion::firstOrFail();
        $this->assertNotEmpty($i->faltan);
        $this->assertSame('María', $i->datos['primer_nombre']);
        $this->assertStringNotContainsString('María', (string) \DB::table('cv_importaciones')->value('datos')); // cifrado

        $this->actingAs($this->admin)->get(route('clientes.importar'))->assertOk()->assertSee('Por revisar (1)')->assertSee('María José López Martínez');
        $this->actingAs($this->admin)->get($j['url'])->assertRedirect(route('clientes.create', ['importacion' => $i->id]));
        $this->actingAs($this->admin)->get(route('clientes.create', ['importacion' => $i->id]))->assertOk()
            ->assertSee('CV importado')->assertSee('value="Distribuidora La Fe S.A."', false)->assertSee('name="importacion_id" value="'.$i->id.'"', false);

        $datos = $i->datos + ['nacionalidad' => 'Nicaragüense', 'numero_documento' => '001-150390-0012T', 'tipo_documento' => 'cedula', 'pais' => 'NI', 'importacion_id' => $i->id];
        $this->actingAs($this->admin)->post(route("clientes.store"), $datos)->assertSessionHasNoErrors()->assertRedirect();
        $c = Cliente::firstOrFail();
        $this->assertSame('López', $c->primer_apellido);
        $i->refresh();
        $this->assertSame('creado', $i->estado);
        $this->assertNotNull($i->atendida_en);
        $this->assertNull($i->datos);
        $this->assertSame($c->id, $i->cliente_id);
    }

    public function test_si_ya_existe_no_se_toca(): void
    {
        $this->leeraTexto(self::CV_NI);
        $this->actingAs($this->admin)->post(route('clientes.importar.procesar'), ['archivo' => UploadedFile::fake()->create('cv.pdf', 30, 'application/pdf')], ['Accept' => 'application/json']);
        Cliente::first()->update(['telefono' => '5555 0000']);
        $this->actingAs($this->admin)->post(route('clientes.importar.procesar'), ['archivo' => UploadedFile::fake()->create('cv.pdf', 30, 'application/pdf')], ['Accept' => 'application/json'])
            ->assertOk()->assertJsonPath('estado', 'existia');
        $this->assertSame(1, Cliente::count());
        $this->assertSame('5555 0000', Cliente::first()->telefono);
    }

    public function test_permisos_y_tipos_de_archivo(): void
    {
        $cy = Cyber::create(['codigo' => Str::upper(Str::random(8)), 'nombre' => 'Negocio', 'activo' => true]);
        $sinPermiso = $this->usuario('cyber', $cy, ['clientes.ver']);
        $cliente = $this->usuario('cliente');
        $this->actingAs($sinPermiso)->get(route('clientes.importar'))->assertForbidden();
        $this->actingAs($cliente)->get(route('clientes.importar'))->assertForbidden();
        $this->actingAs($this->admin)->get(route('clientes.importar'))->assertOk()->assertSee('Arrastre aquí los CV');
        $this->actingAs($this->admin)->post(route('clientes.importar.procesar'), ['archivo' => UploadedFile::fake()->create('cv.docx', 10, 'application/vnd.openxmlformats-officedocument.wordprocessingml.document')], ['Accept' => 'application/json'])
            ->assertStatus(422);

        // Lo de otro negocio no se ve.
        $otro = CvImportacion::create(['user_id' => $this->admin->id, 'archivo' => 'x.pdf', 'estado' => 'revisar', 'datos' => ['primer_nombre' => 'X']]);
        $encargado = $this->usuario('cyber', $cy, ['clientes.ver', 'clientes.editar']);
        $this->actingAs($encargado)->get(route('clientes.importar.completar', $otro->id))->assertNotFound();
    }

    public function test_lee_archivos_reales_pdf_columnas_e_imagen(): void
    {
        if (Lector::faltantes()) {
            $this->markTestSkipped('Faltan poppler-utils o tesseract.');
        }
        $leer = fn ($f) => (new Analizador())->analizar((new Lector())->leer(base_path('tests/Fixtures/cv/'.$f), pathinfo($f, PATHINFO_EXTENSION))['texto'])['datos'];

        $d = $leer('cv-word.pdf');
        $this->assertSame('0011503900012T', $d['numero_documento']);
        $this->assertCount(2, $d['referencias']);

        // Canva a dos columnas con foto.
        $r = (new Lector())->leer(base_path('tests/Fixtures/cv/cv-canva.pdf'), 'pdf');
        $this->assertNotNull($r['foto']);
        @unlink($r['foto']);
        $d = $leer('cv-canva.pdf');
        $this->assertSame(['Carlos', 'Jiménez', '304560789'], [$d['primer_nombre'], $d['segundo_apellido'], $d['numero_documento']]);
        $this->assertStringStartsWith('Técnico con 8 años', $d['perfil_profesional']);

        // CV hecho con el sistema (diseño lateral).
        $d = $leer('cv-sistema-lateral.pdf');
        $this->assertSame('1996-04-18', $d['fecha_nacimiento']);
        $this->assertCount(2, $d['experiencias']);
        $this->assertCount(3, $d['estudios']);

        // Imagen PNG con barra lateral oscura (OCR por columnas).
        $d = $leer('cv-imagen.png');
        $this->assertSame('carlos.mora@outlook.com', $d['correo']);
        $this->assertSame('Jefe de Taller', $d['experiencias'][0]['cargo']);
    }
}
