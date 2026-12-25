<?php

namespace App\Support;

use App\Models\Cyber;
use App\Models\Iglesia\Campo;
use App\Models\Iglesia\Clase;
use App\Models\Iglesia\Perfil;

/**
 * Módulos para iglesias evangélicas dentro de MiCV.
 *
 * Cada iglesia (la «iglesia madre») es un negocio (Cyber). El administrador le activa los módulos y el encargado
 * da permiso a su personal módulo por módulo. Los campos son iglesias administradas bajo la iglesia madre:
 * un usuario asignado a un campo ve y toca solo lo de su campo.
 */
class Iglesia
{
    /** Módulos que se pueden activar (clave = permiso). */
    public const MODULOS = [
        'igl_miembros' => 'Membresía: fichas e historial',
        'igl_directivas' => 'Directivas y cargos (pastor, diáconos…)',
        'igl_campos' => 'Campos (iglesias bajo la iglesia madre)',
        'igl_finanzas' => 'Diezmos, ofrendas y donaciones',
        'igl_ceremonias' => 'Bautismos, presentaciones y matrimonios',
        'igl_ninos' => 'Niños y maestros',
        'igl_documentos' => 'Cartas y certificados',
        'igl_actas' => 'Actas de reuniones',
        'igl_afiches' => 'Afiches y publicaciones',
        'igl_cumpleanos' => 'Cumpleaños de miembros',
        'igl_reportes' => 'Reportes y exportaciones',
        'igl_perfil' => 'Datos, logo y firmas de la iglesia',
    ];

    /** Menú: [módulo, id de la página, ruta, ícono, etiqueta]. */
    public const MENU = [
        ['igl_miembros', 'igl-miembros', 'iglesia.miembros.index', 'users-round', 'Miembros'],
        ['igl_directivas', 'igl-directivas', 'iglesia.directivas.index', 'network', 'Directivas y cargos'],
        ['igl_campos', 'igl-campos', 'iglesia.campos.index', 'map-pinned', 'Campos'],
        ['igl_finanzas', 'igl-finanzas', 'iglesia.finanzas.index', 'hand-coins', 'Diezmos y ofrendas'],
        ['igl_ceremonias', 'igl-ceremonias', 'iglesia.ceremonias.index', 'droplets', 'Bautismos y ceremonias'],
        ['igl_ninos', 'igl-ninos', 'iglesia.ninos.index', 'baby', 'Niños y maestros'],
        ['igl_documentos', 'igl-documentos', 'iglesia.documentos.index', 'award', 'Cartas y certificados'],
        ['igl_actas', 'igl-actas', 'iglesia.actas.index', 'notebook-pen', 'Actas de reuniones'],
        ['igl_afiches', 'igl-afiches', 'iglesia.afiches.index', 'megaphone', 'Afiches y publicaciones'],
        ['igl_cumpleanos', 'igl-cumpleanos', 'iglesia.cumpleanos', 'cake', 'Cumpleaños'],
        ['igl_reportes', 'igl-reportes', 'iglesia.reportes', 'chart-column', 'Reportes'],
        ['igl_perfil', 'igl-perfil', 'iglesia.perfil', 'church', 'Datos de la iglesia'],
    ];

    public const ESTADOS = [
        'catecumeno' => 'Catecúmeno', 'activo' => 'Activo', 'pasivo' => 'Pasivo', 'trasladado' => 'Trasladado', 'fallecido' => 'Fallecido',
    ];

    /** Hechos de la vida del miembro: [etiqueta, ícono, estado en que queda (null = no cambia)]. */
    public const HECHOS = [
        'conversion' => ['Aceptó a Cristo', 'heart', null],
        'catecumeno' => ['Entró a catecúmenos', 'book-open', 'catecumeno'],
        'bautismo' => ['Bautismo en agua', 'droplets', 'activo'],
        'espiritu_santo' => ['Bautismo del Espíritu Santo', 'flame', null],
        'ingreso' => ['Recibido como miembro', 'user-check', 'activo'],
        'descarrio' => ['Se descarrió', 'trending-down', 'pasivo'],
        'reconciliacion' => ['Se reconcilió', 'refresh-cw', 'activo'],
        'disciplina' => ['En disciplina', 'shield-alert', 'pasivo'],
        'pasivo' => ['Pasó a pasivo', 'moon', 'pasivo'],
        'activo' => ['Volvió a activo', 'sun', 'activo'],
        'traslado_entrada' => ['Llegó con carta de traslado', 'log-in', 'activo'],
        'traslado_salida' => ['Se trasladó a otra iglesia', 'log-out', 'trasladado'],
        'campo' => ['Cambio de campo', 'map-pinned', null],
        'cargo' => ['Cargo o directiva', 'network', null],
        'matrimonio' => ['Matrimonio', 'gem', null],
        'fallecimiento' => ['Partió con el Señor', 'flower-2', 'fallecido'],
        'nota' => ['Nota pastoral', 'sticky-note', null],
    ];

    public const CARGOS = ['Pastor', 'Pastora', 'Co-pastor', 'Obrero', 'Obrera', 'Anciano', 'Diácono', 'Diaconisa', 'Evangelista', 'Misionero', 'Maestro', 'Maestra', 'Líder de alabanza', 'Ujier', 'Secretario general', 'Tesorero general'];

    public const CARGOS_DIRECTIVA = ['Presidente', 'Vicepresidente', 'Secretario', 'Prosecretario', 'Tesorero', 'Protesorero', 'Fiscal', 'Primer vocal', 'Segundo vocal', 'Tercer vocal', 'Consejero', 'Coordinador'];

    public const DIRECTIVAS = [
        'general' => 'Junta directiva', 'damas' => 'Damas', 'caballeros' => 'Caballeros', 'jovenes' => 'Jóvenes', 'adolescentes' => 'Adolescentes',
        'escuela' => 'Escuela dominical', 'evangelismo' => 'Evangelismo', 'misiones' => 'Misiones', 'diaconos' => 'Diáconos',
        'alabanza' => 'Alabanza', 'oracion' => 'Oración e intercesión', 'construccion' => 'Construcción', 'social' => 'Obra social', 'otra' => 'Otra',
    ];

    /** Negocio fijado a mano (comandos y pruebas). */
    private static ?Cyber $fijo = null;

    public static function esModulo(string $clave): bool
    {
        return isset(self::MODULOS[$clave]);
    }

    public static function habilitados(?Cyber $c): array
    {
        return $c ? array_values(array_intersect(array_keys(self::MODULOS), (array) ($c->modulos ?? []))) : [];
    }

    public static function negocios()
    {
        return Cyber::where('activo', true)->orderBy('nombre')->get()->filter(fn ($c) => self::habilitados($c) !== [])->values();
    }

    /** Iglesia con la que se trabaja en esta petición. */
    public static function negocio(): ?Cyber
    {
        if (self::$fijo) {
            return self::$fijo;
        }
        $attrs = request()->attributes;
        if ($attrs->has('iglesia.negocio')) {
            return $attrs->get('iglesia.negocio');
        }
        $u = auth()->user();
        $c = null;
        if ($u?->esAdmin()) {
            $lista = self::negocios();
            $c = $lista->firstWhere('id', (int) session('iglesia_negocio')) ?? $lista->first();
        } elseif ($u?->esCyber()) {
            $c = $u->cyber;
        }
        $c = $c && $c->activo && self::habilitados($c) ? $c : null;
        $attrs->set('iglesia.negocio', $c);

        return $c;
    }

    public static function usar(?Cyber $c): void
    {
        self::$fijo = $c;
    }

    public static function negocioId(): int
    {
        return (int) (self::negocio()?->id ?? 0);
    }

    /** Campo al que está limitado el usuario (null = toda la iglesia). */
    public static function campoFijo(): ?int
    {
        $u = auth()->user();

        return $u && $u->esCyber() && $u->iglesia_campo_id ? (int) $u->iglesia_campo_id : null;
    }

    public static function puede(string $modulo): bool
    {
        $c = self::negocio();
        $u = auth()->user();
        if (!$c || !$u || !in_array($modulo, self::habilitados($c), true)) {
            return false;
        }
        // Los campos y los datos de la iglesia los administra solo la iglesia madre.
        if (self::campoFijo() && in_array($modulo, ['igl_campos', 'igl_perfil'], true)) {
            return false;
        }

        return $u->esAdmin() || ($u->esCyber() && (int) $u->cyber_id === (int) $c->id && $u->tienePermiso($modulo));
    }

    /** Borrar, anular y ver notas pastorales: administrador del sistema o encargado de la iglesia. */
    public static function esJefe(): bool
    {
        $u = auth()->user();

        return (bool) ($u?->esAdmin() || ($u?->esEncargado() && (int) $u->cyber_id === self::negocioId() && !self::campoFijo()));
    }

    /** Maestro: su único módulo de personas es «Niños», así que ve solo las clases que tiene asignadas. */
    public static function soloSusClases(): bool
    {
        return !self::esJefe() && !self::puede('igl_miembros');
    }

    public static function perfil(): Perfil
    {
        $attrs = request()->attributes;
        $id = self::negocioId();
        $p = $attrs->get('iglesia.perfil');
        if (!$p || (int) $p->cyber_id !== $id) {
            $p = Perfil::de(self::negocio());
            $attrs->set('iglesia.perfil', $p);
        }

        return $p;
    }

    /** Campos que el usuario puede elegir (vacío si es usuario de un campo). */
    public static function campos()
    {
        return self::campoFijo() ? collect() : Campo::orderBy('nombre')->get();
    }

    /** Menú de la iglesia (vacío si el usuario no tiene ningún módulo). */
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
        array_unshift($hijos, ['id' => 'igl-inicio', 'url' => route('iglesia.inicio'), 'icon' => 'church', 'label' => 'Panel de la iglesia']);

        return ['id' => 'iglesia', 'icon' => 'church', 'label' => 'Iglesia', 'hijos' => $hijos];
    }
}
