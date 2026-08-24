<?php

namespace App\Support\Game\Abilities;

use App\Models\Game;
use App\Support\Game\KeyLedger;
use App\Support\Game\TurnOrder;
use Illuminate\Support\Str;

class OnRecruitAbilityTrigger
{
    public static function apply(
        array &$state,
        Game $game,
        int $actorSeat,
        string $sourceLordInstanceId,
        array $ability,
        ?int $keysBeforeRecruitment = null,
        ?int $sourceLordKeyCount = null,
    ): bool {
        if ($keysBeforeRecruitment !== null && $keysBeforeRecruitment < 3) {
            $seatPublic = collect($state['seats_public'])->firstWhere('seat_index', $actorSeat);
            $reachedLocationThreshold = KeyLedger::totalAvailable($seatPublic) >= 3;
            $isThreeKeyLocationAbility = $sourceLordKeyCount === 3
                && ($ability['ability_code'] ?? null) === 'draw_and_take_location';

            if ($reachedLocationThreshold && ! $isThreeKeyLocationAbility) {
                return ($ability['ability_code'] ?? null) !== null;
            }
        }

        $abilitySkipped = false;

        if (($ability['trigger'] ?? null) === 'on_recruit') {
            if (($ability['resolution'] ?? null) === 'armed') {
                $state['armed_abilities'][] = [
                    'id' => (string) Str::uuid(),
                    'source_lord_instance_id' => $sourceLordInstanceId,
                    'owner_seat' => $actorSeat,
                    'ability_code' => $ability['ability_code'],
                    'fires_on' => $ability['fires_on'],
                    'params' => $ability['params'],
                ];
            } elseif (($ability['resolution'] ?? null) === 'immediate') {
                if (($ability['ability_code'] ?? null) === 'opponents_discard_ally') {
                    $queue = [];
                    foreach (TurnOrder::after($state, $actorSeat, $game->player_count) as $seatIndex) {
                        if (AbilityRegistry::isImmuneToMilitary($state, $seatIndex)) {
                            continue;
                        }
                        $queue[] = ['seat_index' => $seatIndex, 'discard_count' => $ability['params']['count']];
                    }

                    if ($queue !== []) {
                        $state['pending'] = ['type' => 'multi_seat_discard', 'payload' => [
                            'ability_code' => 'opponents_discard_ally',
                            'actor_seat' => $actorSeat,
                            'queue' => $queue,
                        ]];
                    } else {
                        $abilitySkipped = true;
                    }
                } elseif (($ability['target'] ?? 'none') === 'none') {
                    AbilityRegistry::resolve($ability['ability_code'])->apply(
                        $state,
                        $actorSeat,
                        [...$ability['params'], 'source_lord_instance_id' => $sourceLordInstanceId],
                    );
                } else {
                    $resolver = TargetedAbilityRegistry::resolve($ability['ability_code']);
                    $pendingPayload = $resolver->computePending(
                        $state,
                        $sourceLordInstanceId,
                        $actorSeat,
                        $ability['params'],
                    );

                    if ($pendingPayload !== null) {
                        if (isset($pendingPayload['auto_resolve_input'])) {
                            $resolver->resolve(
                                $state,
                                $pendingPayload,
                                $pendingPayload['auto_resolve_input'],
                                $game,
                            );
                        } else {
                            $state['pending'] = ['type' => 'ability_target_choice', 'payload' => $pendingPayload];
                        }
                    } else {
                        $abilitySkipped = true;
                    }
                }
            }
        }

        if (($ability['ability_code'] ?? null) === 'opponents_hand_limit' && ($state['pending'] ?? null) === null) {
            $limit = $ability['params']['limit'];
            $queue = [];

            foreach ($game->seats()->get() as $otherSeat) {
                if ($otherSeat->seat_index === $actorSeat || AbilityRegistry::isImmuneToMilitary($state, $otherSeat->seat_index)) {
                    continue;
                }

                $handCount = count($otherSeat->private_state['hand'] ?? []);
                if ($handCount > $limit) {
                    $queue[] = ['seat_index' => $otherSeat->seat_index, 'discard_count' => $handCount - $limit];
                }
            }

            if ($queue !== []) {
                $state['pending'] = ['type' => 'multi_seat_discard', 'payload' => [
                    'ability_code' => 'opponents_hand_limit_immediate',
                    'actor_seat' => $actorSeat,
                    'queue' => $queue,
                ]];
            }
        }

        return $abilitySkipped;
    }
}
