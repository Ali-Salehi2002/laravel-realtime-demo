<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Game extends Model
{
    protected $casts = ['state' => 'array'];
    public function seats() { return $this->hasMany(GameSeat::class); }
    public function events() { return $this->hasMany(GameEvent::class); }
}
