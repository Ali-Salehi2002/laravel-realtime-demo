<?php

namespace App\Actions\Game;

use App\Actions\Game\Contracts\GameAction;
use App\Exceptions\GameActionException;
use App\Models\Game;
use App\Models\GameSeat;
use App\Models\Lord;
use App\Support\Game\Abilities\TargetedAbilityRegistry;
use App\Support\Game\EndGameEngine;
use App\Support\Game\TurnEngine;
use Illuminate\Support\Str;

class RecruitLordAction implements GameAction
{
    public function authorize(Game $game, GameSeat $seat, array $input): void
    {
        if ($game->status !== 'active') throw new GameActionException('Game is not active.');
        if ($game->state['turn']['active_seat'] !== $seat->seat_index) throw new GameActionException('It is not your turn.');
        if ($game->state['turn']['phase'] !== 'plot_at_court') throw new GameActionException('You have already taken your action this turn.');

        $lordSlug = $input['lord_slug'] ?? null;
        if (! in_array($lordSlug, $game->state['board']['court'], true)) throw new GameActionException('That Lord is not in the Court.');

        $lord = Lord::where('slug', $lordSlug)->firstOrFail();
        $cardIds = $input['ally_card_ids'] ?? [];
        $hand = collect($seat->private_state['hand'] ?? []);
        $selected = $hand->whereIn('id', $cardIds);

        if ($selected->count() !== count($cardIds)) throw new GameActionException('One or more selected cards are not in your hand.');

        $distinctRaces = $selected->pluck('race')->unique();
        if ($distinctRaces->count() < $lord->required_race_count) throw new GameActionException('Not enough different races represented.');
        if ($lord->mandatory_race !== null && ! $distinctRaces->contains($lord->mandatory_race)) {
            throw new GameActionException('Missing the required race for this Lord.');
        }

        $totalValue = $selected->sum('value');
        $discount = $this->armedSelfDiscount($game, $seat->seat_index);
        $pearlsNeeded = max(0, ($lord->min_total_value - $discount) - $totalValue);

        $seatPublic = collect($game->state['seats_public'])->firstWhere('seat_index', $seat->seat_index);
        if ($seatPublic['pearls'] < $pearlsNeeded) throw new GameActionException('Not enough Pearls to cover the shortfall.');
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
        $pearlsNeeded = max(0, ($lord->min_total_value - $discount) - $totalValue);

        $lowest = $selected->sortBy('value')->first(); // ties: first encountered — tie-break choice not implemented yet
        $affiliated = collect($lowest)->except('id')->all();
        $instanceId = (string) Str::uuid();

        foreach ($state['seats_public'] as &$sp) {
            if ($sp['seat_index'] === $seat->seat_index) {
                $sp['pearls'] -= $pearlsNeeded;
                $sp['affiliated_allies'][] = $affiliated;
                $sp['keys_held'] += $lord->key_count;
                $sp['recruited_lords'][] = ['instance_id' => $instanceId, 'lord_slug' => $lordSlug, 'status' => 'free'];
            }
        }
        unset($sp);

        if ($discountIndex !== null) array_splice($state['armed_abilities'], $discountIndex, 1); // Treasurer, consumed

        $courtPos = array_search($lordSlug, $state['board']['court'], true);
        array_splice($state['board']['court'], $courtPos, 1);

        if (count($state['board']['court']) <= 2 && count($state['board']['lord_deck']) > 0) {
            $need = min(6 - count($state['board']['court']), count($state['board']['lord_deck']));
            array_push($state['board']['court'], ...array_splice($state['board']['lord_deck'], 0, $need));
            foreach ($state['seats_public'] as &$sp) {
                if ($sp['seat_index'] === $seat->seat_index) $sp['pearls'] += 2;
            }
            unset($sp);
        }

        $seat->update(['private_state' => ['hand' => $remainingHand->all()]]);

        $ability = $lord->ability;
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
                if (($ability['target'] ?? 'none') === 'none') {
                    \App\Support\Game\Abilities\AbilityRegistry::resolve($ability['ability_code'])
                        ->apply($state, $seat->seat_index, $ability['params']);
                } else {
                    $resolver = TargetedAbilityRegistry::resolve($ability['ability_code']);
                    $pendingPayload = $resolver->computePending($state, $instanceId, $seat->seat_index);
                    if ($pendingPayload !== null) {
                        $state['pending'] = ['type' => 'ability_target_choice', 'payload' => $pendingPayload];
                    }
                    // null => no valid targets exist (e.g. Schemer with no other free Lord) — silently skip
                }
            }
        }

        if ($state['pending'] === null) {
            TurnEngine::endAction($state, $seat->seat_index, $game->player_count);
        }

        TurnEngine::endAction($state, $seat->seat_index, $game->player_count);
        
        EndGameEngine::checkAndMaybeStart($state, $seat->seat_index, $game->player_count);
        $game->state = $state;
        TurnEngine::endAction($game, $seat->seat_index);
        
        return ['type' => 'lord_recruited', 'payload' => ['seat_index' => $seat->seat_index, 'lord_slug' => $lordSlug]];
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