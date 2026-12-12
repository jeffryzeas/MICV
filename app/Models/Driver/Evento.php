<?php

namespace App\Models\Driver;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;

class Evento extends Model
{
    public const UPDATED_AT = null;

    protected $table = 'driver_eventos';

    protected $guarded = ['id'];

    public function usuario()
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function item()
    {
        return $this->belongsTo(Item::class, 'item_id');
    }

    public function enlace()
    {
        return $this->belongsTo(Enlace::class, 'enlace_id');
    }
}
