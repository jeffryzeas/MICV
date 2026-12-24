<?php

namespace App\Services\Libros;

/**
 * Medidas de Amazon KDP para el libro impreso (pulgadas): tamaños, márgenes según páginas,
 * ancho del lomo y tamaño de la portada completa. Fuente: ayuda de KDP (Set Trim Size, Bleed, and Margins; Cover).
 */
class Kdp
{
    public const SANGRADO = 0.125;
    public const MIN_PAGINAS = 24;

    /** clave => [ancho, alto, etiqueta, máximo de páginas en blanco y negro] */
    public const TAMANOS = [
        '5x8' => [5, 8, '5 × 8 in (12,7 × 20,3 cm)', 828],
        '5.25x8' => [5.25, 8, '5,25 × 8 in (13,3 × 20,3 cm)', 828],
        '5.5x8.5' => [5.5, 8.5, '5,5 × 8,5 in (14 × 21,6 cm)', 828],
        '6x9' => [6, 9, '6 × 9 in (15,2 × 22,9 cm) · el más común', 828],
        '7x10' => [7, 10, '7 × 10 in (17,8 × 25,4 cm)', 828],
        '8x10' => [8, 10, '8 × 10 in (20,3 × 25,4 cm)', 828],
        '8.5x8.5' => [8.5, 8.5, '8,5 × 8,5 in (21,6 × 21,6 cm) · infantil', 590],
        '8.5x11' => [8.5, 11, '8,5 × 11 in (21,6 × 27,9 cm) · cuadernos', 590],
    ];

    /** Grosor por página según el papel. */
    public const PAPEL = ['blanco' => 0.002252, 'crema' => 0.0025, 'color' => 0.002347];

    public static function tamano(string $clave): array
    {
        [$w, $h, $etq, $max] = self::TAMANOS[$clave] ?? self::TAMANOS['6x9'];

        return ['ancho' => $w, 'alto' => $h, 'etiqueta' => $etq, 'max' => $max];
    }

    /** Margen interior (medianil) mínimo según el número de páginas. */
    public static function medianil(int $paginas): float
    {
        return match (true) {
            $paginas <= 150 => 0.375,
            $paginas <= 300 => 0.5,
            $paginas <= 500 => 0.625,
            $paginas <= 700 => 0.75,
            default => 0.875,
        };
    }

    /**
     * Márgenes que usa el sistema: los mínimos de KDP más aire para que se lea cómodo.
     * Devuelve pulgadas: interior, exterior, arriba, abajo.
     */
    public static function margenes(int $paginas, string $tamano = '6x9'): array
    {
        $grande = self::tamano($tamano)['ancho'] >= 7;

        return [
            'interior' => self::medianil($paginas) + ($grande ? 0.375 : 0.25),
            'exterior' => $grande ? 0.75 : 0.6,
            'arriba' => $grande ? 0.85 : 0.75,
            'abajo' => $grande ? 0.9 : 0.8,
        ];
    }

    public static function lomo(int $paginas, string $papel = 'crema'): float
    {
        return round($paginas * (self::PAPEL[$papel] ?? self::PAPEL['crema']), 4);
    }

    /** Texto en el lomo solo con más de 79 páginas (regla de KDP). */
    public static function lomoConTexto(int $paginas): bool
    {
        return $paginas > 79;
    }

    /** Portada completa (contraportada + lomo + portada) con sangrado, en pulgadas. */
    public static function portada(int $paginas, string $tamano = '6x9', string $papel = 'crema'): array
    {
        $t = self::tamano($tamano);
        $lomo = self::lomo($paginas, $papel);

        return [
            'ancho' => round(self::SANGRADO * 2 + $t['ancho'] * 2 + $lomo, 4),
            'alto' => round(self::SANGRADO * 2 + $t['alto'], 4),
            'lomo' => $lomo, 'tapa' => $t['ancho'], 'altoTapa' => $t['alto'], 'sangrado' => self::SANGRADO,
        ];
    }
}
