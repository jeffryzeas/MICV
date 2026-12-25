<?php

namespace App\Services\WhatsApp;

/**
 * Plantillas listas para mandar a revisión de Meta con un clic.
 * Escritas según lo que Meta pide: motivo claro, sin empezar ni terminar en variable, con ejemplos reales
 * y con «BAJA» en las que son promoción.
 */
class PlantillasSugeridas
{
    private const BAJA = 'Responda BAJA para no recibir más mensajes';

    /** @return array<string, array{titulo:string, para:string, icono:string, datos:array}> */
    public static function todas(): array
    {
        $p = fn (string $titulo, string $para, string $icono, string $nombre, string $categoria, string $cuerpo, array $variables, array $ejemplos, array $respuestas = [], ?string $pie = null) => [
            'titulo' => $titulo, 'para' => $para, 'icono' => $icono,
            'datos' => ['nombre' => $nombre, 'idioma' => 'es', 'categoria' => $categoria, 'encabezado' => 'NONE', 'cuerpo' => $cuerpo, 'pie' => $pie,
                'variables' => $variables, 'ejemplos' => $ejemplos, 'respuestas' => $respuestas],
        ];

        return [
            'datos' => $p('Faltan datos', 'Pedirle al cliente lo que falta para terminar su CV.', 'clipboard-list', 'micv_faltan_datos', 'UTILITY',
                'Hola {{1}}, {{2}}. Para terminar su currículum en {{3}} nos hace falta este dato: {{4}}. Puede enviárnoslo respondiendo a este mensaje.',
                [1 => 'primer_nombre', 2 => 'saludo', 3 => 'negocio', 4 => 'libre'], [1 => 'Ana', 2 => 'buenas tardes', 3 => 'Mi CV', 4 => 'su número de cédula']),
            'trabajo' => $p('Trabajo listo', 'Avisar que ya puede recoger o recibir su trabajo.', 'package-check', 'micv_trabajo_listo', 'UTILITY',
                'Hola {{1}}, {{2}}. Su trabajo «{{3}}» ya está listo en {{4}}. Puede pasar a recogerlo o pedir que se lo enviemos por este chat.',
                [1 => 'primer_nombre', 2 => 'saludo', 3 => 'libre', 4 => 'negocio'], [1 => 'Ana', 2 => 'buenos días', 3 => 'Impresión de currículum', 4 => 'Mi CV'], ['Envíelo por aquí', 'Paso a recogerlo']),
            'cita' => $p('Recordatorio de cita', 'Recordar día y hora, con botones para confirmar.', 'calendar-check', 'micv_recordatorio_cita', 'UTILITY',
                'Hola {{1}}, {{2}}. Le recordamos su cita en {{3}} para el {{4}}. ¿Nos confirma su asistencia?',
                [1 => 'primer_nombre', 2 => 'saludo', 3 => 'negocio', 4 => 'libre'], [1 => 'Ana', 2 => 'buenas tardes', 3 => 'Mi CV', 4 => 'viernes 15 a las 2:00 p. m.'], ['Confirmo', 'Cambiar la fecha']),
            'saldo' => $p('Saldo pendiente', 'Cobro amable de un saldo.', 'wallet', 'micv_saldo_pendiente', 'UTILITY',
                'Hola {{1}}, {{2}}. Le recordamos que tiene un saldo pendiente de {{3}} en {{4}} por el servicio que le brindamos. Si ya lo canceló, no tome en cuenta este mensaje.',
                [1 => 'primer_nombre', 2 => 'saludo', 3 => 'libre', 4 => 'negocio'], [1 => 'Ana', 2 => 'buenos días', 3 => '₡5.000', 4 => 'Mi CV']),
            'pago' => $p('Pago recibido', 'Confirmar que el pago llegó.', 'badge-check', 'micv_pago_recibido', 'UTILITY',
                'Hola {{1}}, recibimos su pago de {{2}} por {{3}}. Muchas gracias por confiar en {{4}}. Si necesita su comprobante, pídalo por este chat.',
                [1 => 'primer_nombre', 2 => 'libre', 3 => 'libre', 4 => 'negocio'], [1 => 'Ana', 2 => '₡5.000', 3 => 'su currículum', 4 => 'Mi CV']),
            'vacante' => $p('Vacante para el cliente', 'Contarle de un empleo que calza con su perfil.', 'briefcase', 'micv_vacante', 'MARKETING',
                'Hola {{1}}, {{2}}. En {{3}} vimos una vacante que puede interesarle: {{4}}. ¿Quiere que le demos los detalles?',
                [1 => 'primer_nombre', 2 => 'saludo', 3 => 'negocio', 4 => 'libre'], [1 => 'Ana', 2 => 'buenos días', 3 => 'Mi CV', 4 => 'cajera de supermercado en Cartago'], ['Sí, me interesa', 'No, gracias'], self::BAJA),
            'actualizar' => $p('Actualizar el CV', 'Invitar a poner el currículum al día.', 'file-pen-line', 'micv_actualizar_cv', 'MARKETING',
                'Hola {{1}}, {{2}}. Hace un tiempo hicimos su currículum en {{3}}. Si cambió de trabajo, estudió algo nuevo o tiene otro teléfono, con gusto se lo ponemos al día.',
                [1 => 'primer_nombre', 2 => 'saludo', 3 => 'negocio'], [1 => 'Ana', 2 => 'buenas tardes', 3 => 'Mi CV'], ['Quiero actualizarlo', 'Por ahora no'], self::BAJA),
            'opinion' => $p('Pedir su opinión', 'Preguntar cómo le fue después de atenderlo.', 'star', 'micv_opinion', 'MARKETING',
                'Hola {{1}}, gracias por preferir {{2}}. ¿Cómo le pareció nuestra atención? Su opinión nos ayuda a mejorar.',
                [1 => 'primer_nombre', 2 => 'negocio'], [1 => 'Ana', 2 => 'Mi CV'], ['Muy buena', 'Regular', 'Puede mejorar'], self::BAJA),
        ];
    }
}
