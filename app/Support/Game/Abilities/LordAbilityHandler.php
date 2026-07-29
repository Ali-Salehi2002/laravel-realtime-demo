<?php

namespace App\Support\Game\Abilities;

interface LordAbilityHandler
{
    public function apply(array &$state, int $ownerSeat, array $params): void;
}