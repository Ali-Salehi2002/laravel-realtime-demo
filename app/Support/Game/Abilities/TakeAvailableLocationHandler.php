<?php

namespace App\Support\Game\Abilities;

use App\Support\Game\LocationControl;

class TakeAvailableLocationHandler implements LordAbilityHandler
{
    public function apply(array &$state, int $ownerSeat, array $params): void
    {
        if (empty($state['board']['available_locations'])) {
            return;
        } // nothing to take, silently skip

        $selectedSlug = array_shift($state['board']['available_locations']);
        $controlledSlug = LocationControl::resolveSelectedSlug($state, $selectedSlug);

        LocationControl::addToSeat($state, $ownerSeat, $controlledSlug);

        $sourceLordInstanceId = $params['source_lord_instance_id'] ?? null;
        if ($sourceLordInstanceId !== null) {
            LocationControl::coverLords($state, $ownerSeat, [$sourceLordInstanceId], $controlledSlug);
        }

        if (count($state['board']['location_deck']) > 0) {
            $state['board']['available_locations'][] = array_shift($state['board']['location_deck']);
        }
    }
}
