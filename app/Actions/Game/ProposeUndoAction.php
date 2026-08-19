<?php

namespace App\Actions\Game;

use App\Actions\Game\Contracts\GameAction;
use App\Exceptions\GameActionException;
use App\Models\Game;
use App\Models\GameSeat;
use App\Services\Game\UndoHistoryService;

class ProposeUndoAction implements GameAction
{
    public function __construct(private UndoHistoryService $undoHistory) {}

    public function authorize(Game $game, GameSeat $seat, array $input): void
    {
        if (! $game->hasStarted()) {
            throw new GameActionException('Game has not started.');
        }
        if (($game->state['undo_request'] ?? null) !== null) {
            throw new GameActionException('An undo vote is already in progress.');
        }
        if (! $this->undoHistory->hasSnapshots($game)) {
            throw new GameActionException('There is nothing to undo.');
        }
    }

    public function apply(Game $game, GameSeat $seat, array $input): array
    {
        $state = $game->state;
        $votes = [];
        foreach ($game->seats()->pluck('seat_index') as $i) {
            $votes[$i] = ($i === $seat->seat_index) ? 'yes' : null; // proposer implicitly votes yes
        }
        $state['undo_request'] = [
            'proposed_by_seat' => $seat->seat_index,
            'votes' => $votes,
            'steps_available' => $this->undoHistory->count($game),
        ];
        $game->state = $state;

        return ['type' => 'undo_proposed', 'payload' => ['seat_index' => $seat->seat_index]];
    }
}
