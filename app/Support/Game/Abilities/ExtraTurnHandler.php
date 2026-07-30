<?php

namespace App\Support\Game\Abilities;

class ExtraTurnHandler implements LordAbilityHandler
{
    public function apply(array &$state, int $ownerSeat, array $params): void
    {
        $state['turn']['extra_turn_for_seat'] = $ownerSeat; // consumed once inside TurnEngine::advanceTurn
    }
}