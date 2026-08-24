<?php

namespace App\Actions\Game;

use App\Actions\Game\Contracts\GameAction;
use App\Exceptions\GameActionException;
use App\Models\Game;
use App\Models\GameSeat;
use App\Support\Game\Abilities\PassiveModifiers;
use App\Support\Game\AllyDiscard;

class SlaverDiscardForPearlsAction implements GameAction
{
    public function authorize(Game $game, GameSeat $seat, array $input): void
    {
        if ($game->state['turn']['active_seat'] !== $seat->seat_index) throw new GameActionException('It is not your turn.');
        if ($game->state['turn']['phase'] !== 'plot_at_court') throw new GameActionException('This can only be used before your main action.');
        if (! PassiveModifiers::hasFreeLord($game->state, $seat->seat_index, 'slaver')) throw new GameActionException('You do not have a free Slaver.');
        if (in_array('slaver_discard_for_pearls', $game->state['turn']['activated_this_turn'] ?? [], true)) throw new GameActionException('Already used this turn.');
        if (! collect($seat->private_state['hand'] ?? [])->contains('id', $input['ally_card_id'] ?? null)) throw new GameActionException('That card is not in your hand.');
    }

    public function apply(Game $game, GameSeat $seat, array $input): array
    {
        $hand = collect($seat->private_state['hand'] ?? []);
        $discarded = $hand->firstWhere('id', $input['ally_card_id']);
        $remaining = $hand->reject(fn ($c) => $c['id'] === $input['ally_card_id'])->values();
        $seat->update(['private_state' => ['hand' => $remaining->all()]]);

        $state = $game->state;
        AllyDiscard::add($state, $discarded);
        foreach ($state['seats_public'] as &$sp) {
            if ($sp['seat_index'] === $seat->seat_index) $sp['pearls'] += 2;
        }
        unset($sp);
        $state['turn']['activated_this_turn'][] = 'slaver_discard_for_pearls';
        $game->state = $state;

        return ['type' => 'slaver_used', 'payload' => ['seat_index' => $seat->seat_index]];
    }
}
