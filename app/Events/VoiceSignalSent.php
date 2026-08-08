<?php

namespace App\Events;

use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;

class VoiceSignalSent implements ShouldBroadcastNow
{
    use InteractsWithSockets;

    public function __construct(
        public string $roomCode,
        public int $targetSeatIndex,
        public int $fromSeatIndex,
        public string $type,
        public array $payload,
    ) {}

    public function broadcastOn(): array
    {
        return [new PrivateChannel("games.{$this->roomCode}.seat.{$this->targetSeatIndex}")];
    }

    public function broadcastAs(): string
    {
        return 'voice.signal';
    }

    public function broadcastWith(): array
    {
        return [
            'from_seat_index' => $this->fromSeatIndex,
            'type' => $this->type,
            'payload' => $this->payload,
        ];
    }
}
