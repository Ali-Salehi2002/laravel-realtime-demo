<?php

namespace App\Support\Game;

use App\Models\LocationTile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;

class LocationScoringEngine
{
    private const RACES = ['octopus', 'crab', 'seahorse', 'jellyfish', 'nautilus'];

    private const COPY_OPPONENT_LOCATION = 'copy_opponent_location_score';

    public static function score(
        LocationTile $location,
        array $seatPublic,
        array $allSeatsPublic,
        Collection $locations,
        array $guildBySlug,
        array $pointsBySlug,
        array $keyCountBySlug,
    ): array {
        if ($location->scoring_code === self::COPY_OPPONENT_LOCATION) {
            return self::scoreCopiedLocation($seatPublic, $allSeatsPublic, $locations, $guildBySlug, $pointsBySlug, $keyCountBySlug);
        }

        return ['points' => self::scorePoints($location, $seatPublic, $guildBySlug, $pointsBySlug, $keyCountBySlug)];
    }

    private static function scorePoints(LocationTile $location, array $seatPublic, array $guildBySlug, array $pointsBySlug, array $keyCountBySlug): int
    {
        $code = $location->scoring_code;
        $params = $location->params;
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

            default => tap(0, fn () => Log::warning("Unscored location code [$code] — placeholder 0 IP applied.")),
        };
    }

    private static function scoreCopiedLocation(
        array $seatPublic,
        array $allSeatsPublic,
        Collection $locations,
        array $guildBySlug,
        array $pointsBySlug,
        array $keyCountBySlug,
    ): array {
        $best = ['points' => 0, 'copied_location' => null];
        foreach ($allSeatsPublic as $opponent) {
            if ($opponent['seat_index'] === $seatPublic['seat_index']) {
                continue;
            }

            foreach ($opponent['controlled_locations'] ?? [] as $slug) {
                $location = $locations->get($slug);
                if (! $location || in_array($location->scoring_code, [self::COPY_OPPONENT_LOCATION, 'swap_with_facedown_location'], true)) {
                    continue;
                }

                $points = self::scorePoints($location, $seatPublic, $guildBySlug, $pointsBySlug, $keyCountBySlug);
                if ($best['copied_location'] === null || $points > $best['points']) {
                    $best = [
                        'points' => $points,
                        'copied_location' => [
                            'slug' => $slug,
                            'name_fa' => $location->name_fa,
                            'seat_index' => $opponent['seat_index'],
                        ],
                    ];
                }
            }
        }

        return $best;
    }
}
