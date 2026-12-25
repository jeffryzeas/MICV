<?php

namespace App\Services\Iglesia;

use App\Models\Cliente;
use App\Models\DocumentoBloqueado;
use App\Models\Iglesia\Miembro;
use App\Models\Iglesia\Nino;
use App\Models\Iglesia\Perfil;
use App\Models\User;
use App\Services\CedulaValidator;
use App\Support\Archivos;
use App\Support\Documentos;
use App\Support\Iglesia;
use App\Support\Pais;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Guarda la ficha del miembro y, si corresponde, su ficha en Mi CV. */
class Miembros
{
    /** Desde esta edad la persona puede tener su ficha en Mi CV (es para buscar trabajo). */
    public const EDAD_CV = 16;

    public function guardar(Request $r, ?Miembro $m = null, ?Nino $nino = null): Miembro
    {
        $d = $this->validar($r, $m);
        $foto = $r->hasFile('foto') ? Archivos::guardarImagen($r->file('foto'), 'iglesia/miembros', 900) : null;
        $borrar = null;

        try {
            $m = DB::transaction(function () use ($r, $d, $m, $foto, $nino, &$borrar) {
                $nuevo = $m === null;
                $m ??= new Miembro;
                $borrar = ($foto || $r->boolean('quitar_foto')) ? $m->foto : null;
                if ($foto || $r->boolean('quitar_foto')) {
                    $d['foto'] = $foto;
                }
                $antes = $nuevo ? [] : $m->only(['campo_id', 'espiritu_santo', 'bautizado_en', 'fecha_conversion']);
                if ($nuevo) {
                    $d['codigo'] = Perfil::siguiente(Iglesia::negocioId(), 'miembro', 'M', 4, false);
                } else {
                    unset($d['estado']); // el estado cambia por el historial, no por la ficha
                }
                $m->fill($d)->save();
                $this->historiaInicial($m, $antes, $nuevo);
                $this->pareja($m);
                if ($nino) {
                    $nino->update(['miembro_id' => $m->id]);
                    if (!$m->foto && Archivos::existe($nino->foto)) {
                        $m->update(['foto' => $this->copiarFoto($nino->foto)]);
                    }
                }
                if ($r->boolean('en_micv')) {
                    $this->pasarAMiCv($m, $r->user());
                }

                return $m;
            });
        } catch (\Throwable $e) {
            Archivos::borrar($foto);
            throw $e;
        }
        Archivos::borrar($borrar);

        return $m->refresh();
    }

    private function validar(Request $r, ?Miembro $m): array
    {
        $r->merge(['numero_documento' => Documentos::limpiar($r->input('tipo_documento'), $r->input('numero_documento'))]);
        $neg = Iglesia::negocioId();
        $fecha = ['nullable', 'date', 'before_or_equal:today', 'after:1900-01-01'];
        $d = $r->validate([
            'primer_nombre' => 'required|string|max:60', 'segundo_nombre' => 'nullable|string|max:60', 'primer_apellido' => 'required|string|max:60', 'segundo_apellido' => 'nullable|string|max:60',
            'sexo' => ['required', Rule::in(['M', 'F'])], 'fecha_nacimiento' => $fecha,
            'pais' => ['required', Rule::in(Pais::codigos())], 'tipo_documento' => ['nullable', 'required_with:numero_documento', Rule::in(array_keys(Pais::todosLosDocumentos()))], 'numero_documento' => 'nullable|string|max:40',
            'estado_civil' => 'nullable|string|max:40', 'conyuge' => 'nullable|string|max:150', 'conyuge_id' => ['nullable', 'integer', Rule::exists('igl_miembros', 'id')->where('cyber_id', $neg)],
            'telefono_codigo' => 'nullable|string|max:8', 'telefono' => 'nullable|string|max:40', 'correo' => 'nullable|email|max:150',
            'direccion' => 'nullable|string|max:255', 'municipio' => 'nullable|string|max:100', 'departamento' => 'nullable|string|max:100', 'profesion' => 'nullable|string|max:120',
            'campo_id' => ['nullable', 'integer', Rule::exists('igl_campos', 'id')->where('cyber_id', $neg)],
            'estado' => [$m ? 'nullable' : 'required', Rule::in(['catecumeno', 'activo', 'pasivo'])],
            'fecha_conversion' => $fecha, 'fecha_ingreso' => $fecha, 'procedencia' => 'nullable|string|max:200', 'bautizado_en' => $fecha, 'bautismo_lugar' => 'nullable|string|max:200',
            'espiritu_santo' => 'nullable|boolean', 'espiritu_santo_en' => $fecha, 'ministerio' => 'nullable|string|max:200', 'notas' => 'nullable|string|max:3000',
            'foto' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:51200'],
        ], [], ['primer_nombre' => 'primer nombre', 'primer_apellido' => 'primer apellido', 'numero_documento' => 'número de documento', 'bautizado_en' => 'fecha de bautismo', 'espiritu_santo_en' => 'fecha del bautismo del Espíritu Santo']);
        unset($d['foto']);
        $d['espiritu_santo'] = $r->boolean('espiritu_santo') || filled($d['espiritu_santo_en'] ?? null);
        if (!$d['numero_documento']) {
            $d['numero_documento'] = $d['tipo_documento'] = null;
        } else {
            $this->validarDocumento($d, $m);
        }
        if (!Iglesia::esJefe()) {
            unset($d['notas']); // las notas pastorales las escribe y las ve solo quien dirige
        }
        if ($m && (int) ($d['conyuge_id'] ?? 0) === $m->id) {
            $d['conyuge_id'] = null;
        }

        return $d;
    }

    /** Las mismas reglas de documentos de Mi CV (cédula, DIMEX, código de persona…). */
    private function validarDocumento(array &$d, ?Miembro $m): void
    {
        if (!array_key_exists($d['tipo_documento'], Pais::de($d['pais'])['documentos'])) {
            throw ValidationException::withMessages(['tipo_documento' => 'Ese tipo de documento no corresponde al país elegido.']);
        }
        if ($d['tipo_documento'] === 'cedula') {
            $v = CedulaValidator::validar($d['numero_documento']);
            if (!$v['valida']) {
                throw ValidationException::withMessages(['numero_documento' => 'Cédula inválida: '.implode(' | ', $v['errores'])]);
            }
            $d['fecha_nacimiento'] = $v['fecha_nacimiento'];
        } else {
            $v = Documentos::validar($d['tipo_documento'], $d['numero_documento']);
            if (!$v['valida']) {
                throw ValidationException::withMessages(['numero_documento' => $v['errores'][0]]);
            }
            $d['fecha_nacimiento'] = ($d['fecha_nacimiento'] ?? null) ?: ($v['fecha_nacimiento'] ?? null);
        }
        // Se mira en toda la iglesia (también en los otros campos), sin mostrar datos de otro campo.
        $otro = Miembro::withoutGlobalScopes()->where('cyber_id', Iglesia::negocioId())->whereNull('deleted_at')->where('tipo_documento', $d['tipo_documento'])
            ->where('numero_documento', $d['numero_documento'])->when($m, fn ($q) => $q->whereKeyNot($m->id))->first();
        if ($otro) {
            $suyo = !Iglesia::campoFijo() || (int) $otro->campo_id === Iglesia::campoFijo();
            throw ValidationException::withMessages(['numero_documento' => $suyo ? "Ese documento ya es de {$otro->nombreCompleto()} ({$otro->codigo})." : 'Esa persona ya es miembro en otro campo. Pida el cambio de campo a la iglesia madre.']);
        }
    }

    private function historiaInicial(Miembro $m, array $antes, bool $nuevo): void
    {
        if ($nuevo) {
            if ($m->fecha_conversion) {
                $m->anotar('conversion', $m->fecha_conversion);
            }
            $f = $m->fecha_ingreso ?: now()->toDateString();
            $h = $m->anotar('nota', $f, 'Ingresó al registro como '.mb_strtolower($m->estadoLegible()).($m->procedencia ? '. Viene de '.$m->procedencia : '').'.');
            $h->forceFill(['tipo' => $m->estado === 'catecumeno' ? 'catecumeno' : ($m->procedencia ? 'traslado_entrada' : ($m->estado === 'pasivo' ? 'pasivo' : 'ingreso')), 'estado_antes' => null])->save();
        } elseif ($m->fecha_conversion && !$antes['fecha_conversion']) {
            $m->anotar('conversion', $m->fecha_conversion);
        }
        if ($m->bautizado_en && ($nuevo || !$antes['bautizado_en'])) {
            $m->anotar('bautismo', $m->bautizado_en, $m->bautismo_lugar);
        }
        if ($m->espiritu_santo && ($nuevo || !$antes['espiritu_santo'])) {
            $m->anotar('espiritu_santo', $m->espiritu_santo_en ?: now()->toDateString());
        }
        if (!$nuevo && (int) $antes['campo_id'] !== (int) $m->campo_id) {
            $m->load('campo');
            $m->anotar('campo', now()->toDateString(), 'Pasó a '.($m->campo?->nombre ?? 'la iglesia madre').'.');
        }
    }

    /** El cónyuge que también es miembro queda enlazado de los dos lados. */
    public function pareja(Miembro $m): void
    {
        $otro = $m->conyuge_id ? Miembro::find($m->conyuge_id) : null;
        Miembro::where('conyuge_id', $m->id)->when($otro, fn ($q) => $q->whereKeyNot($otro->id))->update(['conyuge_id' => null]);
        if ($otro) {
            $m->forceFill(['conyuge' => $otro->nombreCompleto()])->saveQuietly();
            $otro->forceFill(['conyuge_id' => $m->id, 'conyuge' => $m->nombreCompleto()])->saveQuietly();
        }
    }

    public function copiarFoto(string $ruta): string
    {
        $nueva = 'iglesia/miembros/'.Str::random(32).'.'.pathinfo($ruta, PATHINFO_EXTENSION);
        Storage::disk(Archivos::DISCO)->copy($ruta, $nueva);

        return $nueva;
    }

    /** ¿Puede pasar a Mi CV? null = sí; si no, el motivo. */
    public static function impedimentoCv(Miembro $m): ?string
    {
        return match (true) {
            !$m->numero_documento => 'Falta el documento de identidad.',
            $m->edad() !== null && $m->edad() < self::EDAD_CV => 'Es menor de '.self::EDAD_CV.' años.',
            in_array($m->estado, ['fallecido'], true) => 'La ficha está cerrada.',
            default => null,
        };
    }

    /**
     * Enlaza al miembro con la base general de Mi CV por su documento. Si la persona ya estaba, solo se completan los datos
     * que tenía vacíos: la iglesia no cambia lo que la persona o un cyber ya habían puesto. La membresía no se copia.
     */
    public function pasarAMiCv(Miembro $m, ?User $autor): ?Cliente
    {
        if (self::impedimentoCv($m) || DocumentoBloqueado::estaBloqueado($m->numero_documento)) {
            return null;
        }
        $datos = [
            'primer_nombre' => $m->primer_nombre, 'segundo_nombre' => $m->segundo_nombre, 'primer_apellido' => $m->primer_apellido, 'segundo_apellido' => $m->segundo_apellido,
            'fecha_nacimiento' => $m->fecha_nacimiento, 'edad_calculada' => $m->edad(), 'sexo' => $m->sexo, 'estado_civil' => $m->estado_civil, 'telefono_codigo_pais' => $m->telefono_codigo,
            'telefono' => $m->telefono, 'correo' => $m->correo, 'direccion' => $m->direccion, 'profesion' => $m->profesion,
        ];
        $c = Cliente::where('tipo_documento', $m->tipo_documento)->where('numero_documento', $m->numero_documento)->lockForUpdate()->first();
        $propio = $m->cliente_propio && $c && (int) $m->cliente_id === (int) $c->id && !$c->user_id;
        if (!$c) {
            $c = Cliente::create(array_filter($datos, 'filled') + ['pais' => $m->pais, 'tipo_documento' => $m->tipo_documento, 'numero_documento' => $m->numero_documento, 'activo' => true, 'creado_por' => $autor?->id]);
            $propio = true;
        } else {
            $c->update(collect($datos)->filter(fn ($v, $k) => filled($v) && ($propio || blank($c->{$k})))->all());
        }
        if ($m->rutaFoto() && !$c->tieneFoto()) {
            $destino = 'fotos/'.Str::random(32).'.'.pathinfo($m->foto, PATHINFO_EXTENSION);
            Storage::disk(Archivos::DISCO)->copy($m->foto, $destino);
            $c->update(['foto' => $destino]);
        }
        $c->cybers()->syncWithoutDetaching([$m->cyber_id => ['registrado_por' => $autor?->id]]);
        $m->forceFill(['cliente_id' => $c->id, 'cliente_propio' => $propio])->save();

        return $c;
    }
}
