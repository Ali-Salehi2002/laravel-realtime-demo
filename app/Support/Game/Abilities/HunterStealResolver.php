<?php

namespace App\Support\Game\Abilities;
use App\Exceptions\GameActionException;
use App\Models\Game;

class HunterStealResolver implements TargetedAbilityResolver
{
    public function computePending(array &$state, string $sourceLordInstanceId, int $actorSeat, array $params): ?array
    {
        $eligible = collect($state['seats_public'])
            ->where('seat_index', '!=', $actorSeat)
            ->filter(fn ($sp) => ! AbilityRegistry::isImmuneToMilitary($state, $sp['seat_index'])) // NEW
            ->where('monster_tokens_held', '>', 0)
            ->pluck('seat_index')->values()->all();

        return empty($eligible) ? null : ['ability_code' => 'steal_monster_token', 'actor_seat' => $actorSeat, 'eligible_opponent_seats' => $eligible];
    }

    public function resolve(array &$state, array $pendingPayload, array $input, Game $game): void
    {
        $targetSeat = $input['opponent_seat'] ?? null;
        if ($targetSeat === null) return;
        if (! in_array($targetSeat, $pendingPayload['eligible_opponent_seats'], true)) throw new GameActionException('Invalid target.');

        $tokens = $state['board']['monster_tokens_drawn'][$targetSeat] ?? [];
        if (empty($tokens)) return;
        $stolen = array_pop($tokens);
        $state['board']['monster_tokens_drawn'][$targetSeat] = $tokens;
        $state['board']['monster_tokens_drawn'][$pendingPayload['actor_seat']][] = $stolen;

        foreach ($state['seats_public'] as &$sp) {
            if ($sp['seat_index'] === $targetSeat) $sp['monster_tokens_held'] -= 1;
            if ($sp['seat_index'] === $pendingPayload['actor_seat']) $sp['monster_tokens_held'] += 1;
        }
        unset($sp);
    }
}