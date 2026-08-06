<?php

namespace App\Actions\Game;

use App\Actions\Game\Contracts\GameAction;
use App\Exceptions\GameActionException;
use App\Models\Game;
use App\Models\GameSeat;
use App\Models\Lord;
use App\Support\Game\Abilities\AbilityRegistry;
use App\Support\Game\Abilities\PassiveModifiers;
use App\Support\Game\Abilities\TargetedAbilityRegistry;
use App\Support\Game\EndGameEngine;
use App\Support\Game\TurnEngine;
use Illuminate\Support\Str;

class RecruitLordAction implements GameAction
{
    public function authorize(Game $game, GameSeat $seat, array $input): void
    {
        if ($game->status !== 'active') {
            throw new GameActionException('Game is not active.');
        }
        if ($game->state['turn']['active_seat'] !== $seat->seat_index) {
            throw new GameActionException('It is not your turn.');
        }
        if ($game->state['turn']['phase'] !== 'plot_at_court') {
            throw new GameActionException('You have already taken your action this turn.');
        }

        $lordSlug = $input['lord_slug'] ?? null;
        if (! in_array($lordSlug, $game->state['board']['court'], true)) {
            throw new GameActionException('That Lord is not in the Court.');
        }

        $lord = Lord::where('slug', $lordSlug)->firstOrFail();
        $cardIds = $input['ally_card_ids'] ?? [];
        $hand = collect($seat->private_state['hand'] ?? []);
        $selected = $hand->whereIn('id', $cardIds);

        if ($selected->count() !== count($cardIds)) {
            throw new GameActionException('One or more selected cards are not in your hand.');
        }

        $distinctRaces = $selected->pluck('race')->unique();
        $hasWildcard = PassiveModifiers::hasRaceWildcard($game->state, $seat->seat_index);
        $effectiveRaceCount = $distinctRaces->count() + ($hasWildcard ? 1 : 0);

        if ($effectiveRaceCount < $lord->required_race_count) {
            throw new GameActionException('Not enough different races represented.');
        }
        if ($lord->mandatory_race !== null && ! $distinctRaces->contains($lord->mandatory_race) && ! $hasWildcard) {
            throw new GameActionException('Missing the required race for this Lord.');
        }

        if ($selected->isNotEmpty()) {
            $hasMoM = PassiveModifiers::hasFreeLord($game->state, $seat->seat_index, 'master_of_magic');
            $minValue = $selected->min('value');
            $tiedIds = $selected->where('value', $minValue)->pluck('id');
            $tiedDistinctRaces = $selected->where('value', $minValue)->pluck('race')->unique();

            if (! $hasMoM && $tiedDistinctRaces->count() > 1) {
                $chosen = $input['affiliate_card_id'] ?? null;
                if (! $chosen || ! $tiedIds->contains($chosen)) {
                    throw new GameActionException('Choose which tied card to keep as affiliated.');
                }
            }
        }

        $totalValue = $selected->sum('value');
        $discount = $this->armedSelfDiscount($game, $seat->seat_index);
        $surcharge = PassiveModifiers::recruitCostAdjustment($game->state, $seat->seat_index);
        $pearlsNeeded = max(0, ($lord->min_total_value - $discount + $surcharge) - $totalValue);

        $seatPublic = collect($game->state['seats_public'])->firstWhere('seat_index', $seat->seat_index);
        if ($seatPublic['pearls'] < $pearlsNeeded) {
            throw new GameActionException('Not enough Pearls to cover the shortfall.');
        }
    }

    public function apply(Game $game, GameSeat $seat, array $input): array
    {
        $state = $game->state;
        $lordSlug = $input['lord_slug'];
        $lord = Lord::where('slug', $lordSlug)->firstOrFail();

        $hand = collect($seat->private_state['hand'] ?? []);
        $selected = $hand->whereIn('id', $input['ally_card_ids'])->values();
        $remainingHand = $hand->whereNotIn('id', $input['ally_card_ids'])->values();

        $totalValue = $selected->sum('value');
        $discountIndex = null;
        $discount = $this->armedSelfDiscount($game, $seat->seat_index, $discountIndex);
        $surcharge = PassiveModifiers::recruitCostAdjustment($state, $seat->seat_index);
        $pearlsNeeded = max(0, ($lord->min_total_value - $discount + $surcharge) - $totalValue);

        $hasMoM = PassiveModifiers::hasFreeLord($state, $seat->seat_index, 'master_of_magic');
        $minValue = $selected->min('value');
        $tiedCandidates = $selected->where('value', $minValue);
        $tiedDistinctRaces = $tiedCandidates->pluck('race')->unique();

        if (! empty($input['affiliate_card_id']) && ($hasMoM || $tiedDistinctRaces->count() > 1)) {
            $lowest = $selected->firstWhere('id', $input['affiliate_card_id']) ?? $tiedCandidates->first();
        } else {
            $lowest = $tiedCandidates->first();
        }

        $affiliated = collect($lowest)->except('id')->all();
        $instanceId = (string) Str::uuid();

        foreach ($selected as $card) {
            if ($card['id'] !== $lowest['id']) {
                $state['board']['exploration_discard'][] = collect($card)->except('id')->all();
            }
        }

        foreach ($state['seats_public'] as &$sp) {
            if ($sp['seat_index'] === $seat->seat_index) {
                $sp['pearls'] -= $pearlsNeeded;
                $sp['affiliated_allies'][] = $affiliated;
                $sp['recruited_lords'][] = ['instance_id' => $instanceId, 'lord_slug' => $lordSlug, 'status' => 'free'];
            }
        }
        unset($sp);

        if ($discountIndex !== null) {
            array_splice($state['armed_abilities'], $discountIndex, 1);
        }

        $courtPos = array_search($lordSlug, $state['board']['court'], true);
        array_splice($state['board']['court'], $courtPos, 1);

        if (count($state['board']['court']) <= 2 && count($state['board']['lord_deck']) > 0) {
            $need = min(6 - count($state['board']['court']), count($state['board']['lord_deck']));
            array_push($state['board']['court'], ...array_splice($state['board']['lord_deck'], 0, $need));
            foreach ($state['seats_public'] as &$sp) {
                if ($sp['seat_index'] === $seat->seat_index) {
                    $sp['pearls'] += 2;
                }
            }
            unset($sp);
        }

        $seat->update(['private_state' => ['hand' => $remainingHand->all()]]);

        $ability = $lord->ability;
        $abilitySkipped = false;

        if (($ability['trigger'] ?? null) === 'on_recruit') {
            if ($ability['resolution'] === 'armed') {
                $state['armed_abilities'][] = [
                    'id' => (string) Str::uuid(),
                    'source_lord_instance_id' => $instanceId,
                    'owner_seat' => $seat->seat_index,
                    'ability_code' => $ability['ability_code'],
                    'fires_on' => $ability['fires_on'],
                    'params' => $ability['params'],
                ];
            } elseif ($ability['resolution'] === 'immediate') {
                if ($ability['ability_code'] === 'opponents_discard_ally') {
                    $queue = [];
                    for ($i = 0; $i < $game->player_count; $i++) {
                        if ($i === $seat->seat_index) {
                            continue;
                        }
                        if (AbilityRegistry::isImmuneToMilitary($state, $i)) {
                            continue;
                        } // NEW — Witch protection
                        $queue[] = ['seat_index' => $i, 'discard_count' => $ability['params']['count']];
                    }
                    if (! empty($queue)) {
                        $state['pending'] = ['type' => 'multi_seat_discard', 'payload' => [
                            'ability_code' => 'opponents_discard_ally', 'actor_seat' => $seat->seat_index, 'queue' => $queue,
                        ]];
                    } else {
                        $abilitySkipped = true;
                    }
                } elseif (($ability['target'] ?? 'none') === 'none') {
                    AbilityRegistry::resolve($ability['ability_code'])->apply(
                        $state,
                        $seat->seat_index,
                        [...$ability['params'], 'source_lord_instance_id' => $instanceId],
                    );
                } else {
                    $resolver = TargetedAbilityRegistry::resolve($ability['ability_code']);
                    $pendingPayload = $resolver->computePending($state, $instanceId, $seat->seat_index, $ability['params']);
                    if ($pendingPayload !== null) {
                        $state['pending'] = ['type' => 'ability_target_choice', 'payload' => $pendingPayload];
                    } else {
                        $abilitySkipped = true;
                    }
                }
            }
        }

        if ($ability['ability_code'] === 'opponents_hand_limit' && $state['pending'] === null) {
            $limit = $ability['params']['limit'];
            $queue = [];
            foreach ($game->seats()->get() as $otherSeat) {
                if ($otherSeat->seat_index === $seat->seat_index) {
                    continue;
                }
                if (AbilityRegistry::isImmuneToMilitary($state, $otherSeat->seat_index)) {
                    continue;
                }
                $handCount = count($otherSeat->private_state['hand'] ?? []);
                if ($handCount > $limit) {
                    $queue[] = ['seat_index' => $otherSeat->seat_index, 'discard_count' => $handCount - $limit];
                }
            }
            if (! empty($queue)) {
                $state['pending'] = ['type' => 'multi_seat_discard', 'payload' => [
                    'ability_code' => 'opponents_hand_limit_immediate', 'actor_seat' => $seat->seat_index, 'queue' => $queue,
                ]];
            }
        }

        EndGameEngine::checkAndMaybeStart($state, $seat->seat_index, $game->player_count);
        $game->state = $state;

        if ($state['pending'] === null) {
            TurnEngine::endAction($game, $seat->seat_index);
        }

        return [
            'type' => 'lord_recruited',
            'payload' => ['seat_index' => $seat->seat_index, 'lord_slug' => $lordSlug, 'ability_skipped' => $abilitySkipped],
        ];
    }

    private function armedSelfDiscount(Game $game, int $seatIndex, ?int &$index = null): int
    {
        foreach ($game->state['armed_abilities'] as $i => $armed) {
            if ($armed['fires_on'] === 'self_recruit_lord' && $armed['owner_seat'] === $seatIndex) {
                $index = $i;

                return $armed['params']['amount'];
            }
        }

        return 0;
    }
}
