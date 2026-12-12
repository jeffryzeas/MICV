<?php

// Driver: unidad de archivos del administrador.
return [
    // Usa el mismo entorno de Python que las Herramientas PDF (Pillow, PyMuPDF, pillow-heif).
    'python' => env('MICV_DRIVER_PYTHON', env('MICV_PDF_PYTHON', storage_path('app/pdf-venv/bin/python'))),
    'ffmpeg' => env('MICV_FFMPEG', '/usr/bin/ffmpeg'),
    'ffprobe' => env('MICV_FFPROBE', '/usr/bin/ffprobe'),
    // Velocidad de conversión de video: veryfast equilibra calidad y uso de CPU.
    'preset' => env('MICV_DRIVER_PRESET', 'veryfast'),
    'tiempo_video' => (int) env('MICV_DRIVER_TIEMPO_VIDEO', 4 * 3600),
];
