<?php

namespace App\Support\Game\Abilities;

class GainPearlsHandler implements LordAbilityHandler
{
    public function apply(array &$state, int $ownerSeat, array $params): void
    {
        foreach ($state['seats_public'] as &$sp) {
            if ($sp['seat_index'] === $ownerSeat) $sp['pearls'] += $params['amount'];
        }
    }
}