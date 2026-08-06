<?php

namespace App\Support\Game\Abilities;

use App\Exceptions\GameActionException;
use App\Models\Game;
use App\Support\Game\LocationControl;

class DrawAndChooseLocationResolver implements TargetedAbilityResolver
{
    public function computePending(array &$state, string $sourceLordInstanceId, int $actorSeat, array $params): ?array
    {
        $drawCount = min($params['draw_count'], count($state['board']['location_deck']));
        if ($drawCount === 0) {
            return null;
        }

        $drawn = array_splice($state['board']['location_deck'], 0, $drawCount); // the actual reveal — a real mutation

        return [
            'ability_code' => 'draw_and_take_location',
            'actor_seat' => $actorSeat,
            'source_lord_instance_id' => $sourceLordInstanceId,
            'drawn' => $drawn,
        ];
    }

    public function resolve(array &$state, array $pendingPayload, array $input, Game $game): void
    {
        $chosen = $input['chosen_location_slug'] ?? null;
        if ($chosen === null || ! in_array($chosen, $pendingPayload['drawn'], true)) {
            throw new GameActionException('Invalid selection.');
        }

        $controlledSlug = LocationControl::resolveSelectedSlug($state, $chosen);
        LocationControl::addToSeat($state, $pendingPayload['actor_seat'], $controlledSlug);
        if (isset($pendingPayload['source_lord_instance_id'])) {
            LocationControl::coverLords(
                $state,
                $pendingPayload['actor_seat'],
                [$pendingPayload['source_lord_instance_id']],
                $controlledSlug,
            );
        }

        $leftover = array_values(array_diff($pendingPayload['drawn'], [$chosen]));
        array_push($state['board']['available_locations'], ...$leftover);
    }
}
