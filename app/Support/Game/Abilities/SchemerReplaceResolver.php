<?php

namespace App\Support\Game\Abilities;
use App\Exceptions\GameActionException;
use App\Models\Game;
use App\Models\Lord;
use Illuminate\Support\Str;

class SchemerReplaceResolver implements TargetedAbilityResolver
{
    public function computePending(array &$state, string $sourceLordInstanceId, int $actorSeat, array $params): ?array
    {
        $sp = collect($state['seats_public'])->firstWhere('seat_index', $actorSeat);
        $eligible = collect($sp['recruited_lords'])->where('status', '!=', 'covered')
            ->where('instance_id', '!=', $sourceLordInstanceId)->pluck('instance_id')->all();

        return empty($eligible) ? null : ['ability_code' => 'replace_own_lord_with_deck_top', 'actor_seat' => $actorSeat, 'eligible_lord_instance_ids' => $eligible];
    }

    public function resolve(array &$state, array $pendingPayload, array $input, Game $game): void
    {
        $targetId = $input['lord_instance_id'] ?? null;
        if ($targetId === null) return; // actor may decline
        if (! in_array($targetId, $pendingPayload['eligible_lord_instance_ids'], true)) throw new GameActionException('Invalid target Lord.');
        if (empty($state['board']['lord_deck'])) return;

        $newSlug = array_shift($state['board']['lord_deck']);
        $replacementInstanceId = (string) Str::uuid();
        foreach ($state['seats_public'] as &$sp) {
            if ($sp['seat_index'] === $pendingPayload['actor_seat']) {
                $sp['recruited_lords'] = array_values(array_filter($sp['recruited_lords'], fn ($rl) => $rl['instance_id'] !== $targetId));
                $sp['recruited_lords'][] = ['instance_id' => $replacementInstanceId, 'lord_slug' => $newSlug, 'status' => 'free'];
            }
        }
        unset($sp);
        AbilityRegistry::voidArmedAbilities($state, $targetId);

        $replacementLord = Lord::where('slug', $newSlug)->first();
        if ($replacementLord !== null) {
            OnRecruitAbilityTrigger::apply(
                $state,
                $game,
                $pendingPayload['actor_seat'],
                $replacementInstanceId,
                $replacementLord->ability,
            );
        }
    }
}
