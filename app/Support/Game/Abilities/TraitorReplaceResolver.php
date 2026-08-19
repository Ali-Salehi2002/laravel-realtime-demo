<?php

namespace App\Support\Game\Abilities;
use App\Exceptions\GameActionException;
use App\Models\Game;
use App\Models\Lord;
use Illuminate\Support\Str;

class TraitorReplaceResolver implements TargetedAbilityResolver
{
    public function computePending(array &$state, string $sourceLordInstanceId, int $actorSeat, array $params): ?array
    {
        $sp = collect($state['seats_public'])->firstWhere('seat_index', $actorSeat);
        $eligibleOwn = collect($sp['recruited_lords'])->where('status', '!=', 'covered')
            ->where('instance_id', '!=', $sourceLordInstanceId)->pluck('instance_id')->all();

        if (empty($eligibleOwn) || empty($state['board']['court'])) return null;
        return ['ability_code' => 'replace_own_lord_with_court_choice', 'actor_seat' => $actorSeat, 'eligible_own_lord_instance_ids' => $eligibleOwn, 'eligible_court_slugs' => $state['board']['court']];
    }

    public function resolve(array &$state, array $pendingPayload, array $input, Game $game): void
    {
        $ownId = $input['own_lord_instance_id'] ?? null;
        $courtSlug = $input['court_lord_slug'] ?? null;
        if ($ownId === null) return;
        if (! in_array($ownId, $pendingPayload['eligible_own_lord_instance_ids'], true)) throw new GameActionException('Invalid own Lord to discard.');
        if (! in_array($courtSlug, $pendingPayload['eligible_court_slugs'], true)) throw new GameActionException('That Lord was not an eligible Court choice.');
        if (! in_array($courtSlug, $state['board']['court'], true)) throw new GameActionException('That Lord is not currently in the Court.');

        array_splice($state['board']['court'], array_search($courtSlug, $state['board']['court'], true), 1);
        $replacementInstanceId = (string) Str::uuid();
        foreach ($state['seats_public'] as &$sp) {
            if ($sp['seat_index'] === $pendingPayload['actor_seat']) {
                $sp['recruited_lords'] = array_values(array_filter($sp['recruited_lords'], fn ($rl) => $rl['instance_id'] !== $ownId));
                $sp['recruited_lords'][] = ['instance_id' => $replacementInstanceId, 'lord_slug' => $courtSlug, 'status' => 'free'];
            }
        }
        unset($sp);
        AbilityRegistry::voidArmedAbilities($state, $ownId);

        if (count($state['board']['court']) <= 2 && count($state['board']['lord_deck']) > 0) {
            $need = min(6 - count($state['board']['court']), count($state['board']['lord_deck']));
            array_push($state['board']['court'], ...array_splice($state['board']['lord_deck'], 0, $need));
        }

        $replacementLord = Lord::where('slug', $courtSlug)->first();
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
