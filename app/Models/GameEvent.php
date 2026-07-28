<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class GameEvent extends Model
{
    public $timestamps = false;
    protected $fillable = ['game_id', 'seq', 'type', 'payload'];
    protected $casts = ['payload' => 'array'];
}
