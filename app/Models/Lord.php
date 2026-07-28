<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Lord extends Model
{
    protected $casts = ['ability' => 'array'];
}
