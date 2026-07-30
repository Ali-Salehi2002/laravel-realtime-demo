<?php

namespace App\Actions\Game;

use App\Actions\Game\Contracts\GameAction;
use App\Exceptions\GameActionException;
use App\Models\Game;
use App\Models\GameSeat;
use App\Support\Game\TurnEngine;

class ResolveSeatDiscardAction implements GameAction
{
    public function authorize(Game $game, GameSeat $seat, array $input): void
    {
        $pending = $game->state['pending'] ?? null;
        if (! $pending || $pending['type'] !== 'multi_seat_discard') throw new GameActionException('No discard is pending.');
        if ($pending['payload']['current_seat'] !== $seat->seat_index) throw new GameActionException('It is not your turn to discard.');

        $ids = $input['card_ids'] ?? [];
        if (count($ids) !== $pending['payload']['discard_count']) {
            throw new GameActionException('You must discard exactly ' . $pending['payload']['discard_count'] . ' card(s).');
        }
        $handIds = collect($seat->private_state['hand'] ?? [])->pluck('id');
        if (collect($ids)->diff($handIds)->isNotEmpty()) throw new GameActionException('Invalid card selection.');
    }

    public function apply(Game $game, GameSeat $seat, array $input): array
    {
        $ids = $input['card_ids'];
        $hand = collect($seat->private_state['hand'] ?? [])->reject(fn ($c) => in_array($c['id'], $ids, true))->values();
        $seat->update(['private_state' => ['hand' => $hand->all()]]);

        $state = $game->state;
        $queue = $state['pending']['payload']['queue'];
        array_shift($queue);

        if (empty($queue)) {
            $actorSeat = $state['pending']['payload']['actor_seat'];
            $state['pending'] = null;
            $game->state = $state;
            TurnEngine::endAction($game, $actorSeat); // the recruiter's turn resumes/ends, not the discarder's
        } else {
            $state['pending']['payload']['queue'] = $queue;
            $state['pending']['payload']['current_seat'] = $queue[0];
            $game->state = $state;
        }

        return ['type' => 'seat_discarded', 'payload' => ['seat_index' => $seat->seat_index, 'count' => count($ids)]];
    }
}