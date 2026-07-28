<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class GameSeat extends Model
{
    protected $casts = ['private_state' => 'array'];
    protected $hidden = ['rejoin_token_hash'];
    public function game() { return $this->belongsTo(Game::class); }
}
