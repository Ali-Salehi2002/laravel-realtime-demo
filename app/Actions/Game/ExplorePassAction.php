<?php

namespace App\Actions\Game;

use App\Actions\Game\Contracts\GameAction;
use App\Exceptions\GameActionException;
use App\Models\Game;
use App\Models\GameSeat;

class ExplorePassAction implements GameAction
{
    public function authorize(Game $game, GameSeat $seat, array $input): void
    {
        $pending = $game->state['pending'] ?? null;
        if (! $pending || $pending['type'] !== 'ally_buy_offer') throw new GameActionException('No Ally is currently being offered.');
        if ($pending['payload']['current_seat'] !== $seat->seat_index) throw new GameActionException('It is not your turn to respond.');
    }

    public function apply(Game $game, GameSeat $seat, array $input): array
    {
        $state = $game->state;
        $cardIndex = $state['pending']['payload']['card_index'];
        $trackFull = $state['pending']['payload']['track_full'] ?? false; // NEW
        $queue = $state['pending']['payload']['queue'];
        array_shift($queue);

        if (empty($queue)) {
            $state['board']['exploration_track'][$cardIndex]['status'] = 'unsold';
            $state['pending'] = null;
            $state['turn']['forced_take'] = $trackFull; // NEW — only known for certain once everyone's passed
        } else {
            $state['pending']['payload']['queue'] = $queue;
            $state['pending']['payload']['current_seat'] = $queue[0];
        }

        $game->state = $state;

        return ['type' => 'ally_passed', 'payload' => ['seat_index' => $seat->seat_index]];
    }
}