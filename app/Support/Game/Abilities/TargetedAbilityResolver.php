<?php

namespace App\Support\Game\Abilities;
use App\Models\Game;

interface TargetedAbilityResolver
{
    public function computePending(array &$state, string $sourceLordInstanceId, int $actorSeat, array $params): ?array;
    public function resolve(array &$state, array $pendingPayload, array $input, Game $game): void;
}