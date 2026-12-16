<?php

namespace App\Models\WhatsApp;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

class Cuenta extends Model
{
    protected $table = 'whatsapp_cuenta';

    protected $guarded = ['id'];

    protected $hidden = ['app_secret', 'token', 'pin'];

    protected function casts(): array
    {
        return ['app_secret' => 'encrypted', 'token' => 'encrypted', 'pin' => 'encrypted', 'token_vence' => 'datetime', 'conectado_en' => 'datetime', 'webhook_recibido_en' => 'datetime', 'coexistencia' => 'boolean', 'contactos_sync_en' => 'datetime', 'historial_sync_en' => 'datetime', 'login_whatsapp' => 'boolean'];
    }

    public static function actual(): self
    {
        return static::query()->first() ?? static::create(['verify_token' => Str::random(40)]);
    }

    public function conectada(): bool
    {
        return (bool) ($this->token && $this->phone_number_id && $this->waba_id && $this->conectado_en);
    }

    /** Dígitos del número del negocio (para saber quién escribió en el historial). */
    public function numeroDigitos(): string
    {
        return preg_replace('/\D/', '', (string) $this->numero);
    }

    /** Meta da 24 horas después de vincular para traer contactos e historial del celular (una sola vez cada uno). */
    public function puedeSincronizar(): bool
    {
        return $this->coexistencia && $this->conectado_en && $this->conectado_en->gt(now()->subDay())
            && (!$this->contactos_sync_en || !$this->historial_sync_en);
    }

    public function puedeVincularConMeta(): bool
    {
        return (bool) ($this->app_id && $this->app_secret && $this->config_id);
    }
}
