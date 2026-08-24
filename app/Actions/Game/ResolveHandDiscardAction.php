<?php

namespace App\Actions\Game;

use App\Actions\Game\Contracts\GameAction;
use App\Exceptions\GameActionException;
use App\Models\Game;
use App\Models\GameSeat;
use App\Support\Game\AllyDiscard;
use App\Support\Game\TurnEngine;

class ResolveHandDiscardAction implements GameAction
{
    public function authorize(Game $game, GameSeat $seat, array $input): void
    {
        $pending = $game->state['pending'] ?? null;
        if (! $pending || $pending['type'] !== 'hand_discard_choice') throw new GameActionException('No discard is pending.');
        if ($pending['payload']['actor_seat'] !== $seat->seat_index) throw new GameActionException('This choice is not yours to make.');

        $ids = $input['card_ids'] ?? [];
        if (count($ids) !== $pending['payload']['discard_count']) {
            throw new GameActionException('You must discard exactly ' . $pending['payload']['discard_count'] . ' card(s).');
        }
        if (count(array_unique($ids)) !== count($ids)) throw new GameActionException('Invalid card selection.');
        $handIds = collect($seat->private_state['hand'] ?? [])->pluck('id');
        if (collect($ids)->diff($handIds)->isNotEmpty()) throw new GameActionException('Invalid card selection.');
    }

    public function apply(Game $game, GameSeat $seat, array $input): array
    {
        $ids = $input['card_ids'];
        $fullHand = collect($seat->private_state['hand'] ?? []);
        $discarded = $fullHand->whereIn('id', $ids);
        $remaining = $fullHand->whereNotIn('id', $ids)->values();
        $seat->update(['private_state' => ['hand' => $remaining->all()]]);

        $state = $game->state;
        AllyDiscard::addMany($state, $discarded);

        $state['pending'] = null;
        $game->state = $state;
        TurnEngine::endAction($game, $seat->seat_index);

        return ['type' => 'hand_discarded', 'payload' => ['seat_index' => $seat->seat_index, 'count' => count($ids)]];
    }
}
