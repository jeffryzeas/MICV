<?php

namespace App\Models\Driver;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;

class Version extends Model
{
    public const UPDATED_AT = null;

    protected $table = 'driver_versiones';

    protected $guarded = ['id'];

    public function item()
    {
        return $this->belongsTo(Item::class, 'item_id');
    }

    public function autor()
    {
        return $this->belongsTo(User::class, 'subido_por');
    }
}
