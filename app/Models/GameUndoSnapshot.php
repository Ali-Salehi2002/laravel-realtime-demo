<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class GameUndoSnapshot extends Model
{
    public $timestamps = false;

    protected $fillable = ['game_id', 'state', 'status', 'event_seq', 'seats'];

    protected $casts = [
        'state' => 'array',
        'event_seq' => 'integer',
        'seats' => 'array',
    ];
}
