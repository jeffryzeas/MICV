<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class NasaFavorito extends Model
{
    protected $table = 'nasa_favoritos';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['datos' => 'array'];
    }
}
