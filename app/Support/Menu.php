<?php

namespace App\Support;

use App\Models\AutoservicioSolicitud;
use App\Models\SolicitudEliminacion;
use App\Models\User;

/** Menú lateral (mismo formato que el Sistema JZ: id, url, icono lucide, etiqueta). */
class Menu
{
    private static function pendientes(): int
    {
        try {
            return SolicitudEliminacion::where("estado", "pendiente")->count();
        } catch (\Throwable $e) {
            return 0;
        }
    }

    private static function autoservicioPendientes(User $u): int
    {
        try {
            return AutoservicioSolicitud::query()
                ->de($u)
                ->where("estado", "pendiente")
                ->whereDate("fecha", ">=", today()->subDay())
                ->count();
        } catch (\Throwable $e) {
            return 0;
        }
    }


    /** Qué permiso necesita cada opción del menú. */
    private const MAPA = [
        'contabilidad'=>'contabilidad.ver',
        'postulaciones'=>'cv', 'postulaciones-envios'=>'cv', 'postulaciones-nuevo'=>'cv', 'postulaciones-empresas'=>'cv', 'postulaciones-gmail'=>'cv',
        "correos" => "correos",
        "chat" => "chat",
        "tarjetas" => "tarjetas",
        "clientes-nuevo" => "clientes.editar",
        "clientes-importar" => "clientes.editar",
        "clientes" => "clientes.ver",
        "cartas" => "cartas",
        "fotos" => "fotos",
        "autoservicio" => "autoservicio",
        "solicitudes-cv" => "autoservicio",
        "marca" => "marca",
        "equipo" => "personal",
        "documentos" => "documentos",
        "pos-vender" => "pos.vender",
        "pos-caja" => "pos.caja",
        "pos-ventas" => "pos.ventas",
        "pos-productos" => "pos.productos",
        "pos-etiquetas" => "pos.productos",
        "pos-inventario" => "pos.productos",
        "pos-catalogo" => "pos.productos",
        "pos-conteos" => "pos.ajustar",
        "pos-compras" => "pos.compras",
        "pos-proveedores" => "pos.proveedores",
        "pos-reportes" => "pos.reportes",
        "pos-panel" => "pos.reportes",
        "pos-devoluciones" => "pos.devoluciones",
        "pos-cuentas" => "pos.credito",
        "pos-config" => "pos.config",
        "cumpleanos" => "clientes.ver",
        "notas" => "notas",
    ];

    public static function para(?User $u): array
    {
        return self::base($u);
    }

    private static function postulaciones(): array
    {
        return ['id'=>'postulaciones','icon'=>'send','label'=>'CV a empresas','hijos'=>[
            ['id'=>'postulaciones-envios','url'=>route('postulaciones.index'),'icon'=>'mails','label'=>'Envíos e historial'],
            ['id'=>'postulaciones-nuevo','url'=>route('postulaciones.crear'),'icon'=>'send','label'=>'Nuevo envío'],
            ['id'=>'postulaciones-empresas','url'=>route('postulaciones.empresas'),'icon'=>'building-2','label'=>'Empresas destinatarias'],
            ['id'=>'postulaciones-gmail','url'=>route('postulaciones.gmail'),'icon'=>'mail-check','label'=>'Gmail por cuenta'],
        ]];
    }

    private static function base(?User $u): array
    {
        if (!$u) {
            return [];
        }

        if ($u->esCliente()) {
            return self::cliente($u);
        }

        // Negocios «solo punto de venta»: menú propio, sin nada de CV.
        if (!$u->esAdmin() && $u->cyber?->esSoloPos()) {
            return self::soloPos($u);
        }

        $items = [
            self::postulaciones(),
            ['id'=>'correos','url'=>route('correos.index'),'icon'=>'mail-plus','label'=>'Correos de clientes'],
            [
                "id" => "chat",
                "url" => route("chat.index"),
                "icon" => "messages-square",
                "label" => "SMS JZ · Mensajes",
            ],
            [
                "id" => "tarjetas",
                "url" => route("tarjetas.index"),
                "icon" => "contact",
                "label" => "Tarjetas de presentación",
            ],
            [
                "id" => "dashboard",
                "url" => route("dashboard"),
                "icon" => "layout-dashboard",
                "label" => $u->esAdmin() ? "Dashboard" : "Panel",
            ],
            [
                "id" => "clientes-nuevo",
                "url" => route("clientes.create"),
                "icon" => "user-plus",
                "label" => "Registrar cliente",
            ],
            [
                "id" => "clientes-importar",
                "url" => route("clientes.importar"),
                "icon" => "file-up",
                "label" => "Importar CV (PDF o foto)",
            ],
            [
                "id" => "clientes",
                "url" => route("clientes.index"),
                "icon" => "list",
                "label" => $u->esAdmin()
                    ? "Clientes y usuarios"
                    : "Lista de clientes",
            ],
            [
                "id" => "cumpleanos",
                "url" => route("cumpleanos.index"),
                "icon" => "cake",
                "label" => "Cumpleaños",
            ],
            [
                "id" => "cartas",
                "url" => route("cartas.index"),
                "icon" => "mail",
                "label" => "Cartas",
            ],
            [
                "id" => "fotos",
                "url" => route("fotos.index"),
                "icon" => "camera",
                "label" => "Fotos carné y pasaporte",
            ],
            [
                "id" => "solicitudes-cv",
                "url" => route("solicitudes-cv.index"),
                "icon" => "link",
                "label" => "Solicitudes de CV",
            ],
            [
                "id" => "autoservicio",
                "url" => route("autoservicio.panel"),
                "icon" => "qr-code",
                "label" => "Autoservicio (QR)",
                "badge" => self::autoservicioPendientes($u) ?: null,
            ],
            [
                "id" => "pos",
                "icon" => "shopping-cart",
                "label" => "Punto de venta",
                "hijos" => [
                    ['id' => 'pos-panel', 'url' => route('pos.panel'), 'icon' => 'layout-dashboard', 'label' => 'Panel de ventas'],
                    [
                        "id" => "pos-vender",
                        "url" => route("pos.vender"),
                        "icon" => "scan-barcode",
                        "label" => "Vender",
                    ],
                    [
                        "id" => "pos-caja",
                        "url" => route("pos.caja"),
                        "icon" => "wallet",
                        "label" => "Caja (abrir / cerrar)",
                    ],
                    [
                        "id" => "pos-ventas",
                        "url" => route("pos.ventas"),
                        "icon" => "receipt-text",
                        "label" => "Ventas y comprobantes",
                    ],
                    ['id' => 'pos-devoluciones', 'url' => route('pos.devoluciones.index'), 'icon' => 'undo-2', 'label' => 'Devoluciones'],
                    ['id' => 'pos-cuentas', 'url' => route('pos.cuentas.index'), 'icon' => 'hand-coins', 'label' => 'Cuentas por cobrar'],
                    [
                        "id" => "pos-productos",
                        "url" => route("pos.productos"),
                        "icon" => "package",
                        "label" => "Productos e inventario",
                    ],
                    ['id'=>'pos-inventario','url'=>route('pos.inventario'),'icon'=>'boxes','label'=>'Inventario valorizado'],
                    ['id'=>'pos-catalogo','url'=>route('pos.catalogo'),'icon'=>'store','label'=>'Catálogo en línea'],
                    ['id'=>'pos-etiquetas','url'=>route('pos.etiquetas'),'icon'=>'scan-barcode','label'=>'Etiquetas de productos'],
                    ['id'=>'pos-conteos','url'=>route('pos.conteos.index'),'icon'=>'clipboard-check','label'=>'Conteos de inventario'],
                    [
                        "id" => "pos-compras",
                        "url" => route("pos.compras"),
                        "icon" => "truck",
                        "label" => "Compras",
                    ],
                    [
                        "id" => "pos-proveedores",
                        "url" => route("pos.proveedores"),
                        "icon" => "factory",
                        "label" => "Proveedores",
                    ],
                    [
                        "id" => "pos-reportes",
                        "url" => route("pos.reportes"),
                        "icon" => "chart-column",
                        "label" => "Reportes",
                    ],
                    [
                        "id" => "pos-config",
                        "url" => route("pos.config"),
                        "icon" => "settings",
                        "label" => "Configuración",
                    ],
                ],
            ],
        ];

        if ($u->esAdmin()) {
            $items = array_merge($items, [
                ['id'=>'monitoreo','url'=>route('admin.monitoreo.index'),'icon'=>'activity','label'=>'Monitoreo del VPS'],
                ['id'=>'telegram-cv','url'=>route('admin.telegram-cv.index'),'icon'=>'smartphone','label'=>'Telegram del sistema'],
                ['id'=>'tiktok','url'=>route('admin.tiktok.index'),'icon'=>'radio','label'=>'TikTok · Lives y comentarios'],
                [
                    "id" => "cybers",
                    "url" => route("admin.cybers.index"),
                    "icon" => "building-2",
                    "label" => "Negocios",
                ],
                [
                    "id" => "usuarios",
                    "url" => route("admin.usuarios.index"),
                    "icon" => "user-cog",
                    "label" => "Usuarios",
                ],
                [
                    "id" => "video-promocional",
                    "url" => route("admin.video-promocional.index"),
                    "icon" => "video",
                    "label" => "Video promocional",
                ],
                [
                    "id" => "solicitudes",
                    "url" => route("admin.solicitudes.index"),
                    "icon" => "user-x",
                    "label" => "Solicitudes de eliminación",
                    "badge" => self::pendientes() ?: null,
                ],
                [
                    "id" => "avisos",
                    "url" => route("admin.avisos.index"),
                    "icon" => "megaphone",
                    "label" => "Avisos por correo",
                ],
                [
                    "id" => "admin-config",
                    "icon" => "settings",
                    "label" => "Configuración",
                    "hijos" => [
                        [
                            "id" => "marca-sistema",
                            "url" => route("admin.marca.edit"),
                            "icon" => "palette",
                            "label" => "Marca del sistema",
                        ],
                        [
                            "id" => "configuracion",
                            "url" => route("admin.configuracion.edit"),
                            "icon" => "ruler",
                            "label" => "Config. y medidas del CV",
                        ],
                        ['id'=>'municipios-ni','url'=>route('municipios.index'),'icon'=>'map-pinned','label'=>'Municipios de Nicaragua'],
                        [
                            "id" => "paises",
                            "url" => route("admin.paises.index"),
                            "icon" => "globe",
                            "label" => "Países y documentos",
                        ],
                        [
                            "id" => "legal",
                            "url" => route("admin.legal.edit"),
                            "icon" => "scale",
                            "label" => "Textos legales",
                        ],
                        [
                            "id" => "correo",
                            "url" => route("admin.correo.edit"),
                            "icon" => "mail-check",
                            "label" => "Correo Gmail y registro",
                        ],
                    ],
                ],
                [
                    "id" => "admin-seguridad",
                    "icon" => "shield",
                    "label" => "Seguridad",
                    "hijos" => [
                        [
                            "id" => "bloqueos",
                            "url" => route("admin.bloqueos.index"),
                            "icon" => "shield-ban",
                            "label" => "Lista privada",
                        ],
                        [
                            "id" => "recaptcha",
                            "url" => route("admin.recaptcha.edit"),
                            "icon" => "shield-check",
                            "label" => "Google reCAPTCHA v3",
                        ],
                        [
                            "id" => "actividad",
                            "url" => route("admin.actividad"),
                            "icon" => "scroll-text",
                            "label" => "Auditoría",
                        ],
                        [
                            "id" => "errores",
                            "url" => route("admin.errores.index"),
                            "icon" => "bug",
                            "label" => "Errores del sistema",
                        ],
                        ['id'=>'errores-vps','url'=>route('admin.errores-vps.index'),'icon'=>'server-crash','label'=>'Errores del VPS','badge'=>app(\App\Services\RegistroVps::class)->pendientes() ?: null],
                    ],
                ],
            ]);
        } else {
            $items[] = [
                "id" => "marca",
                "url" => route("marca.edit"),
                "icon" => "palette",
                "label" => "Mi marca",
            ];
        }


        $items[] = [
            "id" => "perfil",
            "url" => route("perfil.edit"),
            "icon" => "user-circle",
            "label" => "Mi perfil y contraseña",
        ];

        if ($u->esAdmin() || $u->esEncargado()) {
            $items[] = [
                "id" => "equipo",
                "url" => route("equipo.index"),
                "icon" => "users-round",
                "label" => "Mi equipo",
            ];
        }
        $items[] = [
            "id" => "documentos",
            "url" => route("documentos.index"),
            "icon" => "scan-line",
            "label" => "Editor y copias de documentos",
        ];
        if (\App\Services\Driver\Acceso::puedeEntrar($u)) $items[]=['id'=>'driver','url'=>route('driver.index'),'icon'=>'hard-drive','label'=>'Driver'];
        if (\App\Support\HerramientasPdf::puedeUsar($u)) $items[]=['id'=>'pdf','url'=>route('pdf.index'),'icon'=>'file-cog','label'=>'Herramientas PDF'];
        if (\App\Support\ModuloNasa::puedeUsar($u)) $items[]=['id'=>'nasa','url'=>route('nasa.index'),'icon'=>'rocket','label'=>'NASA'];
        $items[]=['id'=>'notas','url'=>route('notas.index'),'icon'=>'sticky-note','label'=>'Notas','badge'=>\App\Models\Nota::recordatorios($u->id) ?: null];
        if ($u->esAdmin()) $items[]=['id'=>'libros','url'=>route('libros.index'),'icon'=>'book-open','label'=>'Libros KDP'];
        if ($u->esAdmin()) $items[]=['id'=>'whatsapp','url'=>route('whatsapp.index'),'icon'=>'message-circle','label'=>'WhatsApp','badge'=>\App\Models\WhatsApp\Contacto::where('no_leidos','>',0)->count() ?: null];
        if ($u->esAdmin()) $items[]=['id'=>'telegram-chat','url'=>route('admin.telegram-cv.chat'),'icon'=>'send','label'=>'Telegram (chats)'];
        if ($u->tienePermiso('contabilidad.ver')) $items[]=['id'=>'contabilidad','url'=>route('contabilidad.index'),'icon'=>'calculator','label'=>'Ingresos y gastos'];
        // Recicladoras: el administrador los ve agrupados (ve muchas cosas); la recicladora, como módulos normales.
        $recSueltos = [];
        if ($rec = \App\Support\Reciclaje::menu()) {
            if ($u->esAdmin()) {
                $items[] = $rec;
            } else {
                $recSueltos = $rec['hijos'];
            }
        }
        // Iglesias: igual, agrupado para el administrador y suelto para la iglesia.
        if ($igl = \App\Support\Iglesia::menu()) {
            if ($u->esAdmin()) {
                $items[] = $igl;
            } else {
                $recSueltos = array_merge($igl['hijos'], $recSueltos);
            }
        }
        $mapa = self::MAPA;
        foreach ($items as &$item) {
            if (!empty($item["hijos"])) {
                $item["hijos"] = array_values(
                    array_filter(
                        $item["hijos"],
                        fn($h) => !isset($mapa[$h["id"]]) ||
                            $u->tienePermiso($mapa[$h["id"]]),
                    ),
                );
            }
        }
        unset($item);
        // Daily work first, administrative settings last; permission filtering stays below.
        $orden = array_flip(['dashboard', 'iglesia', 'reciclaje', 'clientes', 'clientes-nuevo', 'clientes-importar', 'autoservicio', 'solicitudes-cv', 'pos', 'contabilidad', 'notas', 'driver', 'documentos', 'pdf', 'nasa', 'libros', 'fotos', 'tarjetas', 'cartas', 'postulaciones', 'correos', 'whatsapp', 'telegram-chat', 'chat', 'equipo', 'marca', 'cybers', 'usuarios', 'configuracion', 'seguridad', 'perfil']);
        usort($items, fn ($a, $b) => ($orden[$a['id']] ?? 16) <=> ($orden[$b['id']] ?? 16));

        $lista = array_values(
            array_filter(
                $items,
                fn($i) => (!isset($mapa[$i["id"]]) ||
                    $u->tienePermiso($mapa[$i["id"]])) &&
                    ($i["id"] !== "pos" || !empty($i["hijos"])),
            ),
        );
        if ($recSueltos) {
            // Si su inicio es el de reciclaje, un solo «Panel» (no dos).
            if (in_array($u->cyber?->perfil_uso, ['reciclaje', 'iglesia'], true) || !$u->tienePermiso('clientes.ver')) {
                $lista = array_values(array_filter($lista, fn ($i) => $i['id'] !== 'dashboard'));
                $recSueltos[0]['label'] = 'Panel';
            }
            // Sus módulos van primero, justo después del panel general.
            $pos = array_search('dashboard', array_column($lista, 'id'), true);
            array_splice($lista, $pos === false ? 0 : $pos + 1, 0, $recSueltos);
        }

        return $lista;
    }

    /** Menú del cliente: su panel y sus mensajes primero; después, por secciones, lo del CV, enviarlo, herramientas y cuenta. */
    private static function cliente(User $u): array
    {
        $secciones = [
            [null, [
                ['id' => 'mi-panel', 'url' => route('mi-cv.panel'), 'icon' => 'layout-dashboard', 'label' => 'Mi panel y mi CV'],
                \App\Services\ChatAcceso::habilitado($u) ? ['id' => 'chat', 'url' => route('chat.index'), 'icon' => 'messages-square', 'label' => 'Mensajes y mis trabajos', 'destacado' => true] : null,
            ]],
            ['Mi currículum', [
                ['id' => 'mi-datos', 'url' => route('mi-cv.editar'), 'icon' => 'user-round-pen', 'label' => 'Mis datos'],
                $u->moduloCliente('cartas') ? ['id' => 'cartas', 'url' => route('cartas.index'), 'icon' => 'mail', 'label' => 'Mis cartas'] : null,
                !$u->moduloCliente('tarjetas') ? null : ['id' => 'tarjeta', 'url' => route('tarjetas.mia'), 'icon' => 'contact', 'label' => 'Mi tarjeta de presentación'],
            ]],
            ['Buscar trabajo', [
                $u->moduloCliente('postulaciones') ? ['icon' => 'briefcase'] + self::postulaciones() : null,
                !$u->moduloCliente('telegram') ? null : ['id' => 'telegram-cv', 'url' => route('admin.telegram-cv.index'), 'icon' => 'send', 'label' => 'Mi CV por Telegram'],
            ]],
            ['Herramientas', [
                $u->moduloCliente('notas') ? ['id' => 'notas', 'url' => route('notas.index'), 'icon' => 'sticky-note', 'label' => 'Mis notas', 'badge' => \App\Models\Nota::recordatorios($u->id) ?: null] : null,
                $u->moduloCliente('driver') && \App\Services\Driver\Acceso::puedeEntrar($u) ? ['id' => 'driver', 'url' => route('driver.index'), 'icon' => 'hard-drive', 'label' => 'Driver'] : null,
                HerramientasPdf::puedeUsar($u) ? ['id' => 'pdf', 'url' => route('pdf.index'), 'icon' => 'file-cog', 'label' => 'Herramientas PDF'] : null,
                ModuloNasa::puedeUsar($u) ? ['id' => 'nasa', 'url' => route('nasa.index'), 'icon' => 'rocket', 'label' => 'NASA'] : null,
            ]],
            ['Mi cuenta', [
                ['id' => 'perfil', 'url' => route('perfil.edit'), 'icon' => 'lock', 'label' => 'Correo y contraseña'],
                ['id' => 'cuenta', 'url' => route('mi-cuenta.mostrar'), 'icon' => 'shield', 'label' => 'Privacidad y cuenta'],
            ]],
        ];
        $lista = [];
        foreach ($secciones as [$titulo, $items]) {
            foreach (array_values(array_filter($items)) as $k => $i) {
                $lista[] = $k === 0 && $titulo ? $i + ['seccion' => $titulo] : $i;
            }
        }

        return $lista;
    }

    /** Menú de un negocio que solo usa el punto de venta: lo del día primero, los ajustes al final. */
    private static function soloPos(User $u): array
    {
        $items = [
            ['id' => 'pos-panel', 'url' => route('pos.panel'), 'icon' => 'layout-dashboard', 'label' => 'Panel'],
            ['id' => 'pos-vender', 'url' => route('pos.vender'), 'icon' => 'scan-barcode', 'label' => 'Vender'],
            ['id' => 'pos-ventas', 'url' => route('pos.ventas'), 'icon' => 'receipt-text', 'label' => 'Ventas y comprobantes'],
            ['id' => 'clientes', 'url' => route('clientes.index'), 'icon' => 'users', 'label' => 'Clientes'],
            ['id' => 'pos-cuentas', 'url' => route('pos.cuentas.index'), 'icon' => 'hand-coins', 'label' => 'Cuentas por cobrar'],
            ['id' => 'pos-productos', 'url' => route('pos.productos'), 'icon' => 'package', 'label' => 'Productos'],
            ['id' => 'pos-inventario', 'url' => route('pos.inventario'), 'icon' => 'boxes', 'label' => 'Inventario valorizado'],
            ['id' => 'pos-catalogo', 'url' => route('pos.catalogo'), 'icon' => 'store', 'label' => 'Catálogo en línea'],
            ['id' => 'pos-compras', 'url' => route('pos.compras'), 'icon' => 'truck', 'label' => 'Compras'],
            ['id' => 'pos-caja', 'url' => route('pos.caja'), 'icon' => 'wallet', 'label' => 'Caja (abrir / cerrar)'],
            ['id' => 'pos-reportes', 'url' => route('pos.reportes'), 'icon' => 'chart-column', 'label' => 'Reportes'],
            ['id' => 'pos-mas', 'icon' => 'boxes', 'label' => 'Inventario y más', 'hijos' => [
                ['id' => 'pos-proveedores', 'url' => route('pos.proveedores'), 'icon' => 'factory', 'label' => 'Proveedores'],
                ['id' => 'pos-conteos', 'url' => route('pos.conteos.index'), 'icon' => 'clipboard-check', 'label' => 'Conteos de inventario'],
                ['id' => 'pos-etiquetas', 'url' => route('pos.etiquetas'), 'icon' => 'tag', 'label' => 'Etiquetas de productos'],
                ['id' => 'pos-devoluciones', 'url' => route('pos.devoluciones.index'), 'icon' => 'undo-2', 'label' => 'Devoluciones'],
            ]],
        ];
        if ($u->tienePermiso('contabilidad.ver')) {
            $items[] = ['id' => 'contabilidad', 'url' => route('contabilidad.index'), 'icon' => 'calculator', 'label' => 'Ingresos y gastos'];
        }
        // Lo demás que el administrador le haya encendido (antes quedaba escondido).
        foreach ([
            ['chat', 'chat.index', 'messages-square', 'Mensajes'], ['correos', 'correos.index', 'mail-plus', 'Correos de clientes'],
            ['documentos', 'documentos.index', 'scan-line', 'Editor y copias de documentos'], ['fotos', 'fotos.index', 'camera', 'Fotos carné y pasaporte'],
            ['cartas', 'cartas.index', 'mail', 'Cartas'], ['tarjetas', 'tarjetas.index', 'contact', 'Tarjetas de presentación'],
            ['notas', 'notas.index', 'sticky-note', 'Notas'],
        ] as [$id, $ruta, $icono, $texto]) {
            $items[] = ['id' => $id, 'url' => route($ruta), 'icon' => $icono, 'label' => $texto];
        }
        if (\App\Services\Driver\Acceso::puedeEntrar($u)) $items[] = ['id' => 'driver', 'url' => route('driver.index'), 'icon' => 'hard-drive', 'label' => 'Driver'];
        if (HerramientasPdf::puedeUsar($u)) $items[] = ['id' => 'pdf', 'url' => route('pdf.index'), 'icon' => 'file-cog', 'label' => 'Herramientas PDF'];
        if (ModuloNasa::puedeUsar($u)) $items[] = ['id' => 'nasa', 'url' => route('nasa.index'), 'icon' => 'rocket', 'label' => 'NASA'];
        foreach ([Iglesia::menu(), Reciclaje::menu()] as $giro) {
            if ($giro) $items[] = $giro;
        }
        $ajustes = [['id' => 'pos-config', 'url' => route('pos.config'), 'icon' => 'settings', 'label' => 'Configuración del negocio']];
        if ($u->esEncargado()) {
            $ajustes[] = ['id' => 'equipo', 'url' => route('equipo.index'), 'icon' => 'users-round', 'label' => 'Mi equipo'];
        }
        $ajustes[] = ['id' => 'marca', 'url' => route('marca.edit'), 'icon' => 'palette', 'label' => 'Mi marca'];
        $ajustes[] = ['id' => 'perfil', 'url' => route('perfil.edit'), 'icon' => 'user-circle', 'label' => 'Mi perfil y contraseña'];
        $items[] = ['id' => 'pos-ajustes', 'icon' => 'sliders-horizontal', 'label' => 'Ajustes', 'hijos' => $ajustes];

        $ok = fn ($i) => !isset(self::MAPA[$i['id']]) || $u->tienePermiso(self::MAPA[$i['id']]);
        $lista = [];
        foreach ($items as $i) {
            if (!empty($i['hijos'])) {
                $i['hijos'] = array_values(array_filter($i['hijos'], $ok));
                if (!$i['hijos']) {
                    continue;
                }
            } elseif (!$ok($i)) {
                continue;
            }
            $lista[] = $i;
        }

        return $lista;
    }
}
