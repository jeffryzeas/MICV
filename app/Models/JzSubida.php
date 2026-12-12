<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

class JzSubida extends Model
{
    use HasUuids;

    protected $table = "jz_subidas";

    protected $guarded = [];
}
