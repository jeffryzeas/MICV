<?php

namespace App\Services\Iglesia;

use App\Models\Iglesia\Ceremonia;
use App\Models\Iglesia\Directiva;
use App\Models\Iglesia\Documento;
use App\Models\Iglesia\Miembro;
use App\Models\Iglesia\Perfil;
use App\Support\Archivos;
use App\Support\Iglesia;
use Illuminate\Support\Carbon;

/** Cartas y certificados: redacta el texto, guarda una copia fija y arma la hoja con su código de validación. */
class Emisor
{
    /** tipo => [nombre, ícono, de qué sale (miembro|ceremonia|directiva|libre), certificado, prefijo, título impreso] */
    public const TIPOS = [
        'cert_bautismo' => ['Certificado de bautismo', 'droplets', 'bautismo', true, 'CB', 'Certificado de Bautismo'],
        'cert_presentacion' => ['Certificado de presentación de niño', 'baby', 'presentacion', true, 'CP', 'Certificado de Presentación'],
        'cert_matrimonio' => ['Certificado de matrimonio', 'gem', 'matrimonio', true, 'CM', 'Certificado de Matrimonio'],
        'cert_membresia' => ['Certificado de membresía', 'badge-check', 'miembro', true, 'ME', 'Certificado de Membresía'],
        'cert_reconocimiento' => ['Reconocimiento', 'award', 'miembro', true, 'RE', 'Reconocimiento'],
        'carta_recomendacion' => ['Carta de recomendación', 'file-check', 'miembro', false, 'CR', 'Carta de Recomendación'],
        'carta_testimonio' => ['Carta de buen testimonio', 'heart-handshake', 'miembro', false, 'BT', 'Constancia de Buen Testimonio'],
        'carta_traslado' => ['Carta de traslado', 'move-right', 'miembro', false, 'CT', 'Carta de Traslado'],
        'carta_campana' => ['Carta de campaña o actividad', 'megaphone', 'directiva', false, 'CC', 'Invitación'],
        'carta_permiso' => ['Carta de solicitud (permiso, local, apoyo)', 'stamp', 'directiva', false, 'CS', 'Solicitud'],
        'carta_libre' => ['Carta libre', 'pen-line', 'libre', false, 'CL', 'Carta'],
    ];

    public const DISENOS = ['clasico' => 'Clásico con marco dorado', 'elegante' => 'Elegante oscuro', 'moderno' => 'Moderno de color'];

    public static function fecha($f): string
    {
        return $f ? Carbon::parse($f)->locale('es')->translatedFormat('j \d\e F \d\e Y') : '';
    }

    /** Texto sugerido; la persona lo puede cambiar antes de emitir. */
    public function texto(string $tipo, ?Miembro $m, ?Ceremonia $c, ?Directiva $dir, array $x): string
    {
        $p = Iglesia::perfil();
        $igl = $p->nombreIglesia();
        $campo = $m?->campo ?: ($c?->campo ?: $dir?->campo);
        $donde = $campo ? "$igl, campo {$campo->nombre}" : $igl;
        $n = $m?->nombreCompleto() ?? '';
        $doc = $m && $m->numero_documento ? ', '.($m->g('identificado', 'identificada')).' con '.mb_strtolower($m->tipoDocumentoLegible()).' número '.$m->documentoFormateado() : '';
        $sep = $doc ? $doc.',' : '';
        $hno = $m?->g('hermano', 'hermana');
        $art = $m?->g('El', 'La');
        $desde = $m && $m->fecha_ingreso ? ' desde el '.self::fecha($m->fecha_ingreso) : '';
        $cargos = $m?->cargosVigentes();
        $dirn = $dir ? (preg_match('/^(directiva|junta|sociedad|comité|comision|comisión)\b/iu', $dir->nombre) ? 'La '.mb_strtolower(mb_substr($dir->nombre, 0, 1)).mb_substr($dir->nombre, 1) : 'La directiva de '.$dir->nombre) : '';
        $lug = fn ($v) => $v ? ' en '.$v : '';

        return match ($tipo) {
            'cert_bautismo' => 'Por cuanto ha creído en el Señor Jesucristo como su Salvador personal, en obediencia a su Palabra fue '.($m?->g('sumergido', 'sumergida') ?? 'sumergido(a)').' en las aguas del bautismo, en el nombre del Padre, y del Hijo, y del Espíritu Santo, el día '
                .self::fecha($c?->fecha).$lug($c?->lugar).($c?->ministro ? ', siendo ministro oficiante '.$c->ministro : '').'.',
            'cert_presentacion' => 'Fue '.($c?->nino?->sexo === 'F' ? 'presentada' : 'presentado').' delante del Señor el día '.self::fecha($c?->fecha).$lug($c?->lugar)
                .($c?->padre || $c?->madre ? ', por '.implode(' y ', array_filter([$c->padre, $c->madre])) : '').($c?->nacimiento ? '. Nació el '.self::fecha($c->nacimiento) : '').'.',
            'cert_matrimonio' => 'Unieron sus vidas en santo matrimonio delante de Dios y de su iglesia el día '.self::fecha($c?->fecha).$lug($c?->lugar).($c?->ministro ? ', siendo ministro oficiante '.$c->ministro : '').'.'
                .($c?->acta_civil ? ' Matrimonio civil: '.$c->acta_civil.'.' : ''),
            'cert_membresia' => 'Es miembro '.mb_strtolower($m?->estadoLegible() ?? 'activo').' de esta congregación'.$desde.($m?->bautizado_en ? ', '.$m->g('bautizado', 'bautizada').' en agua el '.self::fecha($m->bautizado_en) : '').($cargos ? ', y sirve como '.mb_strtolower($cargos) : '').'.',
            'cert_reconocimiento' => 'En reconocimiento a su entrega y fidelidad en '.(($x['motivo'] ?? '') ?: 'el servicio a la obra del Señor').'. Que Dios recompense su labor.',
            'carta_recomendacion' => "Reciban un cordial saludo en el nombre de nuestro Señor Jesucristo.\n\nPor medio de la presente hacemos constar que $n$sep es miembro de $donde$desde".($cargos ? ', donde sirve como '.mb_strtolower($cargos) : '').".\n\nDurante su tiempo entre nosotros ha dado testimonio de una vida cristiana responsable, por lo que con toda confianza "
                .$m?->g('lo', 'la')." recomendamos para ".(($x['motivo'] ?? '') ?: 'los fines que estime convenientes').".\n\nAgradecemos de antemano la atención que le brinden y rogamos a Dios que les bendiga.",
            'carta_testimonio' => "A quien interese:\n\nHacemos constar que conocemos a $n$doc, miembro de $donde$desde, y que ha mostrado buena conducta y buen testimonio dentro y fuera de la congregación.\n\nSe extiende la presente a solicitud de la persona interesada para ".(($x['motivo'] ?? '') ?: 'los usos que estime convenientes').'.',
            'carta_traslado' => "Amados hermanos:\n\nLes saludamos en el amor del Señor. $art $hno $n$sep ha sido miembro de $donde$desde y a partir de esta fecha se traslada a congregarse con ustedes".(($x['motivo'] ?? '') ? ' por '.$x['motivo'] : '').".\n\n"
                .($m?->bautizado_en ? 'Fue '.$m->g('bautizado', 'bautizada').' en agua el '.self::fecha($m->bautizado_en).'. ' : '').'Sale de esta congregación en paz y en plena comunión. Les pedimos '.$m?->g('recibirlo', 'recibirla')." con el mismo amor y ayudarle a seguir creciendo en la fe.",
            'carta_campana' => "Amados hermanos y pastores:\n\nReciban un saludo fraternal en el nombre de nuestro Señor Jesucristo.\n\n".($dir ? "$dirn de $donde" : "La iglesia $donde").' tiene el gozo de invitarles a '.(($x['motivo'] ?? '') ?: 'nuestra campaña evangelística')
                .(($x['cuando'] ?? '') ? ', que se realizará '.$x['cuando'] : '').(($x['donde'] ?? '') ? ', en '.$x['donde'] : '').".\n\n".(($x['predicador'] ?? '') ? 'Nos acompañará como predicador '.$x['predicador'].". \n\n" : '')."Su presencia y la de su congregación será de gran bendición. Les pedimos también acompañarnos en oración para que muchas vidas conozcan al Señor.",
            'carta_permiso' => "Estimados señores:\n\nReciban un cordial saludo. ".($dir ? "$dirn de $donde" : $donde).' se dirige a ustedes para solicitarles muy respetuosamente '.(($x['motivo'] ?? '') ?: 'su autorización para realizar una actividad')
                .(($x['cuando'] ?? '') ? ', '.$x['cuando'] : '').(($x['donde'] ?? '') ? ', en '.$x['donde'] : '').".\n\nLa actividad se hará con orden y respeto a los vecinos, y al terminar dejaremos el lugar limpio.\n\nAgradecemos su atención y quedamos a la espera de su respuesta.",
            default => '',
        };
    }

    /** Emite: numera, da código público y congela los datos. */
    public function emitir(string $tipo, array $d, ?Miembro $m, ?Ceremonia $c, ?Directiva $dir): Documento
    {
        [$nombre, , $de, $cert, $pre] = self::TIPOS[$tipo];
        $p = Iglesia::perfil();
        $titular = match (true) {
            $c !== null => $c->titular(),
            $m !== null => $m->nombreCompleto(),
            default => $d['destinatario'] ?: ($dir?->nombre ?: $nombre),
        };
        $firmas = array_values(array_filter([
            $p->pastor_nombre || $d['firma1'] ? ['nombre' => $d['firma1'] ?: $p->pastor_nombre, 'cargo' => $d['cargo1'] ?: 'Pastor', 'img' => !$d['firma1'] || $d['firma1'] === $p->pastor_nombre ? 'pastor' : null] : null,
            $d['firma2'] ? ['nombre' => $d['firma2'], 'cargo' => $d['cargo2'] ?: 'Secretario', 'img' => $d['firma2'] === $p->secretario_nombre ? 'secretario' : null] : null,
        ]));
        $campo = $m?->campo ?: ($c?->campo ?: $dir?->campo);

        return Documento::create([
            'tipo' => $tipo, 'numero' => Perfil::siguiente(Iglesia::negocioId(), $pre, $pre), 'codigo' => $this->codigo(),
            'miembro_id' => $m?->id, 'ceremonia_id' => $c?->id, 'directiva_id' => $dir?->id, 'campo_id' => $campo?->id,
            'titular' => mb_substr($titular, 0, 200), 'fecha' => $d['fecha'], 'vence_en' => $d['vence_en'] ?? null, 'user_id' => auth()->id(),
            'datos' => ['iglesia' => $p->copia() + ['campo' => $campo?->nombre], 'titulo' => $d['titulo'] ?: self::TIPOS[$tipo][5], 'cuerpo' => trim($d['cuerpo']), 'destinatario' => $d['destinatario'], 'firmas' => $firmas,
                'diseno' => $cert ? ($d['diseno'] ?: 'clasico') : 'carta', 'nombres' => $c && $c->tipo === 'matrimonio' ? [$c->nombre, $c->nombre2] : [$titular],
                'testigos' => array_values(array_filter((array) ($c?->testigos ?? []))), 'registro' => $c ? array_filter(['Registro' => $c->numero, 'Libro' => $c->libro, 'Folio' => $c->folio]) : []],
        ]);
    }

    private function codigo(): string
    {
        do { // sin letras que se confundan (0/O, 1/I/L)
            $c = '';
            for ($i = 0; $i < 12; $i++) {
                $c .= '23456789ABCDEFGHJKMNPQRSTUVWXYZ'[random_int(0, 30)];
            }
        } while (Documento::withoutGlobalScopes()->where('codigo', $c)->exists());

        return $c;
    }

    /** Imágenes que acompañan al documento (logo, firmas y sello se toman del perfil). */
    public function html(Documento $doc): string
    {
        $p = Perfil::where('cyber_id', $doc->cyber_id)->firstOrFail();
        $vista = self::TIPOS[$doc->tipo][3] ? 'iglesia.pdf.certificado' : 'iglesia.pdf.carta';

        return view($vista, [
            'doc' => $doc, 'd' => $doc->datos, 'logo' => $p->logoData(), 'sello' => Archivos::dataUri($p->sello),
            'imgFirma' => ['pastor' => Archivos::dataUri($p->firma_pastor), 'secretario' => Archivos::dataUri($p->firma_secretario)], 'qr' => Hoja::qr($doc->urlValidar()),
        ])->render();
    }
}
