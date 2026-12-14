<?php

namespace App\Services\ImportarCv;

use App\Services\CedulaValidator;
use App\Support\Documentos;
use App\Support\Nacionalidades;
use App\Support\Pais;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * Convierte el texto de un CV (Word, Canva, sistemas anteriores, escaneos) en los
 * mismos datos que pide el formulario de «Registrar cliente».
 * Es tolerante: lo que no reconoce con seguridad lo deja vacío para que se revise.
 */
class Analizador
{
    public const SECCIONES = [
        'perfil' => ['perfil', 'perfil profesional', 'perfil personal', 'perfil laboral', 'resumen', 'resumen profesional', 'sobre mi', 'acerca de mi', 'objetivo', 'objetivos', 'objetivo profesional', 'objetivo laboral', 'presentacion', 'extracto', 'perfil y objetivo', 'profile', 'summary', 'about me', 'professional summary'],
        'datos' => ['datos personales', 'informacion personal', 'datos generales', 'datos', 'contacto', 'contactos', 'informacion de contacto', 'datos de contacto', 'personal', 'contact', 'personal information', 'contact information', 'generales'],
        'experiencia' => ['experiencia', 'experiencia laboral', 'experiencia profesional', 'experiencias', 'experiencias laborales', 'historial laboral', 'trayectoria laboral', 'trayectoria profesional', 'empleos', 'experiencia de trabajo', 'experiencia laboral relevante', 'work experience', 'experience', 'employment history', 'professional experience'],
        'estudios' => ['educacion', 'formacion', 'formacion academica', 'estudios', 'estudios realizados', 'preparacion academica', 'datos academicos', 'escolaridad', 'historial academico', 'educacion y formacion', 'formacion profesional', 'nivel academico', 'grado academico', 'estudios academicos', 'informacion academica', 'education', 'academic background'],
        'cursos' => ['cursos', 'cursos realizados', 'capacitaciones', 'capacitacion', 'certificaciones', 'certificados', 'seminarios', 'talleres', 'cursos y certificaciones', 'cursos y capacitaciones', 'cursos y seminarios', 'formacion complementaria', 'diplomados', 'otros estudios', 'estudios complementarios', 'cursos complementarios', 'courses', 'certifications', 'training'],
        'idiomas' => ['idiomas', 'idioma', 'lenguas', 'lenguajes', 'languages'],
        'habilidades' => ['habilidades', 'competencias', 'aptitudes', 'destrezas', 'conocimientos', 'habilidades tecnicas', 'habilidades blandas', 'habilidades y destrezas', 'habilidades profesionales', 'habilidades personales', 'conocimientos informaticos', 'conocimientos tecnicos', 'conocimientos y habilidades', 'herramientas', 'informatica', 'cualidades', 'fortalezas', 'virtudes', 'aptitudes y habilidades', 'competencias personales', 'competencias profesionales', 'skills', 'soft skills', 'hard skills'],
        'referencias' => ['referencias', 'referencias personales', 'referencias laborales', 'referencias profesionales', 'referencias familiares', 'references'],
        'familia' => ['familia', 'datos familiares', 'informacion familiar', 'familiares', 'grupo familiar', 'family'],
        'otros' => ['logros', 'intereses', 'hobbies', 'pasatiempos', 'aficiones', 'voluntariado', 'premios', 'reconocimientos', 'proyectos', 'actividades', 'otros', 'informacion adicional', 'datos adicionales', 'redes sociales', 'firma', 'declaracion'],
    ];

    private const MESES = ['ene' => 1, 'jan' => 1, 'feb' => 2, 'mar' => 3, 'abr' => 4, 'apr' => 4, 'may' => 5, 'jun' => 6, 'jul' => 7, 'ago' => 8, 'aug' => 8, 'sep' => 9, 'set' => 9, 'oct' => 10, 'nov' => 11, 'dic' => 12, 'dec' => 12];

    private const RE_MES = '(?:ene(?:ro)?|feb(?:rero)?|mar(?:zo)?|abr(?:il)?|may(?:o)?|jun(?:io)?|jul(?:io)?|ago(?:sto)?|sep(?:t(?:iembre)?)?|set(?:iembre)?|oct(?:ubre)?|nov(?:iembre)?|dic(?:iembre)?|jan(?:uary)?|apr(?:il)?|aug(?:ust)?|dec(?:ember)?|february|march|june|july|october|november|september)';

    private const ACTUAL = '(?:actualidad|actualmente|actual|presente|la fecha|a la fecha|hoy|en curso|present|current|now)';

    /** Nombres de pila comunes: deciden si «María José López» son 2 nombres + 1 apellido. */
    private const NOMBRES = ['jose', 'maria', 'juan', 'carlos', 'luis', 'ana', 'jorge', 'manuel', 'antonio', 'francisco', 'miguel', 'pedro', 'andres', 'alejandro', 'daniel', 'david', 'fernando', 'gabriel', 'javier', 'jesus', 'rafael', 'ricardo', 'roberto', 'sergio', 'alberto', 'eduardo', 'enrique', 'ernesto', 'felipe', 'gerardo', 'guillermo', 'hector', 'ignacio', 'jaime', 'julio', 'leonardo', 'marcos', 'mario', 'martin', 'mauricio', 'oscar', 'pablo', 'ramon', 'raul', 'rodrigo', 'ruben', 'salvador', 'santiago', 'tomas', 'victor', 'alfredo', 'arturo', 'augusto', 'camilo', 'cesar', 'cristian', 'christian', 'diego', 'emilio', 'esteban', 'fabian', 'federico', 'gustavo', 'hugo', 'isaac', 'ivan', 'joel', 'jonathan', 'kevin', 'lorenzo', 'marvin', 'moises', 'noel', 'orlando', 'alexander', 'bayardo', 'ezequiel', 'josue', 'elias', 'abraham', 'adolfo', 'agustin', 'alvaro', 'armando', 'benjamin', 'bryan', 'dario', 'denis', 'edgar', 'elvin', 'erick', 'eric', 'francis', 'freddy', 'german', 'gilberto', 'humberto', 'israel', 'jairo', 'joaquin', 'julian', 'lenin', 'marlon', 'mateo', 'nelson', 'norman', 'omar', 'reynaldo', 'samuel', 'santos', 'ulises', 'walter', 'william', 'wilmer', 'yader', 'carmen', 'rosa', 'isabel', 'elena', 'patricia', 'laura', 'lucia', 'sofia', 'valeria', 'gabriela', 'fernanda', 'alejandra', 'andrea', 'carolina', 'cristina', 'daniela', 'diana', 'elizabeth', 'esther', 'eugenia', 'fatima', 'francisca', 'guadalupe', 'jazmin', 'josefa', 'karla', 'karen', 'lorena', 'luisa', 'marcela', 'margarita', 'mariela', 'marisol', 'marta', 'mercedes', 'monica', 'natalia', 'paola', 'raquel', 'rebeca', 'sandra', 'silvia', 'susana', 'teresa', 'veronica', 'victoria', 'yolanda', 'amelia', 'auxiliadora', 'concepcion', 'socorro', 'isabella', 'camila', 'nicole', 'julia', 'celeste', 'alicia', 'beatriz', 'cecilia', 'claudia', 'dolores', 'ines', 'irene', 'juana', 'leticia', 'lourdes', 'magdalena', 'milagros', 'mirna', 'nora', 'olga', 'regina', 'rocio', 'sara', 'tatiana', 'ximena', 'yessenia', 'jessica', 'johana', 'johanna', 'katherine', 'kenia', 'yahoska', 'yamileth', 'massiel', 'scarleth', 'ivania', 'xiomara', 'angelica', 'adriana', 'alexandra', 'angela', 'antonia', 'belen', 'blanca', 'carla', 'emilia', 'estela', 'gloria', 'graciela', 'iris', 'jimena', 'liliana', 'lissette', 'luz', 'mariana', 'miriam', 'pamela', 'pilar', 'reina', 'ruth', 'sonia', 'vanessa', 'virginia', 'yolanda', 'alonso', 'emmanuel', 'enmanuel', 'gerald', 'jafet', 'josias', 'randall', 'steven', 'jeffry', 'jeffrey', 'jauxon'];

    private const TRATAMIENTOS = ['lic', 'licda', 'licdo', 'ing', 'inga', 'dr', 'dra', 'sr', 'sra', 'srta', 'msc', 'mba', 'prof', 'profa', 'arq', 'mtro', 'mtra', 'don', 'dona', 'doña', 'pastor', 'pbro', 'tec', 'bach'];

    private const EMPRESA = '/\b(s\.?\s?a\.?|ltda|inc|cia|corp|corporaci[oó]n|empresa|grupo|banco|supermercado|super|hospital|cl[ií]nica|ministerio|alcald[ií]a|municipalidad|tienda|restaurante|hotel|farmacia|taller|distribuidora|comercial|ferreter[ií]a|fundaci[oó]n|asociaci[oó]n|cooperativa|zona franca|almac[eé]n|bodega|agencia|industria|industrias|compa[nñ][ií]a|call center|maquila|f[aá]brica|consultor[ií]a|instituto|colegio|escuela|universidad|gasolinera|panader[ií]a|librer[ií]a|cyber|caja|soda|pulper[ií]a|ccss|ice|walmart|pali|maxi pali|la colonia|claro|tigo|kolbi|bac|lafise|banpro|cargill|tip top)\b/iu';

    private const CARGO = '/\b(asistente|auxiliar|gerente|jefe|jefa|supervisor|supervisora|cajer[oa]|vendedor|vendedora|t[eé]cnic[oa]|operari[oa]|conductor|chofer|mec[aá]nic[oa]|contador|contadora|secretari[oa]|recepcionista|docente|profesor|profesora|maestr[oa]|enfermer[oa]|agente|ejecutiv[oa]|analista|coordinador|coordinadora|encargad[oa]|administrador|administradora|bodeguer[oa]|guarda|oficial|ayudante|cociner[oa]|meser[oa]|bartender|digitador|digitadora|programador|desarrollador|ingenier[oa]|m[eé]dic[oa]|doctor|doctora|dependiente|despachador|despachadora|repartidor|mensajero|conserje|limpieza|dom[eé]stic[oa]|ni[nñ]era|estilista|barbero|soldador|electricista|alba[nñ]il|carpintero|pintor|jardinero|vigilante|seguridad|promotor|promotora|impulsador|impulsadora|mercaderista|cobrador|gestor|gestora|asesor|asesora|consultor|consultora|director|directora|practicante|pasante|operador|operadora|montacarguista|planchador|costurera|tornero|instructor|instructora|dise[nñ]ador|dise[nñ]adora|fot[oó]grafo|community manager|teller|cashier|manager|assistant)\b/iu';

    private const INSTITUCION = '/\b(universidad|colegio|instituto|escuela|liceo|inatec|ina|unan|uca|uni|unica|upoli|ucc|uam|ulam|ucem|uniss|ucr|una|tec|utn|uned|ulatina|ulacit|ctp|cindea|centro|academia|conservatorio|politecnico|polit[eé]cnico|ipp|ipsa|seminario|university|college|school|coursera|udemy|platzi|sena|infotep|insaforp|intecap|incap|cisco)\b/iu';

    public array $avisos = [];

    private array $lineas = [];

    private array $secciones = [];

    /** @return array{datos: array, avisos: array, nombre: ?string} */
    public function analizar(string $texto, string $archivo = '', ?string $paisDefecto = null): array
    {
        $this->avisos = [];
        $this->lineas = $this->normalizar($texto);
        $this->secciones = $this->dividir($this->lineas);
        $todo = implode("\n", $this->lineas);
        $sinReferencias = implode("\n", array_merge([], ...array_map(fn ($s) => $s['lineas'], array_values(array_filter($this->secciones, fn ($s) => $s['tipo'] !== 'referencias')))));

        $d = [];
        $doc = $this->documento($sinReferencias);
        $d += $doc;
        $this->nombre($d, $archivo);
        $d['correo'] = $this->correo($sinReferencias);
        $tels = $this->telefonos($this->sinDocumentos($sinReferencias, $doc['numero_documento'] ?? null));
        $this->etiquetas($d, $sinReferencias);

        // Teléfonos.
        if ($tels) {
            $d['telefono_codigo_pais'] = $tels[0]['codigo'];
            $d['telefono'] = $tels[0]['numero'];
            if (isset($tels[1])) {
                $d['telefono_secundario'] = $tels[1]['numero'];
            }
            if (preg_match('/whats\s?app/iu', $sinReferencias)) {
                $d['telefono_whatsapp'] = true;
            }
        }

        // Redes.
        if (preg_match('~(?:https?://)?(?:[a-z]{2,3}\.)?linkedin\.com/in/[\w\-%.]+~iu', $todo, $m)) {
            $d['linkedin'] = $m[0];
        }
        if (preg_match('~(?:https?://)?github\.com/[\w\-]+~iu', $todo, $m)) {
            $d['github'] = $m[0];
        }

        // Secciones.
        $perfil = [];
        $estudios = [];
        $experiencias = [];
        $idiomas = [];
        $habilidades = [];
        $referencias = [];
        foreach ($this->secciones as $s) {
            match ($s['tipo']) {
                'perfil' => $perfil = array_merge($perfil, $s['lineas']),
                'experiencia' => $experiencias = array_merge($experiencias, $this->experiencias($s['lineas'])),
                'estudios' => $estudios = array_merge($estudios, $this->estudios($s['lineas'], false)),
                'cursos' => $estudios = array_merge($estudios, $this->estudios($s['lineas'], true)),
                'idiomas' => $idiomas = array_merge($idiomas, $this->idiomas($s['lineas'])),
                'habilidades' => $habilidades = array_merge($habilidades, $this->habilidades($s['lineas'])),
                'referencias' => $referencias = array_merge($referencias, $this->referencias($s['lineas'])),
                default => null,
            };
        }
        $d['perfil_profesional'] = $perfil ? mb_substr($this->parrafo($perfil), 0, 1500) : null;
        $d['estudios'] = array_slice($estudios, 0, 30);
        $d['experiencias'] = array_slice($experiencias, 0, 30);
        $d['idiomas'] = array_slice($this->unicos($idiomas, 'idioma'), 0, 12);
        $d['habilidades'] = array_slice(array_values(array_unique($habilidades)), 0, 40);
        $d['referencias'] = array_slice($referencias, 0, 15);

        $this->completarPais($d, $paisDefecto);
        $this->limpiarVacios($d);

        $nombre = trim(implode(' ', array_filter([$d['primer_nombre'] ?? null, $d['segundo_nombre'] ?? null, $d['primer_apellido'] ?? null, $d['segundo_apellido'] ?? null])));

        return ['datos' => $d, 'avisos' => array_values(array_unique($this->avisos)), 'nombre' => $nombre ?: null];
    }

    // ───────────────────────── Texto

    public static function plano(string $s): string
    {
        $s = mb_strtolower(Str::ascii($s));

        return trim(preg_replace('/\s+/', ' ', preg_replace('/[^a-z0-9 ]/', ' ', $s)));
    }

    /** Etiquetas que algunos diseños ponen solas en una línea, con el dato en la siguiente. */
    public const ETIQUETAS = ['cedula', 'cedula de identidad', 'numero de cedula', 'identificacion', 'documento', 'dimex', 'pasaporte', 'nacimiento', 'fecha de nacimiento', 'lugar de nacimiento', 'nacionalidad', 'estado civil', 'hijos', 'numero de hijos', 'telefono', 'telefonos', 'celular', 'movil', 'whatsapp', 'correo', 'correo electronico', 'email', 'e mail', 'direccion', 'domicilio', 'profesion', 'profesion u oficio', 'ocupacion', 'edad', 'sexo', 'genero', 'nombre', 'nombres', 'apellidos', 'nombre y apellidos', 'nombre completo', 'nombre del padre', 'nombre de la madre', 'disponibilidad', 'licencia', 'licencia de conducir', 'inss', 'numero inss', 'seguro social', 'no de asegurado ccss', 'n de asegurado ccss', 'numero de asegurado', 'no documento', 'n documento', 'numero de documento'];

    private function compacto(string $s): string
    {
        return str_replace(' ', '', self::plano($s));
    }

    private function normalizar(string $t): array
    {
        $t = str_replace(["\r", "\f", "\u{00A0}", "\u{2009}", "\u{200B}", "\u{FEFF}", "\t"], ["\n", "\n", ' ', ' ', '', '', ' '], $t);
        $t = preg_replace('/[\x{2010}\x{2011}]/u', '-', $t);
        $out = [];
        foreach (preg_split('/\n/', $t) as $l) {
            $l = trim(preg_replace('/\s+/u', ' ', $l));
            // «C O N TA C T O», «E STA D O C IVI L» (letras separadas por el diseño) → «CONTACTO», «ESTADO CIVIL».
            $l = implode(' | ', array_map(fn ($p) => $this->juntarLetras($p), explode(' | ', $l)));
            // Íconos que el PDF no puede convertir a texto salen como «?».
            $l = trim(preg_replace('/(^|\|\s)[?◆◇]+\s*/u', '$1', $l));
            // Iniciales sueltas del avatar («MR»).
            if (preg_match('/^\p{Lu}{1,3}$/u', $l)) {
                continue;
            }
            if ($l === '' || preg_match('/^(p[aá]gina\s*\d{1,2}(\s*(de|\/)\s*\d{1,2})?|\d{1,2}\s*(de|\/)\s*\d{1,2}|-\s*\d{1,2}\s*-)$/iu', $l)) {
                continue;
            }
            $out[] = $l;
        }

        return $this->emparejarEtiquetas($this->unirPeriodos($out));
    }

    private function juntarLetras(string $p): string
    {
        static $mapa = null;
        $mapa ??= collect(array_merge(self::ETIQUETAS, ...array_values(self::SECCIONES)))->mapWithKeys(fn ($x) => [str_replace(' ', '', $x) => $x])->all();
        $t = preg_split('/ /u', trim($p));
        // «DATO S» → «DATOS»: si junto es una etiqueta o título conocido, se junta.
        if (count($t) >= 2 && !isset($mapa[self::plano($p)]) && isset($mapa[$this->compacto($p)]) && preg_match('/\b\p{L}{1,2}\b/u', $p)) {
            return mb_strtoupper($mapa[$this->compacto($p)]);
        }
        if (count($t) < 3 || preg_match('/[^\p{L} ]/u', $p)) {
            return $p;
        }
        $cortas = count(array_filter($t, fn ($x) => mb_strlen($x) <= 2));
        if (max(array_map('mb_strlen', $t)) > 5 || $cortas < count($t) * 0.6) {
            return $p;
        }
        $junto = implode('', $t);
        $c = $this->compacto($junto);

        return isset($mapa[$c]) ? mb_strtoupper($mapa[$c]) : $junto;
    }

    /** «02/2021 –» y en la línea siguiente «Actualidad» → «02/2021 – Actualidad». */
    private function unirPeriodos(array $l): array
    {
        $out = [];
        for ($i = 0; $i < count($l); $i++) {
            $p = explode(' | ', $l[$i]);
            $sig = $l[$i + 1] ?? null;
            if ($sig !== null && preg_match('/(?:\d{4})\s*[-–—]$/u', $p[0])) {
                $q = explode(' | ', $sig);
                if (preg_match('/^(?:'.self::ACTUAL.'|\d{1,2}[\/.\-]\d{4}|\d{4}|'.self::RE_MES.')/iu', Str::ascii(mb_strtolower($q[0])))) {
                    $p[0] .= ' '.$q[0];
                    $p = array_merge($p, array_slice($q, 1));
                    $i++;
                }
            }
            $out[] = implode(' | ', $p);
        }

        return $out;
    }

    /** «Cédula:» / «3-0456-0789» en líneas separadas → «Cédula: 3-0456-0789». */
    private function emparejarEtiquetas(array $l): array
    {
        $esEtiqueta = function (string $x): bool {
            if ($this->titulo($x)) {
                return false;
            }
            if (preg_match('/^[^:]{2,40}:$/u', $x)) {
                return true;
            }

            static $compactas = null;
            $compactas ??= array_flip(array_map(fn ($e) => str_replace(' ', '', $e), self::ETIQUETAS));

            return isset($compactas[$this->compacto($x)]);
        };
        $out = [];
        $n = count($l);
        for ($i = 0; $i < $n; $i++) {
            // Fila de etiquetas: «CÉDULA | NACIMIENTO | LUGAR DE NACIMIENTO» y debajo sus valores.
            $piezas = explode(' | ', $l[$i]);
            $prefijo = null;
            if (count($piezas) > 1 && $this->titulo($piezas[0])) {
                $prefijo = array_shift($piezas);
            }
            if (count($piezas) > 1 && collect($piezas)->every(fn ($p) => $esEtiqueta($p)) && isset($l[$i + 1])) {
                $vals = explode(' | ', $l[$i + 1]);
                if (count($vals) > 1 && count($vals) >= count($piezas) - 1 && !collect($vals)->contains(fn ($v) => $esEtiqueta($v))) {
                    // La 1.ª pieza puede ser el resto del título («DATOS» / «PERSONALES»).
                    if (count($vals) === count($piezas) + 1) {
                        array_shift($vals);
                    }
                    if ($prefijo) {
                        $out[] = $prefijo;
                    }
                    foreach ($piezas as $k => $e) {
                        $out[] = rtrim($e, ' :').': '.($vals[$k] ?? '');
                    }
                    $i++;

                    continue;
                }
                $vs = [];
                $j = $i + 1;
                while ($j < $n && count($vs) < count($piezas) && !$esEtiqueta($l[$j]) && !$this->titulo($l[$j]) && !$this->titulo(explode(' | ', $l[$j])[0])) {
                    $vs[] = $l[$j];
                    $j++;
                }
                if (count($vs) === count($piezas)) {
                    if ($prefijo) {
                        $out[] = $prefijo;
                    }
                    foreach ($piezas as $k => $e) {
                        $out[] = rtrim($e, ' :').': '.$vs[$k];
                    }
                    $i = $j - 1;

                    continue;
                }
            }
            if (!$esEtiqueta($l[$i])) {
                $out[] = $l[$i];

                continue;
            }
            $etq = [];
            $j = $i;
            while ($j < $n && $esEtiqueta($l[$j])) {
                $etq[] = rtrim($l[$j], ' :');
                $j++;
            }
            $vals = [];
            while ($j < $n && count($vals) < count($etq) && !$esEtiqueta($l[$j]) && !$this->titulo($l[$j]) && !$this->titulo(explode(' | ', $l[$j])[0])) {
                $vals[] = $l[$j];
                $j++;
            }
            foreach ($etq as $k => $e) {
                $out[] = isset($vals[$k]) ? $e.': '.$vals[$k] : $e.':';
            }
            $i = $j - 1;
        }

        return $out;
    }

    private function esViñeta(string $l): bool
    {
        // El OCR suele leer la viñeta «•» como «e», «o», «°» o «¢».
        return (bool) preg_match('/^(?:[•●▪■◦○◆◇►▸➢➤✓✔☑\-*+·–—>]\s*|[eo°¢«»]\s+(?=\p{Lu}))/u', $l);
    }

    private function sinViñeta(string $l): string
    {
        return trim(preg_replace('/^(?:[•●▪■◦○◆◇►▸➢➤✓✔☑\-*+·–—>]+|\d{1,2}[.)](?!\d)|[eo°¢«»]\s+(?=\p{Lu}))\s*/u', '', $l));
    }

    /** ¿Es un título de sección? → tipo, y lo que venga en la misma línea después de «:». */
    private function titulo(string $l): ?array
    {
        if (mb_strlen($l) > 60) {
            return null;
        }
        $resto = null;
        $cab = $l;
        if (preg_match('/^([^:]{3,40}):\s*(.*)$/u', $l, $m)) {
            $cab = $m[1];
            $resto = trim($m[2]) ?: null;
        }
        if (preg_match('/\d/', $cab)) {
            return null;
        }
        $p = self::plano(preg_replace('/^[\W\d]+/u', '', $cab));
        if ($p === '') {
            return null;
        }
        foreach (self::SECCIONES as $tipo => $claves) {
            foreach ($claves as $c) {
                if ($p === $c || ($resto === null && str_starts_with($p, $c.' ') && str_word_count($p) <= str_word_count($c) + 2)) {
                    // «Datos» solo cuenta como título si está solo en la línea.
                    if ($resto !== null && in_array($tipo, ['datos', 'perfil', 'experiencia', 'estudios', 'referencias', 'otros'], true)) {
                        return in_array($tipo, ['perfil'], true) ? ['tipo' => $tipo, 'resto' => $resto] : null;
                    }

                    return ['tipo' => $tipo, 'resto' => $resto];
                }
            }
        }

        return null;
    }

    private function dividir(array $lineas): array
    {
        $secs = [['tipo' => 'cabecera', 'lineas' => []]];
        foreach ($lineas as $l) {
            $piezas = explode(' | ', $l);
            if (count($piezas) > 1 && ($t = $this->titulo($piezas[0])) && $t['resto'] === null) {
                $secs[] = ['tipo' => $t['tipo'], 'lineas' => [implode(' | ', array_slice($piezas, 1))]];

                continue;
            }
            $t = $this->titulo($l);
            if ($t) {
                $secs[] = ['tipo' => $t['tipo'], 'lineas' => $t['resto'] ? [$t['resto']] : []];

                continue;
            }
            $secs[count($secs) - 1]['lineas'][] = $l;
        }
        // Diseños a dos columnas: el texto del «Perfil» puede quedar debajo de otra sección
        // de la columna lateral. Los párrafos sueltos se devuelven al perfil vacío.
        $iPerfil = null;
        foreach ($secs as $i => $s) {
            if ($s['tipo'] === 'perfil' && !$s['lineas']) {
                $iPerfil = $i;
                break;
            }
        }
        if ($iPerfil !== null) {
            foreach ($secs as $i => &$s) {
                if (!in_array($s['tipo'], ['idiomas', 'habilidades', 'datos', 'cabecera', 'otros'], true)) {
                    continue;
                }
                $quedan = [];
                $parrafo = false;
                foreach ($s['lineas'] as $l) {
                    $prosa = !$this->esViñeta($l) && !str_contains($l, '@') && !preg_match('/\d{4}/', $l) && (str_word_count(Str::ascii($l)) >= 8 || ($parrafo && preg_match('/^\p{Ll}/u', $l)));
                    if ($prosa) {
                        $secs[$iPerfil]['lineas'][] = $l;
                        $parrafo = true;
                    } else {
                        $quedan[] = $l;
                        $parrafo = false;
                    }
                }
                $s['lineas'] = $quedan;
            }
            unset($s);
        }
        // Sin títulos de perfil: un párrafo largo en la cabecera es el perfil.
        if ($iPerfil === null && !collect($secs)->contains('tipo', 'perfil')) {
            $cab = &$secs[0]['lineas'];
            $parr = [];
            $resto = [];
            foreach ($cab as $l) {
                (str_word_count(Str::ascii($l)) >= 9 && !preg_match('/[:@]|\d{4}/', $l)) ? $parr[] = $l : $resto[] = $l;
            }
            if ($parr) {
                $cab = $resto;
                $secs[] = ['tipo' => 'perfil', 'lineas' => $parr];
            }
            unset($cab);
        }

        return $secs;
    }

    private function seccion(string $tipo): array
    {
        return array_merge([], ...array_map(fn ($s) => $s['lineas'], array_filter($this->secciones, fn ($s) => $s['tipo'] === $tipo)));
    }

    private function parrafo(array $lineas): string
    {
        $t = '';
        foreach ($lineas as $l) {
            $l = $this->esViñeta($l) ? '• '.$this->sinViñeta($l) : $l;
            $t .= ($t === '' ? '' : (str_starts_with($l, '• ') || preg_match('/[.:;]$/u', $t) ? "\n" : ' ')).$l;
        }

        return trim(preg_replace("/ *\n */", "\n", $t));
    }

    private function titulo2(string $s): string
    {
        $s = trim($s, " \t,;:-–—|");
        // El punto final se quita, salvo en siglas como «S.A.».
        if (!preg_match('/\b\p{Lu}\.\s?\p{Lu}\.$/u', $s)) {
            $s = rtrim($s, '. ');
        }
        if ($s === '') {
            return $s;
        }
        // Solo se cambian las MAYÚSCULAS sostenidas; lo demás queda como lo escribieron.
        // Las siglas sueltas (INA, UNAN, CTP) se respetan.
        if (mb_strtoupper($s) === $s && preg_match('/\p{Lu}{3}/u', $s) && !preg_match('/^[\p{Lu}\-]{2,6}$/u', $s)) {
            $s = mb_convert_case(mb_strtolower($s), MB_CASE_TITLE);
            $s = preg_replace_callback('/\b(De|Del|La|Las|Los|Y|E|En|Para|Con|Por|A|Al)\b/u', fn ($m) => mb_strtolower($m[1]), $s);
            $s = mb_strtoupper(mb_substr($s, 0, 1)).mb_substr($s, 1);
        }

        return $s;
    }

    // ───────────────────────── Datos personales

    private function documento(string $t): array
    {
        // Nicaragua: 001-150390-0012T
        if (preg_match('/\b(\d{3})\s?-?\s?(\d{6})\s?-?\s?(\d{4}\s?[A-Za-z])\b/u', $t, $m)) {
            $n = strtoupper(preg_replace('/\s/', '', $m[1].$m[2].$m[3]));
            if (CedulaValidator::validar($n)['valida']) {
                return ['pais' => 'NI', 'tipo_documento' => 'cedula', 'numero_documento' => $n];
            }
            $this->avisos[] = 'La cédula '.$m[0].' no parece válida: revísela.';
        }
        // DIMEX (Costa Rica): 11 o 12 dígitos después de «DIMEX».
        if (preg_match('/dimex\D{0,25}(\d[\d\s-]{9,15}\d)/iu', $t, $m)) {
            $n = preg_replace('/\D/', '', $m[1]);
            if (Documentos::validar('dimex', $n)['valida']) {
                return ['pais' => 'CR', 'tipo_documento' => 'dimex', 'numero_documento' => $n];
            }
        }
        // Costa Rica: 1-0234-0567 o «cédula 102340567».
        if (preg_match('/(?<![\d-])([1-9])\s?-\s?(\d{4})\s?-\s?(\d{4})(?![\d-])/u', $t, $m)
            || preg_match('/(?:c[eé]d(?:ula)?|identificaci[oó]n|\bid\b|documento)\.?(?:\s+de\s+identidad)?\s*(?:n[°º.o]*\s*)?:?\s*([1-9])\s?(\d{4})\s?(\d{4})\b/iu', $t, $m)) {
            $n = $m[1].$m[2].$m[3];
            if (Documentos::validar('cedula_cr', $n)['valida']) {
                return ['pais' => 'CR', 'tipo_documento' => 'cedula_cr', 'numero_documento' => $n];
            }
        }
        if (preg_match('/pasaporte\s*(?:n[°º.o]*\s*)?:?\s*([A-Z]{0,3}\d[A-Z0-9]{4,11})\b/iu', $t, $m)) {
            return ['tipo_documento' => 'pasaporte', 'numero_documento' => strtoupper($m[1])];
        }

        return [];
    }

    private function sinDocumentos(string $t, ?string $doc): string
    {
        $t = preg_replace('/\b\d{3}\s?-?\s?\d{6}\s?-?\s?\d{4}\s?[A-Za-z]\b/u', ' ', $t);
        $t = preg_replace('/(?<![\d-])[1-9]\s?-\s?\d{4}\s?-\s?\d{4}(?![\d-])/u', ' ', $t);
        $t = preg_replace('/dimex\D{0,25}\d[\d\s-]{9,15}\d/iu', ' ', $t);
        // Fechas tipo 12/05/1992 o 12-05-1992.
        $t = preg_replace('/\b\d{1,2}[\/.\-]\d{1,2}[\/.\-]\d{2,4}\b/u', ' ', $t);
        // INSS / CCSS / seguro.
        $t = preg_replace('/(inss|ccss|seguro social|n[uú]mero de seguro|asegurado)[^\n]*/iu', ' ', $t);

        return $doc ? str_replace($doc, ' ', $t) : $t;
    }

    private function correo(string $t): ?string
    {
        if (preg_match_all('/[A-Za-z0-9._%+\-]+@[A-Za-z0-9.\-]+\.[A-Za-z]{2,}/u', $t, $m)) {
            foreach ($m[0] as $c) {
                $c = strtolower(rtrim($c, '.'));
                if (filter_var($c, FILTER_VALIDATE_EMAIL)) {
                    return $c;
                }
            }
        }
        // El OCR a veces lee «@» como «(2», «©» o «(a)».
        if (preg_match('/([A-Za-z0-9._%+\-]{2,})\s?(?:\(2|\(a\)|\(@\)|©|\(©|\[at\]|\s@\s|@)\s?((?:gmail|hotmail|yahoo|outlook|icloud|live|protonmail|[a-z0-9\-]{2,})\.(?:com|net|org|es|edu|gob|co|cr|ni|hn|sv|gt|pa|mx)(?:\.[a-z]{2})?)\b/iu', $t, $m)) {
            $c = strtolower($m[1].'@'.$m[2]);
            if (filter_var($c, FILTER_VALIDATE_EMAIL)) {
                $this->avisos[] = 'Revise el correo: se leyó de una imagen.';

                return $c;
            }
        }

        return null;
    }

    /** @return array<int, array{codigo:string, numero:string}> */
    private function telefonos(string $t): array
    {
        $codigos = ['505' => '+505', '506' => '+506', '504' => '+504', '503' => '+503', '502' => '+502', '507' => '+507'];
        $out = [];
        preg_match_all('/(?<![\d\/])(?:\(?\+?\s?(50[2-7])\)?[\s.\-]*)?([2-9]\d{3})[\s.\-]?(\d{4})(?![\d\/])/u', $t, $m, PREG_SET_ORDER);
        foreach ($m as $x) {
            [$a, $b] = [$x[2], $x[3]];
            if (preg_match('/^(19|20)\d{2}$/', $a) && preg_match('/^(19|20)\d{2}$/', $b)) {
                continue; // «2009-2014» es un periodo, no un teléfono.
            }
            $num = $a.' '.$b;
            if (collect($out)->contains('numero', $num)) {
                continue;
            }
            $out[] = ['codigo' => $codigos[$x[1]] ?? '', 'numero' => $num];
        }
        // Celular primero (en Nicaragua y Costa Rica los fijos empiezan con 2).
        usort($out, fn ($p, $q) => (str_starts_with($p['numero'], '2') <=> str_starts_with($q['numero'], '2')));

        return $out;
    }

    /** Datos con etiqueta: «Estado civil: Soltera», «Nacionalidad: …», etc. */
    private function etiquetas(array &$d, string $t): void
    {
        $lineas = preg_split('/\n/', $t);
        $valor = function (string $re) use ($lineas): ?string {
            foreach ($lineas as $l) {
                if (preg_match('/^(?:[•\-*·]\s*)?(?:'.$re.')(?!\p{L})\s*[:\-–]?\s*(.+)$/iu', $l, $m)) {
                    $v = trim(preg_replace('/^[\p{L} ]{1,20}:\s*/u', '', trim($m[1])), " \t:;,.-–");
                    if ($v !== '' && mb_strlen($v) <= 200) {
                        return $v;
                    }
                }
            }

            return null;
        };

        // Fecha de nacimiento.
        $f = $valor('fecha de nacimiento|f\.?\s?(?:de\s)?nac(?:imiento)?\.?|nacimiento|nacid[oa](?: el)?|date of birth|birth ?date');
        if ($f && ($fecha = $this->fecha($f))) {
            $d['fecha_nacimiento'] = $fecha;
        }
        if (empty($d['fecha_nacimiento']) && preg_match('/nac\w*\D{0,20}?(\d{1,2}[\/.\-]\d{1,2}[\/.\-]\d{4}|\d{1,2} de \p{L}+ (?:de |del )?\d{4})/iu', $t, $m)) {
            $d['fecha_nacimiento'] = $this->fecha($m[1]);
        }

        // Sin etiqueta: «18/04/1996 · 30 años», o la única fecha completa de una persona adulta.
        if (empty($d['fecha_nacimiento'])) {
            if (preg_match('/(\d{1,2}[\/.\-]\d{1,2}[\/.\-](?:19|20)\d{2})\s*[·(,\-–|]?\s*\(?\d{2}\s*a[nñ]os/iu', $t, $m)) {
                $d['fecha_nacimiento'] = $this->fecha($m[1]);
            } else {
                $datos = implode("\n", array_merge($this->seccion('cabecera'), $this->seccion('datos')));
                preg_match_all('/\b\d{1,2}[\/.\-]\d{1,2}[\/.\-]((?:19|20)\d{2})\b/u', $datos, $mm, PREG_SET_ORDER);
                $candidatas = array_values(array_unique(array_map(fn ($x) => $x[0], array_filter($mm, fn ($x) => (int) $x[1] >= 1940 && (int) $x[1] <= (int) date('Y') - 14))));
                if (count($candidatas) === 1) {
                    $d['fecha_nacimiento'] = $this->fecha($candidatas[0]);
                }
            }
        }

        // Lugar de nacimiento → municipio y departamento.
        if ($lugar = $valor('lugar de nacimiento|lugar y fecha de nacimiento|natural de|originari[oa] de|place of birth')) {
            $lugar = trim(preg_replace('/\d{1,2}[\/.\-]\d{1,2}[\/.\-]\d{2,4}|\d{1,2} de \p{L}+ (?:de |del )?\d{4}/u', '', $lugar), ' ,.-');
            $partes = array_values(array_filter(array_map('trim', preg_split('/[,\-–\/]/u', $lugar))));
            if ($partes) {
                $ult = end($partes);
                if (count($partes) > 1 && ($cod = Nacionalidades::codigoDe($ult))) {
                    $d['pais_nacimiento'] = $cod;
                    array_pop($partes);
                }
                $d['municipio_nacimiento'] = $this->titulo2($partes[0]);
                $d['departamento_nacimiento'] = $this->titulo2($partes[1] ?? $partes[0]);
            }
        }

        $nac = $valor('nacionalidad|nationality');
        if (!$nac) {
            foreach ($lineas as $l) {
                if (Nacionalidades::codigoDe(trim($l, ' .')) && preg_match('/^\p{L}+$/u', trim($l, ' .'))) {
                    $nac = trim($l, ' .');
                    break;
                }
            }
        }
        if ($nac && ($cod = Nacionalidades::codigoDe(preg_replace('/\s*\(.*$/', '', $nac)))) {
            $d['_nacionalidad_codigo'] = $cod;
        }

        $civil = $valor('estado civil|civil status|marital status');
        if (!$civil) {
            foreach ($lineas as $l) {
                if (preg_match('/^(solter[oa]|casad[oa]|divorciad[oa]|viud[oa]|uni[oó]n (?:libre|de hecho)|acompa[nñ]ad[oa])\.?$/iu', $l)) {
                    $civil = $l;
                    break;
                }
            }
        }
        if ($civil && preg_match('/(solter|casad|divorciad|viud|uni[oó]n|acompa[nñ]ad|separad)\p{L}*/iu', $civil, $m)) {
            $d['estado_civil'] = $this->titulo2(mb_convert_case(mb_strtolower($m[0]), MB_CASE_TITLE));
            if (preg_match('/\(a\)|o\/a/iu', $civil)) {
                $d['estado_civil'] .= '(a)';
            } elseif (preg_match('/(solter|casad|divorciad|viud|acompa[nñ]ad|separad)a$/iu', $m[0])) {
                $d['sexo'] = 'F';
            } elseif (preg_match('/(solter|casad|divorciad|viud|acompa[nñ]ad|separad)o$/iu', $m[0])) {
                $d['sexo'] = 'M';
            }
        }
        if ($sexo = $valor('sexo|g[eé]nero|gender')) {
            $s = self::plano($sexo);
            $d['sexo'] = str_starts_with($s, 'f') || str_starts_with($s, 'mujer') ? 'F' : (str_starts_with($s, 'm') || str_starts_with($s, 'hombre') ? 'M' : ($d['sexo'] ?? null));
        }
        if (!empty($d['estado_civil']) && ($d['sexo'] ?? null) === 'F' && preg_match('/o(\(a\))?$/u', $d['estado_civil'])) {
            $d['estado_civil'] = preg_replace('/o(\(a\))?$/u', 'a', $d['estado_civil']);
        } elseif (!empty($d['estado_civil']) && ($d['sexo'] ?? null) === 'M') {
            $d['estado_civil'] = preg_replace('/\(a\)$/u', '', $d['estado_civil']);
        }
        if (empty($d['sexo']) && preg_match('/\bnacida\b/iu', $t)) {
            $d['sexo'] = 'F';
        } elseif (empty($d['sexo']) && preg_match('/\bnacido\b/iu', $t)) {
            $d['sexo'] = 'M';
        }

        if (($h = $valor('n[uú]mero de hijos|cantidad de hijos|hijos|dependientes')) && preg_match('/\d+/', $h, $m)) {
            $d['numero_hijos'] = min(30, (int) $m[0]);
        } elseif ($h && preg_match('/^(ninguno|no|0)/iu', $h)) {
            $d['numero_hijos'] = 0;
        }

        if ($dir = $valor('direcci[oó]n(?: domiciliar| actual| de domicilio)?|domicilio|residencia|reside en|vivo en|ubicaci[oó]n|address')) {
            $d['direccion'] = mb_substr($dir, 0, 255);
        }
        if ($prof = $valor('profesi[oó]n|ocupaci[oó]n|cargo (?:deseado|al que aspira|que aspira)|puesto (?:deseado|al que aspira)|[aá]rea de inter[eé]s')) {
            $d['profesion'] = mb_substr($this->titulo2($prof), 0, 120);
        }
        if ($s = $valor('n[uú]mero (?:de )?inss|inss|n[uú]mero de seguro(?: social)?|seguro social|n[oº°.]*\s*de asegurado(?: ccss)?|n[uú]mero de asegurado(?: ccss)?|ccss|n[°º.] asegurado')) {
            if (preg_match('/[\d\-]{5,}/', $s, $m)) {
                $d['inss_nss'] = mb_substr($m[0], 0, 40);
            }
        }
        if ($p = $valor('nombre del padre|padre')) {
            $d['nombre_padre'] = mb_substr($this->titulo2($p), 0, 150);
        }
        if ($p = $valor('nombre de la madre|madre')) {
            $d['nombre_madre'] = mb_substr($this->titulo2($p), 0, 150);
        }
        if ($p = $valor('disponibilidad')) {
            $d['disponibilidad'] = mb_substr($p, 0, 255);
        }
        if ($p = $valor('licencia(?: de conducir)?(?: tipo)?')) {
            $d['_licencia'] = 'Licencia de conducir: '.mb_substr($p, 0, 100);
        }

        // Dirección sin etiqueta en «Contacto»: una línea tipo «Paraíso, Cartago».
        if (empty($d['direccion'])) {
            foreach (array_merge($this->seccion('datos'), $this->seccion('cabecera')) as $l) {
                if (str_contains($l, ',') && !preg_match('/[@\d:]|www|\.com/iu', $l) && mb_strlen($l) <= 120 && str_word_count(Str::ascii($l)) <= 12
                    && !Nacionalidades::codigoDe($l) && !preg_match(self::CARGO, $l)) {
                    $d['direccion'] = $l;
                    break;
                }
            }
        }
    }

    /** «15 de marzo de 1990», «15/03/1990», «1990-03-15», «Marzo 1990» → Y-m-d */
    public function fecha(string $s, bool $mesBasta = false): ?string
    {
        $s = mb_strtolower(trim($s));
        try {
            if (preg_match('/\b(\d{4})-(\d{1,2})-(\d{1,2})\b/', $s, $m)) {
                $f = Carbon::create((int) $m[1], (int) $m[2], (int) $m[3]);
            } elseif (preg_match('/\b(\d{1,2})[\/.\-](\d{1,2})[\/.\-](\d{2,4})\b/', $s, $m)) {
                $y = (int) $m[3];
                $y = $y < 100 ? ($y > (int) date('y') ? 1900 + $y : 2000 + $y) : $y;
                [$dia, $mes] = (int) $m[2] > 12 ? [(int) $m[2], (int) $m[1]] : [(int) $m[1], (int) $m[2]];
                $f = Carbon::create($y, $mes, $dia);
            } elseif (preg_match('/\b(\d{1,2})\s*(?:de\s+)?('.self::RE_MES.')\.?\s*(?:de\s+|del\s+|,\s*)?(\d{4})\b/iu', Str::ascii($s), $m)) {
                $f = Carbon::create((int) $m[3], self::MESES[substr($m[2], 0, 3)] ?? 1, (int) $m[1]);
            } elseif ($mesBasta && preg_match('/\b('.self::RE_MES.')\.?\s*(?:de\s+|del\s+)?(\d{4})\b/iu', Str::ascii($s), $m)) {
                $f = Carbon::create((int) $m[2], self::MESES[substr($m[1], 0, 3)] ?? 1, 1);
            } elseif ($mesBasta && preg_match('/\b(\d{1,2})[\/.\-](\d{4})\b/', $s, $m) && (int) $m[1] <= 12) {
                $f = Carbon::create((int) $m[2], (int) $m[1], 1);
            } elseif ($mesBasta && preg_match('/\b((?:19|20)\d{2})\b/', $s, $m)) {
                $f = Carbon::create((int) $m[1], 1, 1);
            } else {
                return null;
            }
        } catch (\Throwable) {
            return null;
        }
        if (!$f || $f->year < 1930 || $f->isAfter(now()->addYear())) {
            return null;
        }

        return $f->format('Y-m-d');
    }

    private function nombre(array &$d, string $archivo): void
    {
        $todo = $this->lineas;
        $nombre = null;
        foreach ($todo as $l) {
            if (preg_match('/^(?:nombres?(?: completo)?(?: y apellidos)?|nombre y apellido|name|full name)\s*:\s*(.+)$/iu', $l, $m)) {
                $nombre = $m[1];
                break;
            }
        }
        $apellidos = null;
        foreach ($todo as $l) {
            if (preg_match('/^apellidos?\s*:\s*(.+)$/iu', $l, $m)) {
                $apellidos = $m[1];
            }
        }
        if ($nombre && $apellidos) {
            $n = $this->palabras($nombre);
            $a = $this->palabras($apellidos);
            $d['primer_nombre'] = $n[0] ?? null;
            $d['segundo_nombre'] = implode(' ', array_slice($n, 1)) ?: null;
            $d['primer_apellido'] = $a[0] ?? null;
            $d['segundo_apellido'] = implode(' ', array_slice($a, 1)) ?: null;
            $this->profesionTrasNombre($d, null);

            return;
        }
        $iNombre = null;
        if (!$nombre) {
            // Las primeras líneas: 2 a 6 palabras que parezcan un nombre (puede venir partido en 2 líneas).
            $cab = array_slice($todo, 0, 14);
            foreach ($cab as $i => $l) {
                if ($this->pareceNombre($l)) {
                    $nombre = $l;
                    $iNombre = $i;
                    $sig = $cab[$i + 1] ?? null;
                    if ($sig && $this->pareceNombre($sig, true) && count($this->palabras($l)) + count($this->palabras($sig)) <= 6
                        && (mb_strtoupper($l) === $l) === (mb_strtoupper($sig) === $sig)) {
                        $nombre .= ' '.$sig;
                        $iNombre = $i + 1;
                    }
                    break;
                }
            }
        }
        if (!$nombre && $archivo !== '') {
            $base = pathinfo($archivo, PATHINFO_FILENAME);
            $base = trim(preg_replace('/\b(cv|c\.v|curr[ií]cul(?:um|o)|vitae|hoja de vida|resume|final|nuevo|actualizado|copia|scan|escaneo|img|image|imagen|whatsapp|photo|foto)\b|\d+|[_\-.()]/iu', ' ', $base));
            if ($this->pareceNombre($base, true)) {
                $nombre = $base;
                $this->avisos[] = 'El nombre se tomó del nombre del archivo.';
            }
        }
        if (!$nombre) {
            $this->avisos[] = 'No se encontró el nombre de la persona.';

            return;
        }
        $this->repartirNombre($d, $nombre);
        $this->profesionTrasNombre($d, $iNombre);
    }

    private function profesionTrasNombre(array &$d, ?int $i): void
    {
        if (!empty($d['profesion']) || $i === null) {
            return;
        }
        $sig = $this->lineas[$i + 1] ?? null;
        if ($sig && mb_strlen($sig) <= 70 && !preg_match('/[@\d:]|www/u', $sig) && !$this->titulo($sig) && str_word_count(Str::ascii($sig)) <= 8
            && !Nacionalidades::codigoDe($sig) && !str_contains($sig, ',')) {
            $d['profesion'] = $this->titulo2($sig);
        }
    }

    private function palabras(string $s): array
    {
        $s = $this->titulo2(trim(preg_replace('/\s+/u', ' ', $s)));
        $p = preg_split('/\s+/u', $s);
        // «de», «del», «de la», «de los» van con la palabra siguiente.
        $out = [];
        $pend = '';
        foreach ($p as $w) {
            if (in_array(mb_strtolower($w), ['de', 'del', 'la', 'las', 'los', 'y', 'san', 'santa', 'mc', 'van', 'von', 'da', 'dos'], true)) {
                $pend .= mb_strtolower($w).' ';

                continue;
            }
            $out[] = $pend.$w;
            $pend = '';
        }

        return $out;
    }

    private function pareceNombre(string $l, bool $suelto = false): bool
    {
        $l = trim($l);
        if (mb_strlen($l) < 4 || mb_strlen($l) > 60 || preg_match('/[\d@:|\/•,;()]/u', $l) || $this->titulo($l)) {
            return false;
        }
        $p = self::plano($l);
        if (preg_match('/\b(curriculum|curriculo|vitae|hoja de vida|resume|cv|perfil|tecnico|tecnica|licenciad|ingenier|bachiller|estudiante|profesional|asistente|auxiliar|contador|contadora|gerente|administrador|administradora|secretaria|docente|mecanico|vendedor|operario|chofer|conductor|enfermera|enfermero|cajera|cajero|en|con|para|por|el|las|desarrollador|developer|engineer|manager|analista|disenador|disenadora|especialista|asesor|asesora|maestra|maestro|cocinero|supervisor|supervisora)\b/', $p)
            || Nacionalidades::codigoDe($l) || preg_match('/^(solter|casad|divorciad|viud)/iu', $l)) {
            return false;
        }
        $w = preg_split('/\s+/u', $l);
        $n = count(array_filter($w, fn ($x) => !in_array(mb_strtolower($x), ['de', 'del', 'la', 'las', 'los', 'y'], true)));
        if ($n < ($suelto ? 1 : 2) || $n > 6) {
            return false;
        }
        foreach ($w as $x) {
            if (!preg_match('/^(\p{Lu}[\p{L}\'’\-]*|de|del|la|las|los|y)$/u', $x)) {
                return false;
            }
        }

        return true;
    }

    private function repartirNombre(array &$d, string $nombre): void
    {
        // «LÓPEZ MARTÍNEZ, MARÍA JOSÉ»: apellidos primero.
        if (str_contains($nombre, ',')) {
            [$ap, $no] = array_map('trim', explode(',', $nombre, 2));
            $nombre = $no.' '.$ap;
        }
        $w = $this->palabras($nombre);
        $esNombre = fn ($x) => in_array(self::plano($x), self::NOMBRES, true);
        switch (count($w)) {
            case 1:
                $d['primer_nombre'] = $w[0];
                break;
            case 2:
                [$d['primer_nombre'], $d['primer_apellido']] = $w;
                break;
            case 3:
                if ($esNombre($w[1]) && !$esNombre($w[2])) {
                    [$d['primer_nombre'], $d['segundo_nombre'], $d['primer_apellido']] = $w;
                } else {
                    [$d['primer_nombre'], $d['primer_apellido'], $d['segundo_apellido']] = $w;
                }
                break;
            default:
                $d['primer_nombre'] = $w[0];
                $d['segundo_nombre'] = implode(' ', array_slice($w, 1, count($w) - 3));
                $d['primer_apellido'] = $w[count($w) - 2];
                $d['segundo_apellido'] = $w[count($w) - 1];
        }
        foreach (['primer_nombre', 'segundo_nombre', 'primer_apellido', 'segundo_apellido'] as $k) {
            if (isset($d[$k])) {
                $d[$k] = mb_substr($d[$k], 0, 60);
            }
        }
    }

    private function completarPais(array &$d, ?string $defecto): void
    {
        $codNac = $d['_nacionalidad_codigo'] ?? null;
        unset($d['_nacionalidad_codigo']);
        if (!empty($d['_licencia']) && !collect($d['habilidades'] ?? [])->contains(fn ($h) => str_contains(mb_strtolower($h), 'licencia'))) {
            $d['habilidades'][] = $d['_licencia'];
        }
        unset($d['_licencia']);
        $porTel = ['+505' => 'NI', '+506' => 'CR', '+504' => 'HN', '+503' => 'SV', '+502' => 'GT', '+507' => 'PA'][$d['telefono_codigo_pais'] ?? ''] ?? null;
        $codigos = Pais::codigos();
        if (empty($d['pais'])) {
            $d['pais'] = collect([$codNac, $porTel, $defecto, 'NI'])->first(fn ($c) => $c && in_array($c, $codigos, true));
        }
        $d['pais_residencia'] = collect([$porTel, $d['pais'] !== 'OT' ? $d['pais'] : null, $defecto, 'NI'])->first(fn ($c) => $c && in_array($c, $codigos, true) && $c !== 'OT');
        if (empty($d['telefono_codigo_pais']) && !empty($d['telefono'])) {
            $d['telefono_codigo_pais'] = Pais::de($d['pais_residencia'])['telefono'] ?? '+505';
        }
        // Nacionalidad: la escrita; si no, la del documento nacional.
        if (!$codNac && !empty($d['tipo_documento']) && in_array($d['tipo_documento'], ['cedula', 'cedula_cr'], true)) {
            $codNac = $d['pais'];
        }
        if ($codNac && ($n = Nacionalidades::lista()[$codNac] ?? null)) {
            $d['nacionalidad'] = ($d['sexo'] ?? null) === 'F' ? $n[2] : $n[1];
            if (empty($d['pais_nacimiento'])) {
                $d['pais_nacimiento'] = $codNac;
            }
        }
        if (empty($d['tipo_documento'])) {
            $this->avisos[] = 'No se encontró el número de cédula o documento.';
        }
    }

    private function limpiarVacios(array &$d): void
    {
        foreach ($d as $k => $v) {
            if ($v === null || $v === '' || $v === []) {
                unset($d[$k]);
            }
        }
    }

    private function unicos(array $lista, string $campo): array
    {
        $vistos = [];
        $out = [];
        foreach ($lista as $x) {
            $k = self::plano($x[$campo] ?? '');
            if ($k === '' || isset($vistos[$k])) {
                continue;
            }
            $vistos[$k] = true;
            $out[] = $x;
        }

        return $out;
    }

    // ───────────────────────── Fechas de un periodo

    /** Busca «Enero 2016 – Actualidad», «2015 - 2019», «03/2019 a 05/2020», «2010». */
    private function periodo(string $l): ?array
    {
        $a = Str::ascii(mb_strtolower($l));
        $f = '(?:(?:'.self::RE_MES.')\.?\s*(?:de\s+|del\s+)?(?:19|20)\d{2}|\d{1,2}[\/.\-](?:19|20)\d{2}|(?:19|20)\d{2})';
        if (preg_match('/(?:desde\s+|del?\s+)?('.$f.')\s*(?:-|–|—|a|al|hasta|to|\/)\s*('.$f.'|'.self::ACTUAL.')/u', $a, $m)) {
            $ini = $this->fecha($m[1], true);
            $actual = (bool) preg_match('/^'.self::ACTUAL.'$/u', $m[2]);
            $fin = $actual ? null : $this->fecha($m[2], true);

            return ['texto' => $m[0], 'inicio' => $ini, 'fin' => $fin, 'actual' => $actual, 'anio' => $actual ? null : (int) substr((string) $fin, 0, 4)];
        }
        if (preg_match('/(?:desde\s+)('.$f.')/u', $a, $m)) {
            return ['texto' => $m[0], 'inicio' => $this->fecha($m[1], true), 'fin' => null, 'actual' => true, 'anio' => null];
        }
        if (preg_match('/('.$f.')/u', $a, $m)) {
            $x = $this->fecha($m[1], true);

            return ['texto' => $m[0], 'inicio' => $x, 'fin' => $x, 'actual' => false, 'anio' => (int) substr((string) $x, 0, 4), 'solo' => true];
        }

        return null;
    }

    /** Quita el periodo de la línea y la parte en trozos («Cargo | Empresa | 2019»). */
    private function trozos(string $l, ?array $per): array
    {
        if ($per) {
            $pos = mb_stripos(Str::ascii(mb_strtolower($l)), $per['texto']);
            if ($pos !== false) {
                $l = mb_substr($l, 0, $pos).' '.mb_substr($l, $pos + mb_strlen($per['texto']));
            }
            $l = preg_replace('/\(\s*\)|\bdesde\b|\bhasta\b|\bdel?\s*$/iu', ' ', $l);
        }
        $p = preg_split('/\s+[|•·—–]\s+|\s+-\s+|\s*\|\s*|,\s+(?=\p{Lu})/u', $l);

        return array_values(array_filter(array_map(function ($x) {
            $x = trim($x, " \t,;:-–—|·•");
            $x = trim(rtrim($x, '('));
            if (str_starts_with($x, ')')) {
                $x = ltrim(substr($x, 1));
            }
            if (str_starts_with($x, '(') && !str_contains($x, ')')) {
                $x = ltrim(substr($x, 1));
            }
            while (str_ends_with($x, ')') && substr_count($x, ')') > substr_count($x, '(')) {
                $x = rtrim(substr($x, 0, -1));
            }
            if (substr_count($x, '(') > substr_count($x, ')')) {
                $x .= ')';
            }
            if (preg_match('/^\(([^()]*)\)$/u', $x, $m)) {
                $x = $m[1];
            }

            $x = trim($x, " \t");
            $x = preg_match('/\b\p{Lu}\.\s?\p{Lu}\.$/u', $x) ? $x : rtrim($x, '.');

            return trim($x);
        }, $p), fn ($x) => $x !== '' && mb_strlen($x) > 1));
    }

    // ───────────────────────── Experiencia

    private function experiencias(array $lineas): array
    {
        $out = [];
        $act = null;
        $cerrar = function () use (&$act, &$out) {
            if ($act && ($act['cargo'] ?? $act['empresa'] ?? $act['desc'] ?? null)) {
                $out[] = $this->armarExperiencia($act);
            }
            $act = null;
        };
        $prevDesc = false;
        foreach ($lineas as $l) {
            if (preg_match('/^(cargo|puesto|posici[oó]n|empresa|instituci[oó]n|lugar de trabajo|centro de trabajo|empleador|periodo|per[ií]odo|fecha|tiempo|duraci[oó]n|funciones|responsabilidades|logros|actividades|descripci[oó]n|jornada|ubicaci[oó]n)\s*:\s*(.*)$/iu', $l, $m)) {
                $k = self::plano($m[1]);
                $v = trim($m[2]);
                $campo = match (true) {
                    in_array($k, ['cargo', 'puesto', 'posicion'], true) => 'cargo',
                    in_array($k, ['empresa', 'institucion', 'lugar de trabajo', 'centro de trabajo', 'empleador'], true) => 'empresa',
                    in_array($k, ['periodo', 'fecha', 'tiempo', 'duracion'], true) => 'periodo',
                    $k === 'jornada' => 'jornada',
                    $k === 'ubicacion' => 'ubicacion',
                    default => 'desc',
                };
                if (in_array($campo, ['cargo', 'empresa'], true) && $act && !empty($act[$campo])) {
                    $cerrar();
                }
                $act ??= [];
                if ($campo === 'periodo') {
                    $act['per'] = $this->periodo($v) ?? ['texto' => $v, 'inicio' => null, 'fin' => null, 'actual' => false, 'duracion' => $v];
                } elseif ($campo === 'desc') {
                    if ($v !== '') {
                        $act['desc'][] = $v;
                    }
                    $prevDesc = true;

                    continue;
                } else {
                    $act[$campo] = $v;
                }
                $prevDesc = false;

                continue;
            }
            if ($this->esViñeta($l)) {
                $act ??= [];
                $act['desc'][] = $this->sinViñeta($l);
                $prevDesc = true;

                continue;
            }
            $per = $this->periodo($l);
            if ($per && !empty($per['solo']) && !preg_match('/^\s*\(?\d{4}\)?\s*$/', $l) && !preg_match('/\b(19|20)\d{2}\b\s*$/', trim($l, ' .)'))) {
                $per = null; // un año suelto dentro de una frase no es el periodo
            }
            // Renglón que sigue la frase anterior (empieza en minúscula o la frase quedó sin punto).
            if (!$per && $act && !empty($act['desc']) && (preg_match('/^\p{Ll}/u', $l) || ($prevDesc && !preg_match('/[.!?:;]$/u', end($act['desc'])) && mb_strlen($l) <= 60 && !preg_match(self::CARGO, $l) && !preg_match(self::EMPRESA, $l)))) {
                $act['desc'][count($act['desc']) - 1] .= ' '.$l;
                $prevDesc = true;

                continue;
            }
            $palabras = str_word_count(Str::ascii($l));
            $completo = $act && !empty($act['cargo']) && !empty($act['empresa']);
            $esDesc = !$per && ($prevDesc && preg_match('/^\p{Ll}/u', $l) || (mb_strlen($l) > 75) || $palabras >= 8 || preg_match('/(,| y| de| en| para| con)$/u', $l)
                || ($completo && !str_contains($l, ' | ') && (str_contains($l, ',') || $palabras >= 5) && !preg_match(self::CARGO, $l) && !preg_match(self::EMPRESA, $l))
                || (preg_match('/\.$/', $l) && $palabras >= 5 && !preg_match(self::EMPRESA, $l)));
            if ($esDesc) {
                $act ??= [];
                $act['desc'][] = $l;
                $prevDesc = true;

                continue;
            }
            $trozos = $this->trozos($l, $per);
            // ¿Empieza otro trabajo?
            if ($act !== null) {
                $tieneFecha = isset($act['per']);
                $tieneTexto = !empty($act['cargo']) || !empty($act['empresa']);
                if (($per && $tieneFecha) || ($tieneFecha && $tieneTexto && ($prevDesc || $trozos && !empty($act['cargo']) && !empty($act['empresa'])))
                    || (!$per && $tieneTexto && $prevDesc)) {
                    $cerrar();
                }
            }
            $act ??= [];
            if ($per) {
                $act['per'] = $per;
            }
            $antes = count($act['desc'] ?? []);
            foreach ($trozos as $t) {
                $this->ubicarTrozoTrabajo($act, $t);
            }
            $prevDesc = count($act['desc'] ?? []) > $antes;
        }
        $cerrar();

        return $out;
    }

    private function ubicarTrozoTrabajo(array &$act, string $t): void
    {
        // «Auxiliar Contable en Distribuidora La Fe»
        if (empty($act['cargo']) && empty($act['empresa']) && mb_strlen($t) <= 120 && preg_match('/^(.{3,60}?)\s+(?:en|at|para)\s+(.{3,})$/u', $t, $m) && (preg_match(self::CARGO, $m[1]) || preg_match(self::EMPRESA, $m[2]))) {
            $act['cargo'] = $m[1];
            $act['empresa'] = $m[2];

            return;
        }
        if (str_word_count(Str::ascii($t)) >= 8 || mb_strlen($t) > 80) {
            $act['desc'][] = $t;

            return;
        }
        $esEmpresa = preg_match(self::EMPRESA, $t) && !preg_match(self::CARGO, $t);
        $esCargo = preg_match(self::CARGO, $t) && !preg_match(self::EMPRESA, $t);
        if (preg_match('/^[\p{L} ]+,\s*[\p{L} ]+$/u', $t) && !$esEmpresa && !$esCargo && (!empty($act['cargo']) || !empty($act['empresa']))) {
            $act['ubicacion'] ??= $t; // «Managua, Nicaragua»

            return;
        }
        if ($esEmpresa && empty($act['empresa'])) {
            $act['empresa'] = $t;
        } elseif ($esCargo && empty($act['cargo'])) {
            $act['cargo'] = $t;
        } elseif (empty($act['cargo'])) {
            $act['cargo'] = $t;
        } elseif (empty($act['empresa'])) {
            $act['empresa'] = $t;
        } else {
            $act['desc'][] = $t;
        }
    }

    private function armarExperiencia(array $a): array
    {
        $per = $a['per'] ?? null;

        return array_filter([
            'cargo' => isset($a['cargo']) ? mb_substr($this->titulo2($a['cargo']), 0, 150) : null,
            'empresa' => isset($a['empresa']) ? mb_substr($this->titulo2($a['empresa']), 0, 200) : null,
            'descripcion' => !empty($a['desc']) ? mb_substr($this->parrafo(array_map(fn ($x) => '• '.$x, $a['desc'])), 0, 1000) : null,
            'fecha_inicio' => $per['inicio'] ?? null,
            'fecha_fin' => ($per && !$per['actual']) ? ($per['fin'] ?? null) : null,
            'duracion' => ($per && !$per['inicio']) ? mb_substr($per['texto'], 0, 255) : null,
            'ubicacion' => isset($a['ubicacion']) ? mb_substr($a['ubicacion'], 0, 255) : null,
            'jornada' => isset($a['jornada']) ? mb_substr($a['jornada'], 0, 255) : null,
        ], fn ($v) => $v !== null && $v !== '');
    }

    // ───────────────────────── Estudios y cursos

    private function estudios(array $lineas, bool $cursos): array
    {
        $out = [];
        if ($cursos) {
            // Un curso por línea: «Excel Avanzado – INATEC (2017)».
            foreach ($lineas as $l) {
                $l = $this->sinViñeta($l);
                if (mb_strlen($l) < 3) {
                    continue;
                }
                $per = $this->periodo($l);
                $t = $this->trozos($l, $per);
                if (!$t) {
                    continue;
                }
                $inst = null;
                foreach ($t as $i => $x) {
                    if ($i > 0 && preg_match(self::INSTITUCION, $x)) {
                        $inst = $x;
                        unset($t[$i]);
                        break;
                    }
                }
                $t = array_values($t);
                $out[] = array_filter([
                    'nivel' => 'curso', 'titulo' => mb_substr($this->titulo2($t[0]), 0, 200),
                    'institucion' => $inst ? mb_substr($inst, 0, 200) : (isset($t[1]) ? mb_substr($t[1], 0, 200) : null),
                    'anio' => $per['anio'] ?? null, 'periodo' => ($per && empty($per['solo'])) ? $per['texto'] : null,
                ]);
            }

            return $out;
        }
        $act = null;
        $cerrar = function () use (&$act, &$out) {
            if ($act && (!empty($act['titulo']) || !empty($act['institucion']))) {
                $out[] = $this->armarEstudio($act);
            }
            $act = null;
        };
        foreach ($lineas as $l) {
            if (preg_match('/^(universidad|universitari[oa]|t[eé]cnico|curso|secundaria|primaria|preescolar|maestr[ií]a|posgrado)\s*:\s*(.+)$/iu', $l, $m)) {
                $l = $m[2];
                $nivelEtq = ['universitario' => 'universidad', 'universitaria' => 'universidad', 'maestria' => 'universidad', 'posgrado' => 'universidad'][self::plano($m[1])] ?? self::plano($m[1]);
                if ($act && (!empty($act['titulo']) || !empty($act['institucion']))) {
                    $cerrar();
                }
                $act = ['nivel' => $nivelEtq];
            }
            if (preg_match('/^(t[ií]tulo|carrera|grado|nivel|instituci[oó]n|colegio|centro de estudios|a[nñ]o|periodo|per[ií]odo|fecha)\s*:\s*(.+)$/iu', $l, $m)) {
                $k = self::plano($m[1]);
                $campo = match (true) {
                    in_array($k, ['titulo', 'carrera', 'grado', 'nivel'], true) => 'titulo',
                    in_array($k, ['ano', 'periodo', 'fecha'], true) => 'per',
                    default => 'institucion',
                };
                if ($campo !== 'per' && $act && !empty($act[$campo])) {
                    $cerrar();
                }
                $act ??= [];
                if ($campo === 'per') {
                    $act['per'] = $this->periodo($m[2]);
                } else {
                    $act[$campo] = $m[2];
                }

                continue;
            }
            $l = $this->sinViñeta($l);
            $per = $this->periodo($l);
            $partidos = [];
            foreach ($this->trozos($l, $per) as $t) {
                // «Técnico en Contabilidad en CTP de Cartago» → título + institución.
                if (preg_match('/^(.{3,}?\S)\s+en\s+(?!.*\sen\s)(.{3,})$/u', $t, $m) && preg_match(self::INSTITUCION, $m[2]) && !preg_match(self::INSTITUCION, $m[1])) {
                    array_push($partidos, $m[1], $m[2]);
                } else {
                    $partidos[] = $t;
                }
            }
            $niveles = ['universidad', 'tecnico', 'curso', 'secundaria', 'primaria', 'preescolar', 'universitario', 'tecnico superior', 'maestria', 'posgrado'];
            $inicia = false;
            foreach ($partidos as $t) {
                if (in_array(self::plano($t), $niveles, true)) {
                    continue;
                }
                if (!preg_match(self::INSTITUCION, $t) || preg_match('/^(licenciatura|ingenier|t[eé]cnico|bachiller|maestr|doctorado|diplomado|curso|carrera)/iu', $t)) {
                    $inicia = true;
                }
            }
            if ($act !== null && (($per && isset($act['per']) && !empty($act['titulo'])) || ($inicia && !empty($act['titulo']) && (isset($act['per']) || !empty($act['institucion']))))) {
                $cerrar();
            }
            $act ??= [];
            if ($per) {
                $act['per'] = $per;
            }
            foreach ($partidos as $t) {
                if (in_array(self::plano($t), $niveles, true)) {
                    $act['nivel'] = ['universitario' => 'universidad', 'maestria' => 'universidad', 'posgrado' => 'universidad', 'tecnico superior' => 'tecnico'][self::plano($t)] ?? self::plano($t);

                    continue;
                }
                $esInst = preg_match(self::INSTITUCION, $t) && !preg_match('/^(licenciatura|ingenier|t[eé]cnico|bachiller|maestr|doctorado|diplomado|curso|carrera|t[ií]tulo)/iu', $t);
                if ($esInst && empty($act['institucion'])) {
                    $act['institucion'] = $t;
                } elseif (empty($act['titulo'])) {
                    $act['titulo'] = $t;
                } elseif (empty($act['institucion'])) {
                    $act['institucion'] = $t;
                } else {
                    $act['detalle'][] = $t;
                }
            }
        }
        $cerrar();

        return $out;
    }

    private function armarEstudio(array $a): array
    {
        $per = $a['per'] ?? null;
        $todo = self::plano(($a['titulo'] ?? '').' '.($a['institucion'] ?? ''));
        $nivel = match (true) {
            isset($a['nivel']) => $a['nivel'],
            (bool) preg_match('/^(curso|taller|seminario|diplomado|certificad|capacitaci)/', self::plano($a['titulo'] ?? '')) => 'curso',
            (bool) preg_match('/\b(licenciad|licenciatura|ingenier|maestr|master|doctorado|posgrado|postgrado|especialidad|especializacion|universidad|universitari|bachelor|arquitect|medicina|derecho|abogad|bachillerato universitario)\w*/', $todo) && !preg_match('/\b(tecnico|ctp|cindea|colegio)\b/', $todo) => 'universidad',
            (bool) preg_match('/\b(tecnic|inatec|\bina\b|ctp|tecnologo|instituto tecnologico)\w*/', $todo) => 'tecnico',
            (bool) preg_match('/\b(bachiller|bachillerato|secundaria|colegio|liceo|educacion media|ciclo basico|instituto nacional|noveno|undecimo|quinto ano)\w*/', $todo) => 'secundaria',
            (bool) preg_match('/\b(primaria|escuela|sexto grado)\b/', $todo) => 'primaria',
            (bool) preg_match('/\b(preescolar|kinder)\b/', $todo) => 'preescolar',
            default => 'curso',
        };

        return array_filter([
            'nivel' => $nivel,
            'titulo' => isset($a['titulo']) ? mb_substr($this->titulo2($a['titulo']), 0, 200) : null,
            'institucion' => isset($a['institucion']) ? mb_substr($this->titulo2($a['institucion']), 0, 200) : null,
            'anio' => $per['anio'] ?? (isset($per['inicio']) && !empty($per['actual']) ? null : null),
            'periodo' => ($per && empty($per['solo'])) ? mb_substr($per['texto'], 0, 255) : null,
            'detalle' => !empty($a['detalle']) ? mb_substr(implode(' · ', $a['detalle']), 0, 500) : null,
        ], fn ($v) => $v !== null && $v !== '');
    }

    // ───────────────────────── Idiomas, habilidades, referencias

    private function idiomas(array $lineas): array
    {
        $nombres = ['espanol' => 'Español', 'castellano' => 'Español', 'ingles' => 'Inglés', 'frances' => 'Francés', 'portugues' => 'Portugués', 'italiano' => 'Italiano', 'aleman' => 'Alemán', 'chino' => 'Chino mandarín', 'mandarin' => 'Chino mandarín', 'japones' => 'Japonés', 'coreano' => 'Coreano', 'arabe' => 'Árabe', 'ruso' => 'Ruso', 'miskito' => 'Miskito', 'misquito' => 'Miskito', 'garifuna' => 'Garífuna', 'creole' => 'Creole', 'criollo' => 'Creole', 'mayangna' => 'Mayangna', 'nahuatl' => 'Náhuatl', 'english' => 'Inglés', 'spanish' => 'Español', 'french' => 'Francés', 'lesco' => 'LESCO (lengua de señas)', 'lensni' => 'Lengua de señas', 'senas' => 'Lengua de señas', 'hebreo' => 'Hebreo', 'holandes' => 'Neerlandés', 'neerlandes' => 'Neerlandés'];
        $out = [];
        $piezas = [];
        foreach ($lineas as $l) {
            foreach (preg_split('/\s*[,;•|·]\s*|\s+y\s+(?=\p{Lu})/u', $this->sinViñeta($l)) as $p) {
                if (trim($p) !== '') {
                    $piezas[] = trim($p);
                }
            }
        }
        foreach ($piezas as $i => $p) {
            $pl = self::plano($p);
            $idioma = null;
            foreach ($nombres as $k => $v) {
                if (preg_match('/\b'.$k.'\b/', $pl)) {
                    $idioma = $v;
                    break;
                }
            }
            if (!$idioma) {
                // «Intermedio» suelto debajo del idioma anterior.
                if ($out && !isset($out[count($out) - 1]['_ok']) && ($n = $this->nivelIdioma($pl))) {
                    $out[count($out) - 1]['nivel'] = $n;
                    $out[count($out) - 1]['_ok'] = true;
                }

                continue;
            }
            $nivel = $this->nivelIdioma($pl);
            $out[] = ['idioma' => $idioma, 'nivel' => $nivel ?? 'intermedio'] + ($nivel ? ['_ok' => true] : []);
        }
        foreach ($out as &$x) {
            if (!isset($x['_ok']) && $x['idioma'] === 'Español') {
                $x['nivel'] = 'nativo';
            }
            unset($x['_ok']);
        }

        return $out;
    }

    private function nivelIdioma(string $pl): ?string
    {
        if (preg_match('/(\d{2,3})\s*%/', $pl, $m) || preg_match('/\b(\d{2,3})\b/', $pl, $m)) {
            $n = (int) $m[1];

            return $n >= 95 ? 'nativo' : ($n >= 70 ? 'avanzado' : ($n >= 40 ? 'intermedio' : 'basico'));
        }

        return match (true) {
            (bool) preg_match('/\b(nativ|materna|materno|natal|native|lengua madre)\w*/', $pl) => 'nativo',
            (bool) preg_match('/\b(avanzad|fluid|bilingue|alto|excelente|c1|c2|advanced|fluent|dominio)\w*/', $pl) => 'avanzado',
            (bool) preg_match('/\b(intermedi|medio|b1|b2|conversacional|regular|bueno|intermediate)\w*/', $pl) => 'intermedio',
            (bool) preg_match('/\b(basic|bajo|elemental|a1|a2|principiante|basico|beginner)\w*/', $pl) => 'basico',
            default => null,
        };
    }

    private function habilidades(array $lineas): array
    {
        $out = [];
        foreach ($lineas as $l) {
            $l = $this->sinViñeta($l);
            $partes = (substr_count($l, ',') >= 1 && mb_strlen($l) <= 220 && !preg_match('/\.\s+\p{Lu}/u', $l))
                ? preg_split('/\s*[,;·•|]\s*|\s+y\s+(?=\p{Ll}*\p{Lu}?)(?=\S+$)/u', $l)
                : preg_split('/\s*[;·•|]\s*/u', $l);
            foreach ($partes as $p) {
                $p = trim($p, " \t.-–—*");
                if (mb_strlen($p) >= 2 && mb_strlen($p) <= 150 && !preg_match('/^\d+%?$/', $p)) {
                    $out[] = mb_strtoupper(mb_substr($p, 0, 1)).mb_substr($p, 1);
                }
            }
        }

        return $out;
    }

    private function referencias(array $lineas): array
    {
        $lineas = $this->referenciasParalelas($lineas);
        $out = [];
        $act = null;
        $cerrar = function () use (&$act, &$out) {
            if ($act && !empty($act['nombre'])) {
                $out[] = array_filter([
                    'tratamiento' => $act['tratamiento'] ?? null,
                    'nombre' => mb_substr($act['nombre'], 0, 150),
                    'telefono' => $act['telefono'] ?? null,
                    'correo' => $act['correo'] ?? null,
                    'detalle' => !empty($act['detalle']) ? mb_substr(implode(' · ', $act['detalle']), 0, 255) : null,
                ]);
            }
            $act = null;
        };
        foreach ($lineas as $l) {
            $l = $this->sinViñeta($l);
            if (preg_match('/^(disponibles? a solicitud|a solicitud|se presentar[aá]n|available upon request)/iu', $l)) {
                continue;
            }
            $tel = null;
            if (preg_match('/(?:\+?\(?50[2-7]\)?[\s.\-]*)?(?<!\d)([2-9]\d{3})[\s.\-]?(\d{4})(?!\d)/u', $l, $m)) {
                $tel = $m[1].' '.$m[2];
                $l = trim(str_replace($m[0], ' ', $l));
            }
            $correo = null;
            if (preg_match('/[A-Za-z0-9._%+\-]+@[A-Za-z0-9.\-]+\.[A-Za-z]{2,}/u', $l, $m)) {
                $correo = strtolower($m[0]);
                $l = trim(str_replace($m[0], ' ', $l));
            }
            $l = trim(preg_replace('/\b(tel[eé]fono|tel|cel(?:ular)?|m[oó]vil|whatsapp|correo|e-?mail|contacto)\b\.?\s*:?/iu', '', $l), " \t:-–—|,.");
            $trozos = $l === '' ? [] : $this->trozos($l, null);
            $primero = $trozos[0] ?? null;
            [$trat, $sinTrat] = $primero ? $this->tratamiento($primero) : [null, null];
            $esNombre = $primero && ($trat || $this->pareceNombre($sinTrat));
            if ($esNombre && $act && !empty($act['nombre']) && (!empty($act['telefono']) || !empty($act['detalle']) || !empty($act['correo']))) {
                $cerrar();
            }
            if ($esNombre && (!$act || empty($act['nombre']))) {
                $act ??= [];
                $act['nombre'] = $this->titulo2($sinTrat);
                if ($trat) {
                    $act['tratamiento'] = $trat;
                }
                array_shift($trozos);
            }
            $act ??= [];
            foreach ($trozos as $t) {
                $act['detalle'][] = $t;
            }
            if ($tel) {
                if (!empty($act['telefono'])) {
                    $act['detalle'][] = 'Tel. '.$tel;
                } else {
                    $act['telefono'] = $tel;
                }
            }
            if ($correo) {
                $act['correo'] = $correo;
            }
        }
        $cerrar();

        return $out;
    }

    /** «Lic. Jorge … | Sra. Patricia …» (dos referencias lado a lado) → una después de la otra. */
    private function referenciasParalelas(array $lineas): array
    {
        $esNombre = function (string $p): bool {
            [$t, $sin] = $this->tratamiento(trim($p));

            return (bool) ($t || $this->pareceNombre($sin));
        };
        $out = [];
        for ($i = 0; $i < count($lineas); $i++) {
            $p = explode(' | ', $lineas[$i]);
            if (count($p) < 2 || !collect($p)->every($esNombre)) {
                $out[] = $lineas[$i];

                continue;
            }
            $grupos = array_map(fn ($x) => [$x], $p);
            $k = count($p);
            $j = $i + 1;
            $rr = 0;
            while ($j < count($lineas)) {
                $q = explode(' | ', $lineas[$j]);
                if (count($q) >= 2 && collect($q)->every($esNombre)) {
                    break;
                }
                if (count($q) === $k) {
                    foreach ($q as $n => $x) {
                        $grupos[$n][] = $x;
                    }
                } else {
                    $grupos[$rr % $k][] = $lineas[$j];
                    $rr++;
                }
                $j++;
            }
            foreach ($grupos as $g) {
                array_push($out, ...$g);
            }
            $i = $j - 1;
        }

        return $out;
    }

    private function tratamiento(string $s): array
    {
        if (preg_match('/^((?:lic|licda|licdo|ing|inga|dr|dra|sr|sra|srta|msc|m\.sc|mba|prof|profa|arq|mtro|mtra|don|doña|dona|pbro|pastor)\.?)\s+(.+)$/iu', $s, $m)) {
            $t = rtrim($m[1], '.');
            $t = mb_strtoupper(mb_substr($t, 0, 1)).mb_strtolower(mb_substr($t, 1));

            return [mb_substr($t.(in_array(mb_strtolower($t), ['don', 'doña', 'dona', 'pastor'], true) ? '' : '.'), 0, 20), trim($m[2])];
        }

        return [null, $s];
    }
}
