<?php

namespace App\Services;

use App\Models\Cliente;
use App\Models\Tarjeta;
use App\Support\TarjetaDisenos;

class TarjetaPdf
{
    public function opciones(Cliente $cliente): array
    {
        $t = Tarjeta::de($cliente);

        return ['diseno' => $t->diseno, 'color' => $t->color, 'imagen' => $t->imagen, 'qr' => $t->qr];
    }

    public function generar(Cliente $cliente, array $opciones): string
    {
        $t = clone Tarjeta::de($cliente);
        abort_unless(isset(TarjetaDisenos::CATALOGO[$opciones['diseno'] ?? '']), 422);
        $t->fill(collect($opciones)->only(['diseno', 'color', 'imagen', 'qr'])->all());
        $t->setRelation('cliente', $cliente);

        return CvPdf::pdfTamano(TarjetaRender::html($t, 'pdf'), TarjetaRender::ANCHO_MM, TarjetaRender::ALTO_MM);
    }
}
