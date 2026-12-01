<?php

namespace App\Models\Pos;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;

class PosConteo extends Model
{
    protected $table = 'pos_conteos';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $fillable = ['id', 'cyber_id', 'user_id', 'motivo', 'lineas'];

    protected function casts(): array
    {
        return ['lineas' => 'array'];
    }

    public function usuario()
    {
        return $this->belongsTo(User::class, 'user_id');
    }
}
