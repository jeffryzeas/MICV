<?php
namespace App\Support;
class Negocios
{
    public const TIPOS = ['cyber'=>'Cyber y servicios digitales','comercio'=>'Comercio general','tienda'=>'Tienda / minorista','servicios'=>'Servicios profesionales','contabilidad'=>'Despacho contable','empresa'=>'Empresa','reciclaje'=>'Recicladora / gestión de residuos','iglesia'=>'Iglesia evangélica','independiente'=>'Profesional independiente','otro'=>'Otro negocio'];
    public const MODULOS = ['clientes'=>'Clientes','cv'=>'Currículums','pos'=>'Punto de venta','contabilidad'=>'Ingresos y gastos','chat'=>'Centro de mensajes','correos'=>'Correos de clientes','documentos'=>'Documentos e impresión','fotos'=>'Fotos y fondo','tarjetas'=>'Tarjetas','cartas'=>'Cartas','autoservicio'=>'Autoservicio','notas'=>'Notas','pdf'=>'Herramientas PDF','nasa'=>'NASA'];
    /** Los que cualquier negocio trae de entrada, use lo que use (se pueden quitar uno por uno). */
    public const COMUNES = ['notas','pdf','nasa'];
    public const PERFILES = ['integral'=>'Todos los módulos','pos'=>'Solo punto de venta','contabilidad'=>'Solo ingresos y gastos','pos_contabilidad'=>'POS y contabilidad','reciclaje'=>'Solo módulos de reciclaje','iglesia'=>'Iglesia','personalizado'=>'Elegir módulos'];
    public const ZONAS = ['NI'=>'America/Managua','CR'=>'America/Costa_Rica','HN'=>'America/Tegucigalpa','SV'=>'America/El_Salvador','GT'=>'America/Guatemala','MX'=>'America/Mexico_City','CO'=>'America/Bogota','PA'=>'America/Panama','DO'=>'America/Santo_Domingo','CU'=>'America/Havana','VE'=>'America/Caracas','EC'=>'America/Guayaquil','PE'=>'America/Lima','BO'=>'America/La_Paz','CL'=>'America/Santiago','AR'=>'America/Argentina/Buenos_Aires','UY'=>'America/Montevideo','PY'=>'America/Asuncion','ES'=>'Europe/Madrid','US'=>'America/New_York'];
    public static function modulos(string $perfil, array $elegidos = []): array
    {
        $m = match($perfil) { 'reciclaje'=>self::COMUNES, 'iglesia'=>['clientes','cv','cartas','documentos',...self::COMUNES], 'pos'=>['pos','clientes',...self::COMUNES], 'contabilidad'=>['contabilidad',...self::COMUNES], 'pos_contabilidad'=>['pos','clientes','contabilidad',...self::COMUNES], 'personalizado'=>$elegidos, default=>array_keys(self::MODULOS) };
        if (array_intersect($m, ['cv','tarjetas','cartas','correos','autoservicio'])) $m[]='clientes';
        return array_values(array_unique(array_intersect(array_keys(self::MODULOS),$m)));
    }
    /** Módulos de un giro (reciclaje, iglesia): se activan uno por uno y nunca vienen «todos» por defecto. */
    public static function especial(string $m): bool
    {
        return Reciclaje::esModulo($m) || Iglesia::esModulo($m);
    }
    public static function moduloPermiso(string $permiso): ?string
    {
        if (self::especial($permiso)) return $permiso; // cada módulo de reciclaje o de iglesia es su propio permiso
        $m = explode('.', $permiso)[0];
        return isset(self::MODULOS[$m]) ? $m : null;
    }
}
