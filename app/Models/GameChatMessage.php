<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class GameChatMessage extends Model
{
    protected $fillable = [
        'game_id',
        'seat_index',
        'display_name',
        'logo',
        'message',
    ];

    protected function casts(): array
    {
        return [
            'seat_index' => 'integer',
        ];
    }

    public function game(): BelongsTo
    {
        return $this->belongsTo(Game::class);
    }

    /**
     * The only chat-message fields exposed to room participants.
     *
     * @return array{id: int, seat_index: int, display_name: string, logo: string|null, message: string, created_at: string|null}
     */
    public function toPublicArray(): array
    {
        return [
            'id' => $this->getKey(),
            'seat_index' => $this->seat_index,
            'display_name' => $this->display_name,
            'logo' => $this->logo,
            'message' => $this->message,
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
