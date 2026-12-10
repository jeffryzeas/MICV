<?php

// Herramientas PDF (motor en resources/pdf/herramientas.py).
return [
    'python' => env('MICV_PDF_PYTHON', storage_path('app/pdf-venv/bin/python')),
    'script' => resource_path('pdf/herramientas.py'),
    'soffice' => env('MICV_SOFFICE'),
    // Peso máximo de cada archivo subido (MB). Debe caber en upload_max_filesize de PHP.
    'max_mb' => (int) env('MICV_PDF_MAX_MB', 25),
    'max_archivos' => (int) env('MICV_PDF_MAX_ARCHIVOS', 40),
    'max_paginas' => (int) env('MICV_PDF_MAX_PAGINAS', 500),
    'memoria_mb' => (int) env('MICV_PDF_MEMORIA_MB', 2048),
    'tiempo' => (int) env('MICV_PDF_TIEMPO', 240),
    // Horas que se guardan los archivos antes de borrarlos solos.
    'horas' => (int) env('MICV_PDF_HORAS', 2),
];
