<?php

namespace App\Support\Game\Abilities;

interface TargetedAbilityResolver
{
    /** Null return = nothing eligible to target, caller auto-skips. */
    public function computePending(array $state, string $sourceLordInstanceId, int $actorSeat): ?array;
    public function resolve(array &$state, array $pendingPayload, array $input): void;
}