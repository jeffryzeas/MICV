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
        return ['app_secret' => 'encrypted', 'token' => 'encrypted', 'pin' => 'encrypted', 'token_vence' => 'datetime', 'conectado_en' => 'datetime', 'webhook_recibido_en' => 'datetime'];
    }

    public static function actual(): self
    {
        return static::query()->first() ?? static::create(['verify_token' => Str::random(40)]);
    }

    public function conectada(): bool
    {
        return (bool) ($this->token && $this->phone_number_id && $this->waba_id && $this->conectado_en);
    }

    public function puedeVincularConMeta(): bool
    {
        return (bool) ($this->app_id && $this->app_secret && $this->config_id);
    }
}
