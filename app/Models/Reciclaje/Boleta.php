<?php

namespace App\Models\Reciclaje;

use App\Models\Reciclaje\Concerns\Auditable;
use Illuminate\Database\Eloquent\Model;

class Boleta extends Model
{
    use Concerns\DelNegocio; // cada recicladora ve solo sus datos
    protected $table = 'rec_boletas';

    use Auditable;

    protected $guarded = [];

    protected $casts = [
        'fecha'    => 'date',
        'detalles' => 'array',
    ];

    /** Los 15 tipos de envase que aparecen en la boleta física. */
    public static function tiposEnvase(): array
    {
        return [
            'Estañones de Metal Primera',
            'Estañones de Metal Segunda',
            'Estañones de Metal Abiertos',
            'Estañones de Plástico Primera',
            'Estañones de Plástico Segunda',
            'Estañones de Plástico 45gls Abiertos c/tapa',
            'Estañones de Plástico 55gls Abiertos c/tapa',
            'Pichingas 5 gl',
            'Pichingas 30 gl',
            'Pichingas 50 gl',
            'Pichingas 60 gl',
            'Tanquetas Primera',
            'Tanquetas Segunda',
            'Tanquetas Tercera',
            'Cubetas',
        ];
    }



    /** La boleta tiene al menos una fila marcada como Recolección (entrada). */
    public function tieneEntrada(): bool
    {
        return collect($this->detalles ?? [])->contains(fn ($d) => $this->detalleMarcado($d['recoleccion'] ?? null));
    }

    /** La boleta tiene al menos una fila marcada como Entrega (salida). */
    public function tieneSalida(): bool
    {
        return collect($this->detalles ?? [])->contains(fn ($d) => $this->detalleMarcado($d['entrega'] ?? null));
    }

    public function tipoOperacionTexto(): string
    {
        $entrada = $this->tieneEntrada();
        $salida = $this->tieneSalida();
        if ($entrada && $salida) return 'Recolección y Entrega';
        if ($entrada) return 'Recolección';
        if ($salida) return 'Entrega';
        return 'Sin marcar';
    }

    /** Compatibilidad con boletas antiguas donde Entrega/Recolección eran texto. */
    private function detalleMarcado($valor): bool
    {
        if (is_bool($valor)) return $valor;
        if (is_numeric($valor)) return (int) $valor === 1;
        $valor = mb_strtolower(trim((string) $valor));
        return $valor !== '' && !in_array($valor, ['0', 'no', 'false'], true);
    }

    /** Genera el siguiente número correlativo, ej. 0477. */
    public static function siguienteNumero(): string
    {
        $ultimo = (string) (static::orderByDesc('id')->value('numero') ?? '');
        $n = ctype_digit($ultimo) ? ((int) $ultimo + 1) : 1;

        do {
            $candidato = str_pad((string) $n, 4, '0', STR_PAD_LEFT);
            $n++;
        } while (static::where('numero', $candidato)->exists());

        return $candidato;
    }
}
