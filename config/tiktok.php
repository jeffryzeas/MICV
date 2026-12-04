<?php
return [
    'directorio'=>storage_path('app/private/tiktok'),
    'python'=>env('TIKTOK_PYTHON',storage_path('app/tiktok-venv/bin/python')),
    'simultaneos'=>max(1,min(10,(int)env('TIKTOK_SIMULTANEOS',3))),
    'videos_simultaneos'=>max(1,min(2,(int)env('TIKTOK_VIDEOS_SIMULTANEOS',1))),
    'zona'=>env('TIKTOK_ZONA','America/Costa_Rica'),
    'intervalo'=>max(30,(int)env('TIKTOK_INTERVALO',30)),
    // Clave del servicio de firma de TikTokLive (Euler Stream). Sin clave se usa el plan gratuito, que limita y falla a ratos.
    'sign_api_key'=>env('TIKTOK_SIGN_API_KEY'),
    // Uno o varios proxies HTTP(S) separados por coma; se rotan entre intentos si TikTok bloquea la IP del VPS.
    'proxy'=>env('TIKTOK_PROXY'),
];
