<?php

namespace App\Events;

use Illuminate\Broadcasting\Channel;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;

class SeatClaimed implements ShouldBroadcastNow, ShouldDispatchAfterCommit
{
    use InteractsWithSockets;

    public function __construct(
        public string $roomCode,
        public int $seatIndex,
        public string $displayName,
        public string $logo,
    ) {}

    public function broadcastOn(): array { return [new Channel("games.{$this->roomCode}")]; }
    public function broadcastAs(): string { return 'seat.claimed'; }
    public function broadcastWith(): array
    {
        return [
            'seat_index' => $this->seatIndex,
            'display_name' => $this->displayName,
            'logo' => $this->logo,
        ];
    }
}
