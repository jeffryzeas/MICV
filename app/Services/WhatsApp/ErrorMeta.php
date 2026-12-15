<?php

namespace App\Services\WhatsApp;

use RuntimeException;

class ErrorMeta extends RuntimeException
{
    public function __construct(string $mensaje, public int $codigoMeta = 0, public string $detalle = '')
    {
        parent::__construct($mensaje);
    }
}
