<?php

namespace App\Events;

use App\Models\GameChatMessage;
use Illuminate\Broadcasting\Channel;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;

class ChatMessageSent implements ShouldBroadcastNow, ShouldDispatchAfterCommit
{
    use InteractsWithSockets;

    public function __construct(
        public string $roomCode,
        public GameChatMessage $message,
    ) {}

    public function broadcastOn(): array
    {
        return [new Channel("games.{$this->roomCode}")];
    }

    public function broadcastAs(): string
    {
        return 'chat.message';
    }

    public function broadcastWith(): array
    {
        return $this->message->toPublicArray();
    }
}
