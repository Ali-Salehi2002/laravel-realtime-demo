<?php

namespace App\Support\Game;

use App\Models\Lord;
use App\Models\LocationTile;

class ScoringEngine
{
    private const RACES = ['octopus', 'crab', 'seahorse', 'jellyfish', 'nautilus'];

    /** Called from TurnEngine::endAction once the final round is over. Needs live GameSeat rows for hands. */
    public static function computeFinalScores(array &$state): void
    {
        // final scoring needs each seat's live hand — pulled by whoever calls this via $game, see finalize() below
    }

    /** Real entry point — call this one, not computeFinalScores directly. */
    public static function finalize(\App\Models\Game $game): void
    {
        $state = $game->state;
        $seats = $game->seats()->orderBy('seat_index')->get();

        // Step 1: affiliate the lowest remaining Ally of each race from hand, discard the rest
        foreach ($seats as $seat) {
            $hand = collect($seat->private_state['hand'] ?? []);
            $newlyAffiliated = $hand->groupBy('race')
                ->map(fn ($cards) => collect($cards->sortBy('value')->first())->except('id')->all())
                ->values()->all();

            foreach ($state['seats_public'] as &$sp) {
                if ($sp['seat_index'] === $seat->seat_index) {
                    $sp['affiliated_allies'] = array_merge($sp['affiliated_allies'], $newlyAffiliated);
                }
            }
            unset($sp);
            $seat->update(['private_state' => ['hand' => []]]);
        }

        // Step 2: reveal monster tokens (sealed until now)
        foreach ($state['seats_public'] as &$sp) {
            $sp['monster_tokens_revealed'] = $state['board']['monster_tokens_drawn'][$sp['seat_index']] ?? [];
        }
        unset($sp);

        // Step 3: lookup tables
        $lords = Lord::all()->keyBy('slug');
        $guildBySlug = $lords->map(fn ($l) => $l->guild)->all();
        $pointsBySlug = $lords->map(fn ($l) => $l->influence_points)->all();
        $keyCountBySlug = $lords->map(fn ($l) => $l->key_count)->all();
        $locations = LocationTile::all()->keyBy('slug');

        // Step 4: score every seat
        $scores = [];
        foreach ($state['seats_public'] as $sp) {
            $lordsIp = collect($sp['recruited_lords'])->sum(fn ($rl) => $pointsBySlug[$rl['lord_slug']] ?? 0);
            $alliesIp = collect(self::RACES)->sum(fn ($race) => collect($sp['affiliated_allies'])->where('race', $race)->max('value') ?? 0);
            $monsterIp = collect($sp['monster_tokens_revealed'])->sum();
            $locationsIp = collect($sp['controlled_locations'])->sum(function ($slug) use ($locations, $sp, $state, $guildBySlug, $pointsBySlug, $keyCountBySlug) {
                $loc = $locations[$slug];
                return LocationScoringEngine::score($loc->scoring_code, $loc->params, $sp, $state['seats_public'], $guildBySlug, $pointsBySlug, $keyCountBySlug);
            });

            $scores[$sp['seat_index']] = [
                'lords' => $lordsIp,
                'allies' => $alliesIp,
                'monster_tokens' => $monsterIp,
                'locations' => $locationsIp,
                'total' => $lordsIp + $alliesIp + $monsterIp + $locationsIp,
                'pearls' => $sp['pearls'],
                'highest_single_lord' => collect($sp['recruited_lords'])->map(fn ($rl) => $pointsBySlug[$rl['lord_slug']] ?? 0)->max() ?? 0,
            ];
        }

        // Step 5: winner, tie-broken by Pearls then highest single Lord
        $winnerSeat = collect($scores)->keys()->sort(fn ($a, $b) =>
            [$scores[$b]['total'], $scores[$b]['pearls'], $scores[$b]['highest_single_lord']]
            <=> [$scores[$a]['total'], $scores[$a]['pearls'], $scores[$a]['highest_single_lord']]
        )->first();

        $state['final_scores'] = $scores;
        $state['winner_seat'] = $winnerSeat;
        $game->state = $state;
        $game->status = 'finished';
    }
}