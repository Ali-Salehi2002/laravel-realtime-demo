<?php

namespace App\Support\Game\Abilities;
use App\Exceptions\GameActionException;
use App\Models\Game;
use App\Support\Game\KeyLedger;

class AssassinDisableResolver implements TargetedAbilityResolver
{
    public function computePending(array &$state, string $sourceLordInstanceId, int $actorSeat, array $params): ?array
    {
        $needed = [];
        foreach ($state['seats_public'] as $sp) {
            if ($sp['seat_index'] === $actorSeat) continue;
            if (AbilityRegistry::isImmuneToMilitary($state, $sp['seat_index'])) continue; // NEW
            $eligibleLordIds = array_keys(KeyLedger::lordKeyCounts($sp));
            if ($eligibleLordIds !== []) {
                $needed[] = ['opponent_seat' => $sp['seat_index'], 'eligible_lord_instance_ids' => $eligibleLordIds];
            }
        }
        return empty($needed) ? null : ['ability_code' => 'disable_one_lord_per_opponent', 'actor_seat' => $actorSeat, 'needed' => $needed];
    }

    public function resolve(array &$state, array $pendingPayload, array $input, Game $game): void
    {
        $selections = collect($input['selections'] ?? []);
        foreach ($pendingPayload['needed'] as $need) {
            $choice = $selections->firstWhere('opponent_seat', $need['opponent_seat']);
            if (! $choice || ! in_array($choice['lord_instance_id'], $need['eligible_lord_instance_ids'], true)) {
                throw new GameActionException('Missing or invalid target for one of your opponents.');
            }
            foreach ($state['seats_public'] as &$sp) {
                if ($sp['seat_index'] === $need['opponent_seat']) {
                    foreach ($sp['recruited_lords'] as &$rl) {
                        if ($rl['instance_id'] === $choice['lord_instance_id']) $rl['status'] = 'disabled';
                    }
                    unset($rl);
                }
            }
            unset($sp);
            AbilityRegistry::voidArmedAbilities($state, $choice['lord_instance_id']);
        }
    }
}
