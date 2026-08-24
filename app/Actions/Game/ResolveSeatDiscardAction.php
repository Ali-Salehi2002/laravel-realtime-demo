<?php

namespace App\Actions\Game;

use App\Actions\Game\Contracts\GameAction;
use App\Exceptions\GameActionException;
use App\Models\Game;
use App\Models\GameSeat;
use App\Support\Game\AllyDiscard;
use App\Support\Game\ExplorationEngine;
use App\Support\Game\TurnEngine;

class ResolveSeatDiscardAction implements GameAction
{
    public function authorize(Game $game, GameSeat $seat, array $input): void
    {
        $pending = $game->state['pending'] ?? null;
        if (! $pending || $pending['type'] !== 'multi_seat_discard') throw new GameActionException('No discard is pending.');

        $current = $pending['payload']['queue'][0];
        if ($current['seat_index'] !== $seat->seat_index) throw new GameActionException('It is not your turn to discard.');

        $ids = $input['card_ids'] ?? [];
        if (count($ids) !== $current['discard_count']) {
            throw new GameActionException('You must discard exactly ' . $current['discard_count'] . ' card(s).');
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

        $queue = $state['pending']['payload']['queue'];
        array_shift($queue);

        if (empty($queue)) {
            $actorSeat = $state['pending']['payload']['actor_seat'];
            $resumeExploration = $state['pending']['payload']['resume_exploration_after_discard'] ?? false;
            $state['pending'] = null;
            if ($resumeExploration) {
                ExplorationEngine::revealNextCard($state, $actorSeat, $game->player_count);
                $game->state = $state;
            } else {
                $game->state = $state;
                TurnEngine::endAction($game, $actorSeat);
            }
        } else {
            $state['pending']['payload']['queue'] = $queue;
            $game->state = $state;
        }

        return ['type' => 'seat_discarded', 'payload' => ['seat_index' => $seat->seat_index, 'count' => count($ids)]];
    }
}
