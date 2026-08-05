<?php

namespace App\Actions\Game;

use App\Actions\Game\Contracts\GameAction;
use App\Exceptions\GameActionException;
use App\Models\Game;
use App\Models\GameSeat;
use App\Support\Game\ExplorationEngine;

class StartExploreAction implements GameAction
{
    public function authorize(Game $game, GameSeat $seat, array $input): void
    {
        if ($game->status !== 'active') throw new GameActionException('Game is not active.');
        if ($game->state['turn']['active_seat'] !== $seat->seat_index) throw new GameActionException('It is not your turn.');
        if ($game->state['turn']['phase'] !== 'plot_at_court') throw new GameActionException('You have already taken your action this turn.');
        if (count($game->state['board']['exploration_deck']) === 0 && empty($game->state['board']['exploration_discard'])) {
            throw new GameActionException('The exploration deck is empty.');
        }
    }

    public function apply(Game $game, GameSeat $seat, array $input): array
    {
        $state = $game->state;
        $state['board']['exploration_track'] = [];
        $state['turn']['phase'] = 'exploring';
        $result = ExplorationEngine::revealNextCard($state, $seat->seat_index, $game->player_count);
        $game->state = $state;

        return ['type' => 'explore_started', 'payload' => ['seat_index' => $seat->seat_index, 'card' => $result['card']]];
    }
}