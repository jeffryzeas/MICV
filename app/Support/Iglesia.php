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
        'igl_ninos' => 'Niños, clases y maestros',
        'igl_asistencia' => 'Asistencia dominical',
        'igl_roles' => 'Privilegios y rol de aseo',
        'igl_directivas' => 'Directivas y cargos (diáconos, líderes…)',
        'igl_campos' => 'Campos (iglesias bajo la iglesia madre)',
        'igl_finanzas' => 'Diezmos, ofrendas, donaciones y gastos',
        'igl_recaudos' => 'Recaudos con meta y cuotas',
        'igl_inventario' => 'Inventario de bienes',
        'igl_ceremonias' => 'Bautismos, presentaciones y matrimonios',
        'igl_documentos' => 'Cartas y certificados',
        'igl_actas' => 'Actas de reuniones',
        'igl_afiches' => 'Afiches y publicaciones',
        'igl_cumpleanos' => 'Cumpleaños de miembros',
        'igl_reportes' => 'Reportes y exportaciones',
        'igl_perfil' => 'Datos de la iglesia y pastor',
    ];

    /** Menú: [módulo, id de la página, ruta, ícono, etiqueta, sección]. */
    public const MENU = [
        ['igl_miembros', 'igl-miembros', 'iglesia.miembros.index', 'users-round', 'Miembros', 'Personas'],
        ['igl_ninos', 'igl-ninos', 'iglesia.ninos.index', 'baby', 'Niños', 'Personas'],
        ['igl_ninos', 'igl-clases', 'iglesia.clases.index', 'school', 'Clases y maestros', 'Personas'],
        ['igl_cumpleanos', 'igl-cumpleanos', 'iglesia.cumpleanos', 'cake', 'Cumpleaños', 'Personas'],
        ['igl_asistencia', 'igl-asistencia', 'iglesia.asistencia.index', 'clipboard-check', 'Asistencia dominical', 'Cada domingo'],
        ['igl_roles', 'igl-privilegios', 'iglesia.privilegios.index', 'mic-vocal', 'Privilegios', 'Cada domingo'],
        ['igl_roles', 'igl-aseo', 'iglesia.aseo.index', 'spray-can', 'Rol de aseo', 'Cada domingo'],
        ['igl_directivas', 'igl-directivas', 'iglesia.directivas.index', 'network', 'Directivas y cargos', 'Organización'],
        ['igl_campos', 'igl-campos', 'iglesia.campos.index', 'map-pinned', 'Campos', 'Organización'],
        ['igl_actas', 'igl-actas', 'iglesia.actas.index', 'notebook-pen', 'Actas de reuniones', 'Organización'],
        ['igl_finanzas', 'igl-finanzas', 'iglesia.finanzas.index', 'hand-coins', 'Diezmos, ofrendas y gastos', 'Dinero y bienes'],
        ['igl_recaudos', 'igl-recaudos', 'iglesia.recaudos.index', 'piggy-bank', 'Recaudos', 'Dinero y bienes'],
        ['igl_inventario', 'igl-inventario', 'iglesia.inventario.index', 'armchair', 'Inventario', 'Dinero y bienes'],
        ['igl_ceremonias', 'igl-ceremonias', 'iglesia.ceremonias.index', 'droplets', 'Bautismos y ceremonias', 'Documentos'],
        ['igl_documentos', 'igl-documentos', 'iglesia.documentos.index', 'award', 'Cartas y certificados', 'Documentos'],
        ['igl_afiches', 'igl-afiches', 'iglesia.afiches.index', 'megaphone', 'Afiches y publicaciones', 'Documentos'],
        ['igl_reportes', 'igl-reportes', 'iglesia.reportes', 'chart-column', 'Reportes', 'Administración'],
        ['igl_perfil', 'igl-perfil', 'iglesia.perfil', 'church', 'Datos de la iglesia', 'Administración'],
    ];

    /** Lo que puede usar el presidente de una directiva: solo lo de la suya. */
    public const DE_DIRECTIVA = ['igl_directivas', 'igl_finanzas', 'igl_recaudos', 'igl_actas'];

    public const ESTADOS = [
        'activo' => 'Activo', 'catecumeno' => 'Catecúmeno', 'pasivo' => 'Pasivo', 'amigo' => 'Amigo', 'trasladado' => 'Trasladado', 'fallecido' => 'Fallecido',
    ];

    /** Qué significa cada estado, para quien registra. */
    public const ESTADOS_AYUDA = [
        'activo' => 'Bautizado en agua y en comunión.',
        'catecumeno' => 'Aceptó a Cristo y se prepara para el bautismo.',
        'pasivo' => 'Es evangélico, pero no está casado o no está bautizado.',
        'amigo' => 'Todavía no se ha reconciliado con el Señor. Ej: la esposa de un miembro.',
    ];

    public const ESTADO_CIVIL = ['Soltero(a)', 'Casado(a)', 'Unión libre', 'Divorciado(a)', 'Viudo(a)'];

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
        'amigo' => ['Se registró como amigo', 'hand-heart', 'amigo'],
        'fallecimiento' => ['Partió con el Señor', 'flower-2', 'fallecido'],
        'nota' => ['Nota pastoral', 'sticky-note', null],
    ];

    public const CARGOS = ['Pastor', 'Pastora', 'Co-pastor', 'Obrero', 'Obrera', 'Anciano', 'Diácono', 'Diaconisa', 'Evangelista', 'Misionero', 'Maestro', 'Maestra', 'Líder de alabanza', 'Ujier', 'Secretario general', 'Tesorero general'];

    public const CARGOS_DIRECTIVA = ['Presidente', 'Vicepresidente', 'Secretario', 'Prosecretario', 'Tesorero', 'Protesorero', 'Fiscal', 'Primer vocal', 'Segundo vocal', 'Tercer vocal', 'Consejero', 'Coordinador'];

    /** Nombres que se sugieren al escribir. */
    public const DIRECTIVAS = ['Junta directiva', 'Damas', 'Caballeros', 'Jóvenes', 'Adolescentes', 'Escuela dominical', 'Evangelismo', 'Misiones', 'Diáconos', 'Alabanza', 'Intercesión', 'Construcción', 'Obra social'];

    public const MISIONES = ['Iglesia de las Asambleas de Dios', 'Iglesia de Dios', 'Iglesia Apostólica de la Fe en Cristo Jesús', 'Iglesia del Nazareno', 'Iglesia Pentecostal Unida', 'Misión Cristiana', 'Convención Bautista', 'Iglesia Cuadrangular', 'Ministerio independiente'];

    public const PRIVILEGIOS = ['Bienvenida', 'Oración inicial', 'Dirección del culto', 'Lectura bíblica', 'Alabanza', 'Canto especial', 'Escuela dominical', 'Ofrendas', 'Mensaje', 'Oración final', 'Sonido', 'Ujier'];

    public const ASEO = ['Templo', 'Baños', 'Patio y entrada', 'Aula de niños', 'Altar y flores', 'Sillas'];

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

    /** Directiva a la que está limitado el usuario (su presidente). */
    public static function directivaFija(): ?int
    {
        $u = auth()->user();

        return $u && $u->esCyber() && $u->iglesia_directiva_id ? (int) $u->iglesia_directiva_id : null;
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

        if (self::directivaFija() && !in_array($modulo, self::DE_DIRECTIVA, true)) {
            return false;
        }

        return $u->esAdmin() || ($u->esCyber() && (int) $u->cyber_id === (int) $c->id && $u->tienePermiso($modulo));
    }

    /** Borrar, anular y ver notas pastorales: administrador del sistema o encargado de la iglesia. */
    public static function esJefe(): bool
    {
        $u = auth()->user();

        return (bool) ($u?->esAdmin() || ($u?->esEncargado() && (int) $u->cyber_id === self::negocioId() && !self::campoFijo() && !self::directivaFija()));
    }

    /** Maestro: su único módulo de personas es «Niños», así que ve solo las clases que tiene asignadas. */
    public static function soloSusClases(): bool
    {
        return !self::esJefe() && !self::puede('igl_miembros') && !self::puede('igl_asistencia');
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
        return self::campoFijo() || self::directivaFija() ? collect() : Campo::orderBy('nombre')->get();
    }

    /** Nombre de la iglesia a la que pertenece un registro (la madre si no es de un campo). */
    public static function nombreDe($m): string
    {
        return $m?->campo?->nombre ?? self::perfil()->nombreIglesia();
    }

    /** Próximo domingo (hoy, si hoy es domingo). */
    public static function domingo(): \Illuminate\Support\Carbon
    {
        $h = \App\Services\Cumpleanos::ahora()->startOfDay();

        return \Illuminate\Support\Carbon::parse(($h->isSunday() ? $h : $h->copy()->next('Sunday'))->toDateString());
    }

    /** Menú de la iglesia (vacío si el usuario no tiene ningún módulo). */
    public static function menu(): ?array
    {
        if (!self::negocio()) {
            return null;
        }
        $hijos = [];
        $ultima = null;
        foreach (self::MENU as [$mod, $id, $ruta, $icono, $etiqueta, $seccion]) {
            if (self::puede($mod)) {
                $hijos[] = ['id' => $id, 'url' => route($ruta), 'icon' => $icono, 'label' => $etiqueta] + ($seccion !== $ultima ? ['seccion' => $seccion] : []);
                $ultima = $seccion;
            }
        }
        if (!$hijos) {
            return null;
        }
        array_unshift($hijos, ['id' => 'igl-inicio', 'url' => route('iglesia.inicio'), 'icon' => 'church', 'label' => 'Panel de la iglesia']);

        return ['id' => 'iglesia', 'icon' => 'church', 'label' => 'Iglesia', 'hijos' => $hijos];
    }
}
