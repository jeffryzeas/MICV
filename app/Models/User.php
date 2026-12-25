<?php

namespace App\Models;

use App\Support\Permisos;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;

/**
 * Usuarios del sistema:
 *  - admin : todo (usuarios, configuración, borrar clientes)
 *  - cyber : atiende clientes y genera sus CV
 *  - cliente : consulta sus datos, trabajos y conversaciones
 */
class User extends Authenticatable
{
    use Notifiable;

    public const ROLES = [
        "admin" => "Administrador general",
        "cyber" => "Usuario de negocio",
        "cliente" => "Usuario registrado (hace su propio CV)",
    ];

    protected $fillable = [
        "encargado_id",
        "permisos",
        "edicion_cliente",
        "modulos_cliente",
        "cyber_id",
        "iglesia_campo_id",
        "iglesia_directiva_id",
        "usuario",
        "name",
        "email",
        "password",
        "rol",
        "activo",
        "ultimo_acceso",
        "terminos_version",
        "terminos_aceptados_en",
    ];

    protected $hidden = ["whatsapp_telefono","whatsapp_hash","telegram_telefono","telegram_telefono_hash","telegram_verificado_id","password", "remember_token"];

    protected function casts(): array
    {
        return [
            "permisos" => "array",
            "edicion_cliente" => "array",
            "modulos_cliente" => "array",
            "email_verified_at" => "datetime",
            "telegram_telefono"=>"encrypted","whatsapp_telefono"=>"encrypted","whatsapp_verificado_en"=>"datetime",
            "telegram_verificado_en"=>"datetime",
            "ultimo_acceso" => "datetime",
            "terminos_aceptados_en" => "datetime",
            "password" => "hashed",
            "activo" => "boolean",
        ];
    }

    /** Mensajes de las guardias (el sistema y cada negocio nunca se quedan sin quien los administre). */
    public const SIN_ADMIN = 'Debe quedar al menos un administrador activo.';

    public const SIN_ENCARGADO = 'Es el único encargado activo de ese negocio y todavía hay personal. Nombre antes a otro encargado.';

    /** ¿Este cambio dejaría al sistema sin ningún administrador activo? */
    public function dejaSinAdmin(string $nuevoRol, bool $nuevoActivo): bool
    {
        return $this->getOriginal('rol') === 'admin' && $this->getOriginal('activo') && !($nuevoRol === 'admin' && $nuevoActivo)
            && !static::where('rol', 'admin')->where('activo', true)->whereKeyNot($this->id)->lockForUpdate()->exists();
    }

    /** ¿Dejaría a su negocio, que tiene más personal activo, sin encargado? */
    public function dejaSinEncargado(string $rol, bool $activo, ?int $encargadoId, ?int $cyberId): bool
    {
        $negocio = $this->getOriginal('cyber_id');
        if ($this->getOriginal('rol') !== 'cyber' || !$this->getOriginal('activo') || $this->getOriginal('encargado_id') !== null || !$negocio || !Cyber::whereKey($negocio)->where('activo', true)->exists()) {
            return false;
        }
        if ($rol === 'cyber' && $activo && $encargadoId === null && $cyberId === (int) $negocio) {
            return false;
        }
        $otros = static::where('cyber_id', $negocio)->where('rol', 'cyber')->where('activo', true)->whereKeyNot($this->id);

        return (clone $otros)->exists() && !(clone $otros)->whereNull('encargado_id')->lockForUpdate()->exists();
    }

    protected static function booted(): void
    {
        // Pase por donde pase (pantalla, comando o código nuevo), nadie deja el sistema sin administrador por error.
        static::updating(function (self $u) {
            if ($u->isDirty(['rol', 'activo', 'encargado_id', 'cyber_id'])) {
                if ($u->dejaSinAdmin((string) $u->rol, (bool) $u->activo)) {
                    throw \Illuminate\Validation\ValidationException::withMessages(['rol' => self::SIN_ADMIN]);
                }
                if ($u->dejaSinEncargado((string) $u->rol, (bool) $u->activo, $u->encargado_id ? (int) $u->encargado_id : null, $u->cyber_id ? (int) $u->cyber_id : null)) {
                    throw \Illuminate\Validation\ValidationException::withMessages(['rol' => self::SIN_ENCARGADO]);
                }
            }
        });
        static::deleting(function (self $u) {
            if ($u->dejaSinAdmin('', false)) {
                throw \Illuminate\Validation\ValidationException::withMessages(['general' => self::SIN_ADMIN]);
            }
            if ($u->dejaSinEncargado('', false, null, null)) {
                throw \Illuminate\Validation\ValidationException::withMessages(['general' => self::SIN_ENCARGADO]);
            }
        });
        static::deleting(function (self $u) {
            if (Schema::hasTable('telegram_cv_envios')) TelegramCvEnvio::where('user_id',$u->id)->eachById(fn($e)=>$e->delete());
            if (Schema::hasTable('tiktok_exportaciones')) TikTokExportacion::where('user_id',$u->id)->eachById(fn($e)=>$e->delete());
            if (Schema::hasTable('postulaciones')) {
                Postulacion::where(fn($q) => $q->where('user_id',$u->id)->orWhereHas('cliente',fn($c)=>$c->where('user_id',$u->id)))->eachById(fn($p)=>$p->delete());
            }
            if (!Schema::hasTable("jz_chats")) {
                return;
            }
            $ids = JzChat::where("uno_id", $u->id)
                ->orWhere("dos_id", $u->id)
                ->pluck("id");
            $files = JzMensaje::whereIn("chat_id", $ids)
                ->get(["archivo", "miniatura"])
                ->flatMap(fn($m) => [$m->archivo, $m->miniatura])
                ->filter()
                ->all();
            if($u->chat_foto)$files[]=$u->chat_foto;
            $u->setRelation("chatArchivosAlEliminar", $files);
        });
        static::deleted(function (self $u) {
            $files = $u->relationLoaded("chatArchivosAlEliminar")
                ? $u->getRelation("chatArchivosAlEliminar")
                : [];
            if ($files) {
                DB::afterCommit(fn() => Storage::disk("local")->delete($files));
            }
        });
    }

    public function cyber(): BelongsTo
    {
        return $this->belongsTo(Cyber::class);
    }

    public function esEncargado(): bool
    {
        return $this->rol === "cyber" && $this->encargado_id === null;
    }

    public function tienePermiso(string $permiso): bool
    {
        if ($this->esAdmin()) {
            return true;
        }
        if ($this->esCliente()) {
            return false;
        }
        if ($permiso === "clientes.eliminar") return false;
        if (in_array($permiso,["personal","clientes.acceso","clientes.permisos"],true) && !$this->esEncargado()) {
            return false;
        }
        $modulo = \App\Support\Negocios::moduloPermiso($permiso);
        if ($modulo && !$this->cyber?->moduloHabilitado($modulo)) return false;
        $lista =
            $this->permisos ??
            Permisos::perfil($this->esEncargado() ? "encargado" : "cajero");

        return in_array($permiso, Permisos::completar($lista), true);
    }

    /** Módulo del portal del cliente. */
    public function moduloCliente(string $modulo): bool
    {
        return \App\Support\ModulosCliente::puede($this, $modulo);
    }

    public function encargado(): BelongsTo
    {
        return $this->belongsTo(self::class, "encargado_id");
    }

    public function cajeros(): HasMany
    {
        return $this->hasMany(self::class, "encargado_id");
    }

    public function esAdmin(): bool
    {
        return $this->rol === "admin";
    }

    public function esCliente(): bool
    {
        return $this->rol === "cliente";
    }

    public function esCyber(): bool
    {
        return $this->rol === "cyber";
    }

    public function cliente(): HasOne
    {
        return $this->hasOne(Cliente::class, "user_id");
    }

    public function verificado(): bool
    {
        return $this->email_verified_at !== null || $this->telegram_verificado_en !== null || $this->whatsapp_verificado_en !== null;
    }

    /** Verificó su cuenta con un número (Telegram o WhatsApp) pero todavía no su correo. */
    public function telefonoSinCorreo(): bool
    {
        return $this->email_verified_at === null && ($this->telegram_verificado_en !== null || $this->whatsapp_verificado_en !== null);
    }

    /** «Telegram» o «WhatsApp»: el medio con que verificó su número. */
    public function medioVerificado(): ?string
    {
        return $this->whatsapp_verificado_en ? 'WhatsApp' : ($this->telegram_verificado_en ? 'Telegram' : null);
    }

    public function rolLegible(): string
    {
        return self::ROLES[$this->rol] ?? ucfirst((string) $this->rol);
    }

    public function iniciales(): string
    {
        $partes = preg_split("/\s+/", trim((string) $this->name)) ?: [];
        $ini = "";
        foreach (array_slice($partes, 0, 2) as $p) {
            $ini .= mb_strtoupper(mb_substr($p, 0, 1));
        }

        return $ini ?: "U";
    }
}
