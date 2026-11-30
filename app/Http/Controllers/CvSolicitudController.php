<?php

namespace App\Http\Controllers;

use App\Models\Actividad;
use App\Models\Cliente;
use App\Models\Configuracion;
use App\Models\CvSolicitud;
use App\Models\Cyber;
use App\Services\ClienteGuardar;
use App\Services\CvDatos;
use App\Services\CvEjemplo;
use App\Services\Recaptcha;
use App\Support\AntiBot;
use App\Support\Archivos;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class CvSolicitudController extends Controller
{
    private function staff(Request $r): void
    {
        $u = $r->user();
        abort_unless($u?->activo && ($u->esAdmin() || ($u->rol === 'cyber' && $u->cyber?->activo)) && $u->tienePermiso('autoservicio'), 403);
    }

    private function registro(Request $r, string $id): CvSolicitud
    {
        $this->staff($r);

        return CvSolicitud::de($r->user())->findOrFail($id);
    }

    private function publico(string $token): CvSolicitud
    {
        abort_unless(preg_match('/^[a-zA-Z0-9]{64}$/D', $token), 404);
        $s = CvSolicitud::where('token_hash', hash('sha256', $token))->firstOrFail();
        if (! $s->abierto()) {
            abort(response()->view('solicitudes-cv.cerrado', [], 410)->withHeaders($this->cabeceras()));
        }

        return $s;
    }

    private function cabeceras(): array
    {
        return ['Cache-Control' => 'private, no-store', 'Referrer-Policy' => 'no-referrer', 'X-Robots-Tag' => 'noindex, nofollow', 'X-Content-Type-Options' => 'nosniff'];
    }

    private function acceso(Request $r, CvSolicitud $s): bool
    {
        return (int) $r->session()->get('cv_enlace.'.$s->id, 0) > now()->timestamp;
    }

    public function index(Request $r, bool $nuevo = false)
    {
        $this->staff($r);
        $estado = $r->query('estado');
        $base = CvSolicitud::de($r->user());
        $conteos = ['pendientes' => (clone $base)->whereNotNull('recibido_en')->whereNull('atendida_en')->whereNull('descartada_en')->count(), 'recibidas' => (clone $base)->whereNotNull('recibido_en')->count()];
        $solicitudes = $base->with(['cyber', 'creador'])->when($estado === 'pendientes', fn ($q) => $q->whereNotNull('recibido_en')->whereNull('atendida_en')->whereNull('descartada_en'))
            ->when($estado === 'recibidas', fn ($q) => $q->whereNotNull('recibido_en'))
            ->when($estado === 'disponibles', fn ($q) => $q->whereNull('recibido_en')->whereNull('revocado_en')->where('vence_en', '>', now()))
            ->latest()->paginate(20)->withQueryString();
        $cybers = $r->user()->esAdmin() ? Cyber::where('activo', true)->orderBy('nombre')->get() : collect();

        return response()->view('solicitudes-cv.index', compact('solicitudes', 'cybers', 'nuevo', 'conteos'))->withHeaders($this->cabeceras());
    }

    public function recibidas(Request $r)
    {
        $r->query->set('estado', 'recibidas');

        return $this->index($r);
    }

    public function ver(Request $r, string $id)
    {
        $s = $this->registro($r, $id);

        return response()->view('solicitudes-cv.ver', ['s' => $s, 'datos' => $s->datos ?? []])->withHeaders($this->cabeceras());
    }

    public function nuevo(Request $r)
    {
        return $this->index($r, true);
    }

    public function crear(Request $r)
    {
        $this->staff($r);
        if (! $r->user()->esAdmin()) {
            $r->merge(['cyber_id' => $r->user()->cyber_id]);
        }
        $d = $r->validate(['etiqueta' => 'required|string|max:100', 'minutos' => 'required|integer|min:15|max:43200', 'cyber_id' => 'nullable|integer|exists:cybers,id']);
        if (! Recaptcha::activo()) {
            return redirect()->route('solicitudes-cv.nuevo')->withInput()->withErrors(['seguridad' => 'Configure reCAPTCHA en el sistema antes de crear enlaces.']);
        }
        $cyber = $r->user()->esAdmin() ? ($d['cyber_id'] ?? null) : $r->user()->cyber_id;
        if ($cyber) {
            abort_unless(Cyber::whereKey($cyber)->where('activo', true)->exists(), 422);
        }
        $token = Str::random(64);
        $s = new CvSolicitud(['user_id' => $r->user()->id, 'cyber_id' => $cyber, 'etiqueta' => $d['etiqueta'], 'token_hash' => hash('sha256', $token), 'token' => $token, 'vence_en' => now()->addMinutes((int) $d['minutos'])]);
        $s->id = (string) Str::uuid();
        $s->save();
        Actividad::registrar('cv_enlace_crear', '#'.$s->id);

        return redirect()->route('solicitudes-cv.index')->with('mensaje', 'Enlace creado. Copie y compártalo únicamente con la persona que completará el CV.');
    }

    public function revocar(Request $r, string $id)
    {
        $s = $this->registro($r, $id);
        DB::transaction(function () use ($s) {
            $s = CvSolicitud::whereKey($s->id)->lockForUpdate()->firstOrFail();
            if (! $s->revocado_en) {
                $s->update(['revocado_en' => now()]);
            }
        });
        Actividad::registrar('cv_enlace_revocar', '#'.$s->id);

        return redirect()->route('solicitudes-cv.index')->with('mensaje', 'Enlace revocado. Los datos ya recibidos siguen disponibles para revisión.');
    }

    public function abrir(Request $r, string $token)
    {
        $s = $this->publico($token);

        return response()->view($this->acceso($r, $s) ? 'solicitudes-cv.formulario' : 'solicitudes-cv.acceso', ['s' => $s, 'token' => $token, 'clienteNuevo' => new Cliente, 'cybers' => collect()])->withHeaders($this->cabeceras());
    }

    public function entrar(Request $r, string $token)
    {
        $s = $this->publico($token);
        if (AntiBot::esRobot($r) || ($error = Recaptcha::verificar($r->input('recaptcha_token'), 'cv_enlace', true))) {
            return redirect()->route('cv-enlace.abrir', $token)->withErrors(['seguridad' => $error ?? 'Revise la verificación de seguridad.'])->withHeaders($this->cabeceras());
        }
        $r->session()->put('cv_enlace.'.$s->id, $s->vence_en->timestamp);

        return redirect()->route('cv-enlace.abrir', $token)->withHeaders($this->cabeceras());
    }

    public function ejemplo(Request $r, string $token, string $diseno)
    {
        $s = $this->publico($token);
        abort_unless($this->acceso($r, $s), 403);
        abort_unless(isset(CvDatos::DISENOS[$diseno]), 404);
        $paleta = $r->query('paleta', CvDatos::PALETAS_NUEVAS[$diseno] ?? 'marino');
        abort_unless(isset(Configuracion::PALETAS_PRO[$paleta]), 422);

        return response()->view('cv.'.$diseno, CvDatos::armar(CvEjemplo::cliente(), $diseno, $paleta, false) + ['modoPantalla' => false])->withHeaders($this->cabeceras());
    }

    public function recibir(Request $r, string $token, ClienteGuardar $guardar)
    {
        $s = $this->publico($token);
        abort_unless($this->acceso($r, $s), 403, 'La verificación venció. Abra de nuevo el enlace.');
        if (AntiBot::esRobot($r) || ($error = Recaptcha::verificar($r->input('recaptcha_token'), 'cv_solicitud', true))) {
            return redirect()->route('cv-enlace.abrir', $token)->withInput($r->except(['recaptcha_token', '_token']))->withErrors(['seguridad' => $error ?? 'Revise la verificación de seguridad.'])->withHeaders($this->cabeceras());
        }
        $op = $r->validate(['diseno' => ['required', Rule::in(array_keys(CvDatos::DISENOS))], 'paleta' => ['required', Rule::in(array_keys(Configuracion::PALETAS_PRO))], 'idioma' => 'required|in:es,en', 'acepto' => 'accepted']);
        unset($op['acepto']);
        $datos = $guardar->validarRecepcion($r);
        $foto = $r->hasFile('foto') ? Archivos::guardarImagen($r->file('foto'), 'solicitudes-cv/'.$s->id, 900) : null;
        try {
            DB::transaction(function () use ($s, $datos, $foto, $op) {
                $actual = CvSolicitud::whereKey($s->id)->lockForUpdate()->firstOrFail();
                abort_unless($actual->abierto(), 410, 'El enlace caducó o ya se utilizó.');
                $actual->update($op + ['datos' => $datos, 'foto' => $foto, 'recibido_en' => now()]);
            });
        } catch (\Throwable $e) {
            Archivos::borrar($foto);
            throw $e;
        }
        $r->session()->forget('cv_enlace.'.$s->id);

        return redirect()->route('cv-enlace.listo')->with('cv_solicitud_recibida', true)->withHeaders($this->cabeceras());
    }

    public function listo(Request $r)
    {
        abort_unless($r->session()->get('cv_solicitud_recibida'), 404);

        return response()->view('solicitudes-cv.listo')->withHeaders($this->cabeceras());
    }

    public function foto(Request $r, string $id)
    {
        $s = $this->registro($r, $id);
        abort_unless($s->foto && Storage::disk('local')->exists($s->foto), 404);

        return response()->file(Storage::disk('local')->path($s->foto), $this->cabeceras())->setPrivate();
    }

    public function descartar(Request $r, string $id)
    {
        $this->registro($r, $id);
        DB::transaction(function () use ($r, $id) {
            $s = CvSolicitud::bloquearPendiente($id, $r->user());
            $foto = $s->foto;
            $s->update(['descartada_en' => now(), 'atendida_por' => $r->user()->id, 'datos' => null, 'foto' => null]);
            DB::afterCommit(fn () => Archivos::borrar($foto));
        });
        Actividad::registrar('cv_solicitud_descartar', '#'.$id);

        return redirect()->route('solicitudes-cv.index')->with('mensaje','Solicitud descartada y datos recibidos eliminados.');
    }
}
