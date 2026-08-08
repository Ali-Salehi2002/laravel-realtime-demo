<?php

namespace App\Events;

use App\Support\Game\PublicGameEventSerializer;
use App\Support\Game\PublicStateSerializer;
use Illuminate\Broadcasting\Channel;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;

class GameStateUpdated implements ShouldBroadcastNow, ShouldDispatchAfterCommit
{
    use InteractsWithSockets;

    public function __construct(
        public string $roomCode,
        public array $state,
        public int $eventSeq,
        public array $lastEvent,
        public string $status,
    ) {}

    public function broadcastOn(): array { return [new Channel("games.{$this->roomCode}")]; }
    public function broadcastAs(): string { return 'state.updated'; }

    public function broadcastWith(): array
    {
        return [
            'state' => PublicStateSerializer::forBroadcast($this->state),
            'event_seq' => $this->eventSeq,
            'last_event' => PublicGameEventSerializer::serialize($this->lastEvent, $this->eventSeq),
            'status' => $this->status,
        ];
    }
}
