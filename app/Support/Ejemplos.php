<?php

namespace App\Support;

/**
 * Ejemplos para los formularios según el país del negocio (teléfono, dirección, código de barras,
 * precios típicos de su moneda…), para quien no sabe qué poner.
 */
class Ejemplos
{
    /** [teléfono, dirección, prefijo de código de barras, precio típico, costo típico, ciudad] */
    private const PAISES = [
        'CR' => ['8888 7777', 'San Nicolás, Cartago, 200 m norte de la iglesia', '744', 1500, 950, 'Cartago'],
        'NI' => ['8888 7777', 'Barrio Monseñor Lezcano, de la iglesia 2 c. al lago', '743', 65, 40, 'Managua'],
        'HN' => ['9999 8888', 'Col. Kennedy, bloque 5, casa 12, Tegucigalpa', '742', 45, 30, 'Tegucigalpa'],
        'SV' => ['7777 6666', 'Col. Escalón, calle El Mirador #45, San Salvador', '741', 1.75, 1.10, 'San Salvador'],
        'GT' => ['5555 4444', '6a. avenida 12-34, zona 1, Guatemala', '740', 15, 9, 'Ciudad de Guatemala'],
        'PA' => ['6666 5555', 'Vía España, edificio Plaza, local 3, Panamá', '745', 2.50, 1.60, 'Panamá'],
        'MX' => ['55 1234 5678', 'Av. Juárez 120, col. Centro, Ciudad de México', '750', 35, 22, 'Ciudad de México'],
        'DO' => ['809 555 1234', 'Calle El Conde #50, Zona Colonial, Santo Domingo', '746', 90, 60, 'Santo Domingo'],
        'CU' => ['5 234 5678', 'Calle 23 #456, El Vedado, La Habana', '850', 120, 80, 'La Habana'],
        'CO' => ['300 123 4567', 'Calle 10 # 5-20, barrio La Candelaria, Bogotá', '770', 5500, 3500, 'Bogotá'],
        'VE' => ['0412 123 4567', 'Av. Libertador, edificio Sol, piso 2, Caracas', '759', 3.50, 2.20, 'Caracas'],
        'EC' => ['099 123 4567', 'Av. 9 de Octubre 100 y Malecón, Guayaquil', '786', 2.50, 1.60, 'Guayaquil'],
        'PE' => ['987 654 321', 'Jr. de la Unión 456, Cercado de Lima', '775', 6.50, 4.20, 'Lima'],
        'BO' => ['7123 4567', 'Calle Comercio 123, zona Central, La Paz', '777', 15, 9, 'La Paz'],
        'CL' => ['9 1234 5678', 'Av. Providencia 1234, Providencia, Santiago', '780', 1500, 950, 'Santiago'],
        'AR' => ['11 2345 6789', 'Av. Corrientes 1234, CABA', '779', 2500, 1600, 'Buenos Aires'],
        'UY' => ['099 123 456', 'Av. 18 de Julio 1234, Montevideo', '773', 120, 80, 'Montevideo'],
        'PY' => ['0981 123 456', 'Calle Palma 123, Asunción', '784', 12000, 8000, 'Asunción'],
        'ES' => ['612 345 678', 'Calle Mayor 10, 2.º B, Madrid', '84', 3.50, 2.20, 'Madrid'],
        'US' => ['(305) 555-1234', '123 Main St, Miami, FL 33130', '0', 3.50, 2.20, 'Miami'],
    ];

    /** Países con ejemplos propios. */
    public static function paises(): array
    {
        return array_keys(self::PAISES);
    }

    public static function de(?string $pais): array
    {
        $p = strtoupper((string) $pais);
        [$tel, $dir, $pref, $precio, $costo, $ciudad] = self::PAISES[$p] ?? self::PAISES['CR'];
        $doc = Pais::de(isset(self::PAISES[$p]) ? $p : 'CR')['documentos'] ?? [];
        $codigo = str_pad($pref, 3, '0').'1234567890';

        return [
            'telefono' => $tel, 'prefijo' => Pais::de(isset(self::PAISES[$p]) ? $p : 'CR')['telefono'] ?? '+506', 'direccion' => $dir, 'ciudad' => $ciudad,
            'codigo_barras' => substr($codigo, 0, 13),
            'precio' => $precio, 'costo' => $costo,
            'documento' => array_key_first($doc),
            'nombre_persona' => 'María José Mora', 'empresa' => 'Distribuidora El Sol',
            'producto' => 'Arroz 1 kg', 'servicio' => 'Impresión a color (3 hojas)',
            'correo' => 'compras@ejemplo.com',
        ];
    }

    /** Un monto de ejemplo con el formato del negocio (₡1 500, C$65.00…). */
    public static function dinero(\App\Models\Pos\PosConfig $cfg, float $monto): string
    {
        return $cfg->dinero($monto);
    }
}
