<?php

namespace App\Actions\Game;

use App\Actions\Game\Contracts\GameAction;
use App\Exceptions\GameActionException;
use App\Models\Game;
use App\Models\GameSeat;
use App\Support\Game\Abilities\PassiveModifiers;

class OracleDiscardCouncilAction implements GameAction
{
    public function authorize(Game $game, GameSeat $seat, array $input): void
    {
        if ($game->state['turn']['active_seat'] !== $seat->seat_index) throw new GameActionException('It is not your turn.');
        if ($game->state['turn']['phase'] !== 'plot_at_court') throw new GameActionException('This can only be used before your main action.');
        if (! PassiveModifiers::hasFreeLord($game->state, $seat->seat_index, 'oracle')) throw new GameActionException('You do not have a free Oracle.');
        if (in_array('oracle_discard_council', $game->state['turn']['activated_this_turn'] ?? [], true)) throw new GameActionException('Already used this turn.');
        if (empty($game->state['board']['council'][$input['race'] ?? ''] ?? [])) throw new GameActionException('That Council stack is empty.');
    }

    public function apply(Game $game, GameSeat $seat, array $input): array
    {
        $state = $game->state;
        $cards = $state['board']['council'][$input['race']];
        $count = count($cards);
        $state['board']['council'][$input['race']] = [];
    
        foreach ($cards as $card) {
            $state['board']['exploration_discard'][] = $card; // council cards never carry an id — nothing to strip
        }
    
        $state['turn']['activated_this_turn'][] = 'oracle_discard_council';
        $game->state = $state;
    
        return ['type' => 'oracle_used', 'payload' => ['seat_index' => $seat->seat_index, 'race' => $input['race'], 'count' => $count]];
    }
}