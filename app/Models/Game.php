<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Game extends Model
{
    protected $fillable = ['room_code', 'status', 'player_count', 'event_seq', 'state'];
    protected $casts = ['state' => 'array'];
    
    public function seats() { return $this->hasMany(GameSeat::class); }
    public function events() { return $this->hasMany(GameEvent::class); }
}
