<?php

namespace App\Support;

use App\Models\Configuracion;
use App\Models\User;

/** Catálogo de Herramientas PDF y reglas de acceso. */
class HerramientasPdf
{
    public const GRUPOS = [
        'convertir' => ['Convertir', 'Pase documentos entre PDF, Word e imágenes'],
        'organizar' => ['Organizar', 'Ordene, quite, gire, una o separe páginas'],
        'editar' => ['Editar y firmar', 'Escriba, firme, tape o marque sobre el PDF'],
        'optimizar' => ['Optimizar y proteger', 'Reduzca el peso, numere y ponga contraseña'],
    ];

    /**
     * clave => [titulo, descripcion, icono lucide, grupo, acepta (pdf|imagen|office), multiple, minimo, operacion del motor | editor:modo, color]
     */
    public const LISTA = [
        'pdf-a-word' => ['PDF a Word', 'Convierta un PDF en un documento de Word editable, con texto, tablas e imágenes.', 'file-type', 'convertir', 'pdf', false, 1, 'pdf_a_word', 'azul'],
        'word-a-pdf' => ['Word a PDF', 'Pase documentos de Word, Excel, PowerPoint o texto a PDF, tal como se ven.', 'file-output', 'convertir', 'office', true, 1, 'word_a_pdf', 'azul'],
        'imagen-a-pdf' => ['Imagen a PDF (HD)', 'Junte fotos y escaneos en un PDF sin perder calidad. Respeta la orientación de la foto.', 'image-up', 'convertir', 'imagen', true, 1, 'imagenes_a_pdf', 'verde'],
        'pdf-a-imagen' => ['PDF a imagen', 'Saque cada página como JPG o PNG en alta resolución (hasta 600 ppp).', 'images', 'convertir', 'pdf', false, 1, 'pdf_a_imagenes', 'verde'],
        'editor' => ['Editor de PDF', 'Todo en uno: ordene, gire, quite páginas, escriba, firme, ponga imágenes y tape texto.', 'file-pen-line', 'editar', 'pdf', true, 1, 'editor:editar', 'oro'],
        'firmar' => ['Firmar PDF', 'Dibuje su firma, escríbala o súbala como imagen y colóquela donde quiera.', 'signature', 'editar', 'pdf', true, 1, 'editor:firmar', 'oro'],
        'ordenar' => ['Ordenar páginas', 'Arrastre las páginas al orden que necesita y descargue el PDF nuevo.', 'arrow-down-up', 'organizar', 'pdf', true, 1, 'editor:paginas', 'morado'],
        'eliminar-paginas' => ['Eliminar páginas', 'Toque las páginas que sobran para quitarlas del documento.', 'file-minus-2', 'organizar', 'pdf', true, 1, 'editor:paginas', 'morado'],
        'rotar' => ['Rotar páginas', 'Gire una página o todas de 90 en 90 grados.', 'rotate-cw', 'organizar', 'pdf', true, 1, 'editor:paginas', 'morado'],
        'unir' => ['Unir PDF', 'Junte varios PDF en uno solo, en el orden que elija.', 'combine', 'organizar', 'pdf', true, 2, 'unir', 'morado'],
        'dividir' => ['Dividir PDF', 'Separe un PDF en partes: cada cierta cantidad de páginas o por rangos.', 'split', 'organizar', 'pdf', false, 1, 'dividir', 'morado'],
        'comprimir' => ['Comprimir PDF', 'Reduzca el peso del PDF para enviarlo por correo o WhatsApp.', 'minimize-2', 'optimizar', 'pdf', false, 1, 'comprimir', 'rojo'],
        'marca-agua' => ['Marca de agua', 'Ponga un texto como «COPIA» o «CONFIDENCIAL» sobre las páginas.', 'stamp', 'optimizar', 'pdf', false, 1, 'marca_agua', 'rojo'],
        'numerar' => ['Numerar páginas', 'Agregue el número de página donde prefiera, como «Página 1 de 5».', 'list-ordered', 'optimizar', 'pdf', false, 1, 'numerar', 'rojo'],
        'proteger' => ['Proteger con contraseña', 'Ponga una contraseña para abrir el PDF y limite copiar o editar.', 'lock', 'optimizar', 'pdf', false, 1, 'proteger', 'gris'],
        'desproteger' => ['Quitar contraseña', 'Quite la contraseña de un PDF del que usted conoce la clave.', 'lock-open', 'optimizar', 'pdf', false, 1, 'desproteger', 'gris'],
    ];

    /** Opciones que cada herramienta acepta (el motor vuelve a validarlas). */
    public const OPCIONES = [
        'pdf-a-word' => ['paginas'],
        'word-a-pdf' => ['unir'],
        'imagen-a-pdf' => ['tamano', 'orientacion', 'margen'],
        'pdf-a-imagen' => ['formato', 'dpi', 'paginas', 'calidad'],
        'unir' => [],
        'dividir' => ['modo', 'cada', 'rangos'],
        'comprimir' => ['nivel'],
        'marca-agua' => ['texto', 'opacidad', 'color', 'estilo', 'tamano', 'paginas'],
        'numerar' => ['posicion', 'formato', 'inicio', 'tamano', 'color', 'paginas'],
        'proteger' => ['nueva_clave', 'permitir_imprimir', 'permitir_copiar', 'permitir_editar'],
        'desproteger' => ['clave'],
    ];

    public const EXTENSIONES = [
        'pdf' => ['pdf'],
        'imagen' => ['jpg', 'jpeg', 'png', 'webp', 'gif', 'bmp', 'tif', 'tiff'],
        'office' => ['doc', 'docx', 'odt', 'rtf', 'txt', 'xls', 'xlsx', 'ods', 'ppt', 'pptx', 'odp'],
    ];

    public static function existe(string $clave): bool
    {
        return isset(self::LISTA[$clave]);
    }

    /** @return array{clave:string,titulo:string,descripcion:string,icono:string,grupo:string,acepta:string,multiple:bool,minimo:int,operacion:string,color:string,editor:?string,extensiones:array} */
    public static function datos(string $clave): array
    {
        [$t, $d, $i, $g, $a, $m, $min, $op, $c] = self::LISTA[$clave];

        return [
            'clave' => $clave, 'titulo' => $t, 'descripcion' => $d, 'icono' => $i, 'grupo' => $g,
            'acepta' => $a, 'multiple' => $m, 'minimo' => $min, 'operacion' => $op, 'color' => $c,
            'editor' => str_starts_with($op, 'editor:') ? substr($op, 7) : null,
            'extensiones' => self::EXTENSIONES[$a],
        ];
    }

    public static function todas(): array
    {
        return array_map(fn ($k) => self::datos($k), array_keys(self::LISTA));
    }

    /** El admin siempre; negocios y clientes solo si el admin lo habilitó. */
    public static function puedeUsar(?User $u): bool
    {
        if (!$u) {
            return false;
        }
        if ($u->esAdmin()) {
            return true;
        }
        $conf = Configuracion::actualSegura();
        if ($u->esCliente()) {
            return (bool) $conf?->pdf_clientes;
        }

        return (bool) $conf?->pdf_negocios && $u->tienePermiso('pdf');
    }
}
