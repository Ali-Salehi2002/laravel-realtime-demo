<?php

namespace App\Support\Game\Abilities;
use App\Exceptions\GameActionException;
use App\Models\Game;
use Illuminate\Support\Str;

class CorruptorDiscountResolver implements TargetedAbilityResolver
{
    public function computePending(array &$state, string $sourceLordInstanceId, int $actorSeat, array $params): ?array
    {
        $court = $state['board']['court'];
        if (count($court) < 2) return null;

        $sp = collect($state['seats_public'])->firstWhere('seat_index', $actorSeat);
        if ($sp['pearls'] < 5) return null;

        return ['ability_code' => 'discount_recruit_second_court_slot', 'actor_seat' => $actorSeat, 'target_lord_slug' => $court[1]];
    }

    public function resolve(array &$state, array $pendingPayload, array $input, Game $game): void
    {
        if (empty($input['accept'])) return; // actor may decline

        $slug = $pendingPayload['target_lord_slug'];
        $courtIdx = array_search($slug, $state['board']['court'], true);
        if ($courtIdx === false) return; // no longer there (shouldn't happen mid-resolution, but safe)

        $lord = \App\Models\Lord::where('slug', $slug)->first();
        array_splice($state['board']['court'], $courtIdx, 1);

        foreach ($state['seats_public'] as &$sp) {
            if ($sp['seat_index'] === $pendingPayload['actor_seat']) {
                $sp['pearls'] -= 5;
                $sp['keys_held'] += $lord->key_count;
                $sp['recruited_lords'][] = ['instance_id' => (string) Str::uuid(), 'lord_slug' => $slug, 'status' => 'free'];
            }
        }
        unset($sp);

        if (count($state['board']['court']) <= 2 && count($state['board']['lord_deck']) > 0) {
            $need = min(6 - count($state['board']['court']), count($state['board']['lord_deck']));
            array_push($state['board']['court'], ...array_splice($state['board']['lord_deck'], 0, $need));
        }
        // Deliberately not triggering this Lord's own power — same infinite-recursion
        // guard already used for Schemer/Traitor's replacement Lords.
    }
}