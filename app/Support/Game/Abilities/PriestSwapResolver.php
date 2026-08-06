<?php

namespace App\Support\Game\Abilities;

use App\Exceptions\GameActionException;
use App\Models\Game;
use App\Support\Game\LocationControl;

class PriestSwapResolver implements TargetedAbilityResolver
{
    public function computePending(array &$state, string $sourceLordInstanceId, int $actorSeat, array $params): ?array
    {
        $sp = collect($state['seats_public'])->firstWhere('seat_index', $actorSeat);
        $own = $sp['controlled_locations'] ?? [];
        $available = $state['board']['available_locations'] ?? [];

        return (empty($own) || empty($available)) ? null : [
            'ability_code' => 'swap_own_location_with_available', 'actor_seat' => $actorSeat,
            'eligible_own_locations' => $own, 'eligible_available_locations' => $available,
        ];
    }

    public function resolve(array &$state, array $pendingPayload, array $input, Game $game): void
    {
        $ownSlug = $input['own_location_slug'] ?? null;
        $availableSlug = $input['available_location_slug'] ?? null;
        if ($ownSlug === null || $availableSlug === null) {
            return;
        } // actor may decline

        if (! in_array($ownSlug, $pendingPayload['eligible_own_locations'], true)) {
            throw new GameActionException('Invalid own Location.');
        }
        if (! in_array($availableSlug, $state['board']['available_locations'], true)) {
            throw new GameActionException('That Location is no longer available.');
        }

        $controlledSlug = LocationControl::resolveSelectedSlug($state, $availableSlug);

        foreach ($state['seats_public'] as &$sp) {
            if ($sp['seat_index'] === $pendingPayload['actor_seat']) {
                $idx = array_search($ownSlug, $sp['controlled_locations'], true);
                if ($idx !== false) {
                    array_splice($sp['controlled_locations'], $idx, 1);
                }
                $sp['controlled_locations'][] = $controlledSlug;

                foreach ($sp['recruited_lords'] as &$recruitedLord) {
                    if (($recruitedLord['covered_by_location_slug'] ?? null) === $ownSlug) {
                        $recruitedLord['covered_by_location_slug'] = $controlledSlug;
                    }
                }
                unset($recruitedLord);
            }
        }
        unset($sp);

        $availIdx = array_search($availableSlug, $state['board']['available_locations'], true);
        array_splice($state['board']['available_locations'], $availIdx, 1);
        $state['board']['available_locations'][] = $ownSlug;
    }
}
