<?php

return [
    'registro_vps' => '/var/lib/micv-vps/registro.json', // lo deja bin/instalar-registro-vps.sh; Mi CV solo lo lee
    'netdata' => 'http://127.0.0.1:19999',
    'servicios' => ['nginx', 'mysql', 'mariadb', 'php'.PHP_MAJOR_VERSION.'.'.PHP_MINOR_VERSION.'-fpm', 'micv-cola', 'micv-postulaciones', 'micv-libros', 'micv-driver', 'micv-video', 'micv-tiktok', 'micv-tiktok-pdf', 'micv-tiktok-evidencias', 'micv-tiktok-telegram', 'micv-telegram-cv', 'micv-telegram-login', 'micv-scheduler.timer', 'micv-tiktok-limpieza.timer', 'micv-registro-vps.timer'],
];
