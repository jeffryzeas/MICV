<?php

namespace Tests\Feature;

use App\Models\Tarjeta;
use App\Services\TarjetaRender;
use App\Support\TarjetaDisenos;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TarjetaDisenosTest extends TestCase
{
    use RefreshDatabase;

    public function test_los_40_disenos_se_arman_con_todos_los_datos(): void
    {
        $this->assertCount(40, TarjetaDisenos::CATALOGO);
        $this->assertCount(10, TarjetaDisenos::NUEVOS);
        foreach (TarjetaDisenos::CATALOGO as $k => [$nombre, , $layout, , $iconos]) {
            $this->assertArrayHasKey($layout, TarjetaDisenos::LAYOUTS, $k);
            $this->assertFileExists(public_path("images/tarjetas/$k.webp"));
            foreach ($iconos as $i) {
                $this->assertNotSame('', TarjetaDisenos::icono($i), "$k: falta el ícono $i");
            }
            foreach (['whatsapp', 'ninguno'] as $qr) {
                $html = TarjetaRender::html(new Tarjeta(['diseno' => $k, 'imagen' => 'ninguna', 'qr' => $qr, 'datos' => ['nombre' => 'Ana <b>Mora</b>', 'cargo' => 'Oficio', 'telefono' => '+506 8888 0000', 'correo' => 'ana@ejemplo.com']]), 'png');
                $this->assertStringContainsString('Ana &lt;b&gt;Mora', $html, $k);
                $this->assertStringContainsString('ana@ejemplo.com', $html, $k);
                $this->assertSame($qr === 'whatsapp' ? 1 : 0, substr_count($html, 'class="qrbox"'), $k);
            }
        }
    }

    public function test_sugiere_segun_el_oficio(): void
    {
        foreach (['Electricista' => 'electricista', 'Barbero' => 'barberia', 'Psicóloga' => 'bienestar', 'Entrenador personal' => 'entrenador', 'Salonero' => 'cafeteria', 'Contadora' => 'contabilidad', 'Astronauta' => 'corporativo'] as $oficio => $k) {
            $this->assertSame($k, TarjetaDisenos::sugerido($oficio), $oficio);
        }
    }
}
