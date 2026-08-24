<?php

namespace App\Support\Game\Abilities;

use App\Models\Game;
use App\Models\Lord;
use App\Support\Game\CourtRefill;
use App\Support\Game\KeyLedger;
use Illuminate\Support\Str;

class CorruptorDiscountResolver implements TargetedAbilityResolver
{
    public function computePending(array &$state, string $sourceLordInstanceId, int $actorSeat, array $params): ?array
    {
        $court = $state['board']['court'];
        if (count($court) < 2) {
            return null;
        }

        $sp = collect($state['seats_public'])->firstWhere('seat_index', $actorSeat);
        if ($sp['pearls'] < 5) {
            return null;
        }

        return ['ability_code' => 'discount_recruit_second_court_slot', 'actor_seat' => $actorSeat, 'target_lord_slug' => $court[1]];
    }

    public function resolve(array &$state, array $pendingPayload, array $input, Game $game): void
    {
        if (empty($input['accept'])) {
            CourtRefill::afterAbilityResolution($state, $pendingPayload);

            return;
        }

        $slug = $pendingPayload['target_lord_slug'];
        $courtIdx = array_search($slug, $state['board']['court'], true);
        if ($courtIdx === false) {
            return;
        } // no longer there (shouldn't happen mid-resolution, but safe)

        $lord = Lord::where('slug', $slug)->first();
        $replacementInstanceId = (string) Str::uuid();
        $seatPublicBeforeRecruitment = collect($state['seats_public'])
            ->firstWhere('seat_index', $pendingPayload['actor_seat']);
        $keysBeforeRecruitment = KeyLedger::totalAvailable($seatPublicBeforeRecruitment);
        array_splice($state['board']['court'], $courtIdx, 1);

        foreach ($state['seats_public'] as &$sp) {
            if ($sp['seat_index'] === $pendingPayload['actor_seat']) {
                $sp['pearls'] -= 5;
                $sp['recruited_lords'][] = ['instance_id' => $replacementInstanceId, 'lord_slug' => $slug, 'status' => 'free'];
            }
        }
        unset($sp);

        CourtRefill::afterAbilityResolution($state, $pendingPayload);

        if ($lord !== null) {
            OnRecruitAbilityTrigger::apply(
                $state,
                $game,
                $pendingPayload['actor_seat'],
                $replacementInstanceId,
                $lord->ability,
                $keysBeforeRecruitment,
                (int) $lord->key_count,
            );
        }
    }
}
