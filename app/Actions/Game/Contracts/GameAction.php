<?php

namespace App\Actions\Game\Contracts;

use App\Models\Game;
use App\Models\GameSeat;

interface GameAction
{
    /** Throws GameActionException if illegal given current state. */
    public function authorize(Game $game, GameSeat $seat, array $input): void;

    /** Mutates $game->state in place. Returns ['type' => ..., 'payload' => ...] for the event log. */
    public function apply(Game $game, GameSeat $seat, array $input): array;
}