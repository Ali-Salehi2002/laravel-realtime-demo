<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class GameEvent extends Model
{
    public $timestamps = false;
    protected $casts = ['payload' => 'array'];
}
