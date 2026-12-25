<?php

namespace App\Services\Iglesia;

use App\Models\Iglesia\Afiche;
use App\Services\CvPdf;
use App\Support\Archivos;
use App\Support\Iglesia;
use Illuminate\Support\Carbon;

/** Afiches y publicaciones: 12 diseños en 4 tamaños, con el logo y los datos de la iglesia. */
class Afiches
{
    /** clave => [nombre, para qué, color principal, color de acento, tipografías] */
    public const DISENOS = [
        'amanecer' => ['Amanecer', 'Campañas y cultos especiales', '#B4431F', '#FFD27A', ['anton', 'sans']],
        'carpa' => ['Noche de campaña', 'Campañas al aire libre', '#101B3F', '#FFC24B', ['anton', 'sans']],
        'fuego' => ['Fuego', 'Vigilias y Pentecostés', '#170A06', '#FF7A1A', ['bebas', 'sans']],
        'aguas' => ['Aguas', 'Bautismos', '#0B5C7A', '#BDEBF2', ['playfair', 'sans']],
        'aniversario' => ['Aniversario', 'Aniversarios y dedicaciones', '#4A1420', '#C9A24B', ['titulo', 'serif']],
        'joven' => ['Generación', 'Jóvenes y adolescentes', '#4B1FB8', '#D8FF3E', ['anton', 'sans']],
        'damas' => ['Jardín', 'Damas y Día de la Madre', '#7A2E46', '#E6A9B0', ['firma', 'playfair', 'sans']],
        'ninos' => ['Arca', 'Niños y escuela bíblica', '#1668B8', '#FFCB2E', ['mano', 'sans']],
        'foto' => ['Foto completa', 'Con una foto de fondo', '#111827', '#FFFFFF', ['oswald', 'sans']],
        'invitado' => ['Predicador invitado', 'Con la foto del invitado', '#12372A', '#F2C14E', ['oswald', 'sans']],
        'letras' => ['Solo letras', 'Conferencias y talleres', '#D62A1E', '#111111', ['sans']],
        'cosecha' => ['Cosecha', 'Acción de gracias y primicias', '#6B4A12', '#F1C75B', ['playfair', 'sans']],
    ];

    /** clave => [nombre, ancho, alto, ancho mm, alto mm] */
    public const FORMATOS = [
        'cuadrado' => ['Publicación cuadrada', 1080, 1080, 210, 210],
        'historia' => ['Historia / estado de WhatsApp', 1080, 1920, 108, 192],
        'carta' => ['Afiche para imprimir (carta)', 1275, 1650, 215.9, 279.4],
        'horizontal' => ['Horizontal (portada y pantalla)', 1920, 1080, 338.67, 190.5],
    ];

    public const CAMPOS = ['antetitulo' => 60, 'titulo' => 90, 'subtitulo' => 140, 'predicador' => 120, 'invitados' => 200, 'fecha' => 10, 'fecha_fin' => 10, 'hora' => 40, 'lugar' => 160, 'versiculo' => 220, 'contacto' => 100, 'nota' => 80, 'color' => 7, 'color2' => 7];

    /** «viernes 5», «5 al 8», «28 feb al 2 mar»… */
    private static function fecha(array $d): ?array
    {
        if (blank($d['fecha'] ?? null)) {
            return null;
        }
        $a = Carbon::parse($d['fecha'])->locale('es');
        $b = filled($d['fecha_fin'] ?? null) ? Carbon::parse($d['fecha_fin'])->locale('es') : null;
        if (!$b || $b->isSameDay($a) || $b->lt($a)) {
            return ['dia' => $a->format('j'), 'mes' => $a->translatedFormat('F'), 'sem' => $a->translatedFormat('l')];
        }

        return $a->isSameMonth($b) ? ['dia' => $a->format('j').' al '.$b->format('j'), 'mes' => $a->translatedFormat('F'), 'sem' => $a->translatedFormat('l').' a '.$b->translatedFormat('l')]
            : ['dia' => $a->format('j').' '.rtrim($a->translatedFormat('M'), '.').' al '.$b->format('j').' '.rtrim($b->translatedFormat('M'), '.'), 'mes' => '', 'sem' => $a->translatedFormat('l').' a '.$b->translatedFormat('l')];
    }

    public function html(string $diseno, string $formato, array $d, ?string $foto): string
    {
        [, , $a, $b, $f] = self::DISENOS[$diseno];
        [, $w, $h, $mw, $mh] = self::FORMATOS[$formato];
        $p = Iglesia::perfil();

        return view('iglesia.afiches.render', [
            'dis' => $diseno, 'for' => $formato, 'w' => $w, 'h' => $h, 'mw' => $mw, 'mh' => $mh, 'd' => $d + array_fill_keys(array_keys(self::CAMPOS), null), 'cuando' => self::fecha($d), 'foto' => $foto,
            'a' => Hoja::hex($d['color'] ?? null, $a), 'b' => Hoja::hex($d['color2'] ?? null, $b), 'fuentes' => Hoja::fuentes(...$f), 'p' => $p, 'logo' => $p->logoData(),
        ])->render();
    }

    /** Foto del afiche, guardada en la carpeta de la iglesia. */
    public function foto(?Afiche $x): ?string
    {
        return $x ? Archivos::dataUri($x->imagen) : null;
    }

    public function png(string $html, string $formato): string
    {
        [, $w, $h] = self::FORMATOS[$formato];

        return CvPdf::png($html, '#p', $formato === 'carta' ? 2 : 1, $w, $h);
    }

    public function pdf(string $html, string $formato): string
    {
        [, , , $mw, $mh] = self::FORMATOS[$formato];

        return CvPdf::pdfTamano($html, $mw, $mh);
    }
}
