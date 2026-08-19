<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Game extends Model
{
    public const STARTED_STATUSES = ['active', 'final_round', 'finished'];

    protected $fillable = ['room_code', 'status', 'player_count', 'event_seq', 'state', 'undo_snapshot'];

    protected $casts = ['state' => 'array', 'undo_snapshot' => 'array'];

    public function hasStarted(): bool
    {
        return in_array($this->status, self::STARTED_STATUSES, true);
    }

    public function seats()
    {
        return $this->hasMany(GameSeat::class);
    }

    public function events()
    {
        return $this->hasMany(GameEvent::class);
    }

    public function undoSnapshots(): HasMany
    {
        return $this->hasMany(GameUndoSnapshot::class);
    }

    public function chatMessages(): HasMany
    {
        return $this->hasMany(GameChatMessage::class);
    }
}
