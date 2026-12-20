<?php

namespace App\Support;

use App\Models\Cyber;
use Illuminate\Support\Facades\Storage;

/**
 * Módulos de reciclaje (antes el sistema REI) dentro de MiCV.
 *
 * Cada recicladora es un negocio (Cyber). El administrador del sistema le activa los módulos que usa;
 * el encargado del negocio da permiso a su personal módulo por módulo (Equipo).
 * Todos los datos llevan cyber_id: cada recicladora ve solo lo suyo.
 */
class Reciclaje
{
    /** Módulos que se pueden activar a un negocio (clave = permiso). */
    public const MODULOS = [
        'rec_boletas' => 'Boletas de requisición',
        'rec_informes_estanones' => 'Informe de estañones',
        'rec_ordenes' => 'Órdenes de trabajo',
        'rec_despachos' => 'Registros de despacho',
        'rec_cargas' => 'Carga de viajes / tráiler',
        'rec_certificados' => 'Certificados',
        'rec_etiquetas' => 'Etiquetas',
        'rec_clientes' => 'Clientes (reciclaje)',
        'rec_proveedores' => 'Proveedores (reciclaje)',
        'rec_personal' => 'Personal y firmantes',
        'rec_firmas' => 'Configuración de firmas',
        'rec_transporte' => 'Transporte',
        'rec_solventes' => 'Inventario · Solventes',
        'rec_pinturas' => 'Inventario · Pintura',
        'rec_insumos' => 'Inventario · Insumos',
        'rec_desechos' => 'Desechos de envases',
        'rec_pichingas' => 'Lavado de pichingas',
        'rec_mensajes' => 'Mensajes / SMS',
        'rec_reportes' => 'Reportes',
        'rec_resumen' => 'Resumen del día (SMS)',
        'rec_calculadora' => 'Calculadora',
        'rec_auditoria' => 'Auditoría / Bitácora',
        'rec_perfil' => 'Datos y logos de los documentos',
        'rec_avisos' => 'Reporte diario al jefe por WhatsApp',
        'rec_cumpleanos' => 'Cumpleaños y felicitaciones',
    ];

    /** Grupos del menú (en el orden en que se muestran). */
    public const GRUPOS = [
        'Documentos' => ['rec_boletas', 'rec_ordenes', 'rec_despachos', 'rec_certificados', 'rec_etiquetas', 'rec_cargas', 'rec_informes_estanones'],
        'Inventario' => ['rec_solventes', 'rec_pinturas', 'rec_insumos', 'rec_desechos', 'rec_pichingas'],
        'Catálogos' => ['rec_clientes', 'rec_proveedores', 'rec_personal', 'rec_transporte', 'rec_firmas'],
        'Informes' => ['rec_reportes', 'rec_resumen', 'rec_mensajes', 'rec_auditoria', 'rec_calculadora', 'rec_perfil'],
        'WhatsApp y personas' => ['rec_avisos', 'rec_cumpleanos'],
    ];

    /** Negocio fijado a mano (comandos, importación, pruebas). */
    private static ?Cyber $fijo = null;

    /** Menú: [módulo, id de la página, ruta, ícono, etiqueta]. */
    public const MENU = [
        ['rec_boletas', 'rec-boletas', 'reciclaje.boletas.index', 'file-text', 'Boletas'],
        ['rec_informes_estanones', 'rec-informes_estanones', 'reciclaje.informes-estanones.index', 'file-spreadsheet', 'Informe de estañones'],
        ['rec_ordenes', 'rec-ordenes', 'reciclaje.ordenes.index', 'clipboard-list', 'Órdenes de trabajo'],
        ['rec_despachos', 'rec-despachos', 'reciclaje.despachos.index', 'truck', 'Despachos'],
        ['rec_cargas', 'rec-cargas', 'reciclaje.cargas.index', 'package-check', 'Carga de viajes'],
        ['rec_certificados', 'rec-certificados', 'reciclaje.certificados.index', 'award', 'Certificados'],
        ['rec_etiquetas', 'rec-etiquetas', 'reciclaje.etiquetas.index', 'tag', 'Etiquetas'],
        ['rec_solventes', 'rec-solventes', 'reciclaje.solventes.index', 'fuel', 'Solventes'],
        ['rec_pinturas', 'rec-pinturas', 'reciclaje.pinturas.index', 'paint-bucket', 'Pintura'],
        ['rec_insumos', 'rec-insumos', 'reciclaje.insumos.index', 'package-2', 'Insumos'],
        ['rec_desechos', 'rec-desechos', 'reciclaje.desechos.index', 'trash-2', 'Desechos'],
        ['rec_pichingas', 'rec-pichingas', 'reciclaje.pichingas.index', 'washing-machine', 'Lavado de pichingas'],
        ['rec_clientes', 'rec-clientes', 'reciclaje.clientes.index', 'users', 'Clientes (reciclaje)'],
        ['rec_proveedores', 'rec-proveedores', 'reciclaje.proveedores.index', 'handshake', 'Proveedores (reciclaje)'],
        ['rec_personal', 'rec-personal', 'reciclaje.personal.index', 'id-card', 'Personal y firmantes'],
        ['rec_transporte', 'rec-transportes', 'reciclaje.transportes.index', 'truck', 'Transporte'],
        ['rec_firmas', 'rec-firmas', 'reciclaje.firmas.index', 'pen-tool', 'Configuración de firmas'],
        ['rec_mensajes', 'rec-mensajes', 'reciclaje.mensajes.index', 'send', 'Mensajes / SMS'],
        ['rec_resumen', 'rec-resumen', 'reciclaje.resumen.dia', 'calendar-check', 'Resumen del día'],
        ['rec_reportes', 'rec-reportes', 'reciclaje.reportes.index', 'bar-chart-3', 'Reportes'],
        ['rec_avisos', 'rec-avisos', 'reciclaje.avisos.index', 'message-circle', 'Reporte diario por WhatsApp'],
        ['rec_cumpleanos', 'rec-cumpleanos', 'reciclaje.cumpleanos.index', 'cake', 'Cumpleaños'],
        ['rec_calculadora', 'rec-calculadora', 'reciclaje.calculadora', 'calculator', 'Calculadora'],
        ['rec_auditoria', 'rec-auditoria', 'reciclaje.auditoria.index', 'history', 'Auditoría'],
        ['rec_perfil', 'rec-perfil', 'reciclaje.perfil.edit', 'building', 'Datos de los documentos'],
    ];

    /** Grupo «Reciclaje» del menú (vacío si el usuario no tiene ningún módulo). */
    public static function menu(): ?array
    {
        if (!self::negocio()) {
            return null;
        }
        $hijos = [];
        foreach (self::MENU as [$mod, $id, $ruta, $icono, $etiqueta]) {
            if (self::puede($mod)) {
                $hijos[] = ['id' => $id, 'url' => route($ruta), 'icon' => $icono, 'label' => $etiqueta];
            }
        }
        if (!$hijos) {
            return null;
        }
        array_unshift($hijos, ['id' => 'rec-inicio', 'url' => route('reciclaje.inicio'), 'icon' => 'layout-dashboard', 'label' => 'Panel de reciclaje']);

        return ['id' => 'reciclaje', 'icon' => 'recycle', 'label' => 'Reciclaje', 'hijos' => $hijos];
    }

    public static function esModulo(string $clave): bool
    {
        return isset(self::MODULOS[$clave]);
    }

    /** Módulos de reciclaje activos en un negocio. */
    public static function habilitados(?Cyber $c): array
    {
        return $c ? array_values(array_intersect(array_keys(self::MODULOS), (array) ($c->modulos ?? []))) : [];
    }

    /** Negocios que tienen algún módulo de reciclaje (para que el administrador elija). */
    public static function negocios()
    {
        return Cyber::where('activo', true)->orderBy('nombre')->get()->filter(fn ($c) => self::habilitados($c) !== [])->values();
    }

    /** Recicladora con la que se trabaja en esta petición (se calcula una vez por petición). */
    public static function negocio(): ?Cyber
    {
        if (self::$fijo) {
            return self::$fijo;
        }
        $attrs = request()->attributes;
        if ($attrs->has('reciclaje.negocio')) {
            return $attrs->get('reciclaje.negocio');
        }
        $u = auth()->user();
        $c = null;
        if ($u?->esAdmin()) {
            $lista = self::negocios();
            $c = $lista->firstWhere('id', (int) session('reciclaje_negocio')) ?? $lista->first();
        } elseif ($u?->esCyber()) {
            $c = $u->cyber;
        }
        $c = $c && $c->activo && self::habilitados($c) ? $c : null;
        $attrs->set('reciclaje.negocio', $c);

        return $c;
    }

    /** Fija el negocio a mano (importación, pruebas, comandos). */
    public static function usar(?Cyber $c): void
    {
        self::$fijo = $c;
    }

    public static function negocioId(): int
    {
        return (int) (self::negocio()?->id ?? 0);
    }

    /** ¿El usuario actual puede usar este módulo de reciclaje? */
    public static function puede(string $modulo): bool
    {
        $c = self::negocio();
        $u = auth()->user();
        if (!$c || !$u || !in_array($modulo, self::habilitados($c), true)) {
            return false;
        }

        return $u->esAdmin() || ($u->esCyber() && (int) $u->cyber_id === (int) $c->id && $u->tienePermiso($modulo));
    }

    /** Borrar y otras acciones delicadas: administrador del sistema o encargado de la recicladora. */
    public static function esJefe(): bool
    {
        $u = auth()->user();

        return (bool) ($u?->esAdmin() || ($u?->esEncargado() && (int) $u->cyber_id === self::negocioId()));
    }

    /** Prefijo de lotes y códigos (el código del negocio; REI para la recicladora original). */
    public static function prefijo(): string
    {
        $c = self::negocio();

        return $c?->codigo ? mb_strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $c->codigo)) : 'REC';
    }

    /** Nombre del encargado de la recicladora (sale en las etiquetas). */
    public static function encargado(): string
    {
        $id = self::negocioId();

        return (string) (\App\Models\User::where('cyber_id', $id)->where('rol', 'cyber')->whereNull('encargado_id')->orderBy('id')->value('name') ?? '');
    }

    /** Ruta absoluta de un archivo guardado del negocio (logos de documentos). */
    public static function rutaArchivo(?string $rel): string
    {
        $rel = ltrim((string) $rel, '/');

        return $rel !== '' && !str_contains($rel, '..') ? Storage::disk('local')->path($rel) : '/nonexistent';
    }

    /** Imagen incrustada (data:) para pantallas y PDF: Chromium no carga archivos sueltos. */
    public static function imagenData(?string $rel): ?string
    {
        $ruta = self::rutaArchivo($rel);
        if (!$rel || !is_file($ruta) || filesize($ruta) > 4 * 1024 * 1024) {
            return null;
        }
        $mime = mime_content_type($ruta) ?: 'image/png';
        if (!str_starts_with($mime, 'image/')) {
            return null;
        }

        return 'data:'.$mime.';base64,'.base64_encode((string) file_get_contents($ruta));
    }
}
