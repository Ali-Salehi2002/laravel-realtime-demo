<?php

namespace App\Support\Game;

use Illuminate\Support\Facades\Log;

class LocationScoringEngine
{
    private const RACES = ['octopus', 'crab', 'seahorse', 'jellyfish', 'nautilus'];

    public static function score(string $code, array $params, array $seatPublic, array $allSeatsPublic, array $guildBySlug, array $pointsBySlug, array $keyCountBySlug): int
    {
        $lordGuild = fn ($rl) => $guildBySlug[$rl['lord_slug']] ?? null;
        $lordPoints = fn ($rl) => $pointsBySlug[$rl['lord_slug']] ?? 0;

        return match ($code) {
            'per_affiliated_race' => $params['base'] + $params['per_unit'] *
                collect($seatPublic['affiliated_allies'])->where('race', $params['race'])->count(),

            'per_guild_lords' => $params['base'] + $params['per_unit'] *
                collect($seatPublic['recruited_lords'])->filter(fn ($rl) => $lordGuild($rl) === $params['guild'])->count(),

            'sum_lowest_affiliated_per_race' => $params['base'] + collect(self::RACES)
                ->sum(fn ($race) => collect($seatPublic['affiliated_allies'])->where('race', $race)->min('value') ?? 0),

            'flat_minus_affiliated_count' => max(0, $params['flat'] - count($seatPublic['affiliated_allies'])),

            'flat_minus_lord_count' => max(0, $params['flat'] - count($seatPublic['recruited_lords'])),

            'multiply_lowest_lord_points' => $params['multiplier'] *
                (collect($seatPublic['recruited_lords'])->map($lordPoints)->min() ?? 0),

            'equal_highest_lord_points' => collect($seatPublic['recruited_lords'])->map($lordPoints)->max() ?? 0,

            'per_distinct_guild_capped' => min($params['cap'], $params['per_unit'] *
                collect($seatPublic['recruited_lords'])->map($lordGuild)->filter()->unique()->count()),

            'per_lord_without_key' => $params['per_unit'] *
                collect($seatPublic['recruited_lords'])->filter(fn ($rl) => ($keyCountBySlug[$rl['lord_slug']] ?? 0) === 0)->count(),

            'per_lord_with_key' => $params['per_unit'] *
                collect($seatPublic['recruited_lords'])->filter(fn ($rl) => ($keyCountBySlug[$rl['lord_slug']] ?? 0) > 0)->count(),

            'copy_opponent_location_score' => self::copyBestOpponentLocation($seatPublic, $allSeatsPublic, $guildBySlug, $pointsBySlug, $keyCountBySlug),

            default => tap(0, fn () => Log::warning("Unscored location code [$code] — placeholder 0 IP applied.")),
        };
    }

    // SIMPLIFICATION, flagging it: real rules likely want a player choice made when the
    // location is taken, not "always copy whichever is highest." Auto-picks the best for now.
    private static function copyBestOpponentLocation(array $seatPublic, array $allSeatsPublic, array $guildBySlug, array $pointsBySlug, array $keyCountBySlug): int
    {
        $best = 0;
        foreach ($allSeatsPublic as $other) {
            if ($other['seat_index'] === $seatPublic['seat_index']) continue;
            foreach ($other['controlled_locations'] as $slug) {
                $loc = \App\Models\LocationTile::where('slug', $slug)->first();
                if (! $loc || in_array($loc->scoring_code, ['copy_opponent_location_score', 'swap_with_facedown_location'], true)) continue;
                $val = self::score($loc->scoring_code, $loc->params, $other, $allSeatsPublic, $guildBySlug, $pointsBySlug, $keyCountBySlug);
                $best = max($best, $val);
            }
        }
        return $best;
    }
}