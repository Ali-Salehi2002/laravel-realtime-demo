<?php

namespace App\Support\Game\Abilities;

class OpponentsPayPearlsHandler implements LordAbilityHandler
{
    public function apply(array &$state, int $ownerSeat, array $params): void
    {
        foreach ($state['seats_public'] as &$sp) {
            if ($sp['seat_index'] === $ownerSeat) continue;
            if (AbilityRegistry::isImmuneToMilitary($state, $sp['seat_index'])) continue;
            $sp['pearls'] = max(0, $sp['pearls'] - $params['amount']); // to the bank, not to Warden's owner
        }
        unset($sp);
    }
}