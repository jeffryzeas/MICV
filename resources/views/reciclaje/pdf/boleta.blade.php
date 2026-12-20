<!doctype html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <title>Boleta {{ $boleta->numero }}</title>
    <style>
        @page { size: A4 landscape; margin: 4.5mm; }
        html, body { margin: 0; padding: 0; background: #ffffff; }
        body { font-family: dejavusans, sans-serif; }
    </style>
</head>
<body>
    @include('reciclaje.boletas._documento', [
        'boleta' => $boleta,
        'perfil' => $perfil ?? null,
        'modoPdf' => true,
    ])
</body>
</html>
