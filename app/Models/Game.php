<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Game extends Model
{
    protected $fillable = ['room_code', 'status', 'player_count', 'event_seq', 'state', 'undo_snapshot'];
    protected $casts = ['state' => 'array', 'undo_snapshot' => 'array'];

    public function seats() { return $this->hasMany(GameSeat::class); }
    public function events() { return $this->hasMany(GameEvent::class); }
}
