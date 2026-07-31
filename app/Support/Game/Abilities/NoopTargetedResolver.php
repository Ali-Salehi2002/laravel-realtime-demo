<?php

namespace App\Support\Game\Abilities;

use App\Models\Game;
use Illuminate\Support\Facades\Log;

class NoopTargetedResolver implements TargetedAbilityResolver
{
    public function computePending(array &$state, string $sourceLordInstanceId, int $actorSeat, array $params): ?array
    {
        Log::warning('Targeted ability not yet implemented — skipped.', ['source_lord_instance_id' => $sourceLordInstanceId]);
        return null; // no pending created — recruit completes, power silently doesn't fire
    }

    public function resolve(array &$state, array $pendingPayload, array $input, Game $game): void {}
}