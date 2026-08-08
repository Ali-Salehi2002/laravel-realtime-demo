<?php

namespace App\Models;

use Illuminate\Auth\Authenticatable;
use Illuminate\Contracts\Auth\Authenticatable as AuthenticatableContract;
use Illuminate\Database\Eloquent\Model;

class GameSeat extends Model implements AuthenticatableContract
{
    use Authenticatable;

    protected $fillable = [
        'game_id', 'seat_index', 'display_name', 'logo',
        'rejoin_token_hash', 'connection_status', 'private_state',
    ];

    protected $casts = ['private_state' => 'array'];

    protected $hidden = ['rejoin_token_hash'];

    public function game()
    {
        return $this->belongsTo(Game::class);
    }
}
