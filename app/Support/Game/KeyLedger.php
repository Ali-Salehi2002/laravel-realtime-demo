<?php

namespace App\Support\Game;
use App\Models\Lord;

class KeyLedger
{
    /** [lord_instance_id => key_count] for every currently-free recruited Lord with keys */
    public static function lordKeyCounts(array $seatPublic): array
    {
        $freeLords = collect($seatPublic['recruited_lords'] ?? [])->where('status', 'free');
        if ($freeLords->isEmpty()) return [];

        $slugs = $freeLords->pluck('lord_slug')->unique()->values()->all();
        $keyCountBySlug = Lord::whereIn('slug', $slugs)->pluck('key_count', 'slug');

        $result = [];
        foreach ($freeLords as $rl) {
            $kc = $keyCountBySlug[$rl['lord_slug']] ?? 0;
            if ($kc > 0) $result[$rl['instance_id']] = $kc;
        }
        return $result;
    }

    public static function totalAvailable(array $seatPublic): int
    {
        return ($seatPublic['free_keys'] ?? 0) + array_sum(self::lordKeyCounts($seatPublic));
    }

    /**
     * free_keys_to_spend: always spent first, no downside.
     * needs_choice: true only when there's real slack to choose from.
     * forced_cover_ids: when needs_choice is false, these Lords are covered automatically.
     * eligible_lords / remaining_needed: only meaningful when needs_choice is true.
     */
    public static function computeSpendPlan(array $seatPublic): array
    {
        $freeKeysToSpend = min($seatPublic['free_keys'], 3);
        $remaining = 3 - $freeKeysToSpend;
        $lordKeys = self::lordKeyCounts($seatPublic);
        $totalLordKeys = array_sum($lordKeys);

        if ($remaining <= 0) {
            return ['free_keys_to_spend' => $freeKeysToSpend, 'needs_choice' => false, 'remaining_needed' => 0, 'eligible_lords' => [], 'forced_cover_ids' => []];
        }
        if ($totalLordKeys <= $remaining) {
            return ['free_keys_to_spend' => $freeKeysToSpend, 'needs_choice' => false, 'remaining_needed' => $remaining, 'eligible_lords' => [], 'forced_cover_ids' => array_keys($lordKeys)];
        }
        return ['free_keys_to_spend' => $freeKeysToSpend, 'needs_choice' => true, 'remaining_needed' => $remaining, 'eligible_lords' => $lordKeys, 'forced_cover_ids' => []];
    }
}