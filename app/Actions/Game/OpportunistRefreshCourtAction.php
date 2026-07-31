<?php

namespace App\Actions\Game;

use App\Actions\Game\Contracts\GameAction;
use App\Exceptions\GameActionException;
use App\Models\Game;
use App\Models\GameSeat;
use App\Support\Game\Abilities\PassiveModifiers;

class OpportunistRefreshCourtAction implements GameAction
{
    public function authorize(Game $game, GameSeat $seat, array $input): void
    {
        if ($game->state['turn']['active_seat'] !== $seat->seat_index) throw new GameActionException('It is not your turn.');
        if ($game->state['turn']['phase'] !== 'plot_at_court') throw new GameActionException('This can only be used before your main action.');
        if (! PassiveModifiers::hasFreeLord($game->state, $seat->seat_index, 'opportunist')) throw new GameActionException('You do not have a free Opportunist.');
        if (in_array('opportunist_refresh_court', $game->state['turn']['activated_this_turn'] ?? [], true)) throw new GameActionException('Already used this turn.');
        if (! in_array($input['lord_slug'] ?? null, $game->state['board']['court'], true)) throw new GameActionException('That Lord is not in the Court.');
        if (count($game->state['board']['lord_deck']) === 0) throw new GameActionException('The Lord deck is empty.');
    }

    public function apply(Game $game, GameSeat $seat, array $input): array
    {
        $state = $game->state;
        $idx = array_search($input['lord_slug'], $state['board']['court'], true);
        $newSlug = array_shift($state['board']['lord_deck']);
        $state['board']['court'][$idx] = $newSlug;
        $state['turn']['activated_this_turn'][] = 'opportunist_refresh_court';
        $game->state = $state;

        return ['type' => 'opportunist_used', 'payload' => ['seat_index' => $seat->seat_index, 'removed' => $input['lord_slug'], 'added' => $newSlug]];
    }
}