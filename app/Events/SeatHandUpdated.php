<?php

namespace App\Events;

use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;

class SeatHandUpdated implements ShouldBroadcastNow, ShouldDispatchAfterCommit
{
    use InteractsWithSockets;

    public function __construct(
        public string $roomCode,
        public int $seatIndex,
        public array $hand,
    ) {}

    public function broadcastOn(): array { return [new PrivateChannel("games.{$this->roomCode}.seat.{$this->seatIndex}")]; }
    public function broadcastAs(): string { return 'hand.updated'; }
    public function broadcastWith(): array { return ['hand' => $this->hand]; }
}