<?php

namespace App\Actions\Game;

use App\Actions\Game\Contracts\GameAction;
use App\Exceptions\GameActionException;
use App\Models\Game;
use App\Models\GameSeat;
use App\Support\Game\Abilities\AbilityRegistry;
use App\Support\Game\KeyLedger;
use App\Support\Game\TurnEngine;

class ControlLocationAction implements GameAction
{
    public function authorize(Game $game, GameSeat $seat, array $input): void
    {
        if ($game->state['turn']['active_seat'] !== $seat->seat_index) throw new GameActionException('It is not your turn.');
        if ($game->state['turn']['phase'] !== 'must_control_location') throw new GameActionException('You are not required to control a Location right now.');

        $locationSlug = $input['location_slug'] ?? null;
        if (! in_array($locationSlug, $game->state['board']['available_locations'], true)) {
            throw new GameActionException('That Location is not currently available.');
        }

        $seatPublic = collect($game->state['seats_public'])->firstWhere('seat_index', $seat->seat_index);
        $plan = KeyLedger::computeSpendPlan($seatPublic);

        if ($plan['needs_choice']) {
            $selected = $input['cover_lord_instance_ids'] ?? [];
            foreach ($selected as $id) {
                if (! array_key_exists($id, $plan['eligible_lords'])) throw new GameActionException('Invalid Lord selection.');
            }
            $sum = array_sum(array_map(fn ($id) => $plan['eligible_lords'][$id], $selected));
            if ($sum < $plan['remaining_needed']) throw new GameActionException('Selected Lords do not provide enough Keys.');
        }
    }

    public function apply(Game $game, GameSeat $seat, array $input): array
    {
        $state = $game->state;
        $seatPublic = collect($state['seats_public'])->firstWhere('seat_index', $seat->seat_index);
        $plan = KeyLedger::computeSpendPlan($seatPublic);

        $coverIds = $plan['needs_choice'] ? ($input['cover_lord_instance_ids'] ?? []) : $plan['forced_cover_ids'];
        $locationSlug = $input['location_slug'];

        $idx = array_search($locationSlug, $state['board']['available_locations'], true);
        array_splice($state['board']['available_locations'], $idx, 1); // only the chosen tile leaves — everything else stays face-up for opponents

        foreach ($state['seats_public'] as &$sp) {
            if ($sp['seat_index'] === $seat->seat_index) {
                $sp['free_keys'] -= $plan['free_keys_to_spend'];
                $sp['controlled_locations'][] = $locationSlug;
                foreach ($sp['recruited_lords'] as &$rl) {
                    if (in_array($rl['instance_id'], $coverIds, true)) $rl['status'] = 'covered';
                }
                unset($rl);
            }
        }
        unset($sp);

        foreach ($coverIds as $id) {
            AbilityRegistry::voidArmedAbilities($state, $id);
        }

        if ($locationSlug === 'black_chimney') {
            $state['pending'] = ['type' => 'location_swap_choice', 'payload' => ['actor_seat' => $seat->seat_index]];
            $game->state = $state;
            return ['type' => 'location_controlled', 'payload' => ['seat_index' => $seat->seat_index, 'location_slug' => $locationSlug, 'covered_lord_instance_ids' => $coverIds]];
        }

        $game->state = $state;
        TurnEngine::endAction($game, $seat->seat_index);

        return ['type' => 'location_controlled', 'payload' => ['seat_index' => $seat->seat_index, 'location_slug' => $locationSlug, 'covered_lord_instance_ids' => $coverIds]];
    }
}