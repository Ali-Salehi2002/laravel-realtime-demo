<?php

namespace App\Support\Game\Abilities;

class TakeAvailableLocationHandler implements LordAbilityHandler
{
    public function apply(array &$state, int $ownerSeat, array $params): void
    {
        if (empty($state['board']['available_locations'])) return; // nothing to take, silently skip

        $slug = array_shift($state['board']['available_locations']);

        foreach ($state['seats_public'] as &$sp) {
            if ($sp['seat_index'] === $ownerSeat) $sp['controlled_locations'][] = $slug;
        }
        unset($sp);

        if (count($state['board']['location_deck']) > 0) {
            $state['board']['available_locations'][] = array_shift($state['board']['location_deck']);
        }

        if ($slug === 'black_chimney') {
            $state['pending'] = ['type' => 'location_swap_choice', 'payload' => ['actor_seat' => $ownerSeat]];
        }
    }
}