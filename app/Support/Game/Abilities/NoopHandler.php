<?php

namespace App\Support\Game\Abilities;
use Illuminate\Support\Facades\Log;

class NoopHandler implements LordAbilityHandler
{
    public function apply(array &$state, int $ownerSeat, array $params): void
    {
        Log::warning('Lord ability not yet implemented — no-op applied.', ['params' => $params]);
    }
}