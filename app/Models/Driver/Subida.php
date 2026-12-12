<?php

namespace App\Models\Driver;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

class Subida extends Model
{
    use HasUuids;

    protected $table = 'driver_subidas';

    protected $guarded = [];
}
