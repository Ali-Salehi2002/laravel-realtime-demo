<?php

namespace App\Support\Game;

use App\Models\Game;
use App\Models\LocationTile;
use App\Models\Lord;

class ScoringEngine
{
    private const RACES = ['octopus', 'crab', 'seahorse', 'jellyfish', 'nautilus'];

    /** Called from TurnEngine::endAction once the final round is over. Needs live GameSeat rows for hands. */
    public static function computeFinalScores(array &$state): void
    {
        // final scoring needs each seat's live hand — pulled by whoever calls this via $game, see finalize() below
    }

    /** Real entry point — call this one, not computeFinalScores directly. */
    public static function finalize(Game $game): void
    {
        $state = $game->state;
        $seats = $game->seats()->orderBy('seat_index')->get();

        // Step 1: affiliate the lowest remaining Ally of each race from hand, discard the rest
        foreach ($seats as $seat) {
            $hand = collect($seat->private_state['hand'] ?? []);
            $cardsByRace = $hand->groupBy('race');
            $affiliatedCards = $cardsByRace
                ->map(fn ($cards) => $cards->sortBy('value')->first())
                ->values();
            $newlyAffiliated = $affiliatedCards
                ->map(fn ($card) => collect($card)->except('id')->all())
                ->all();

            AllyDiscard::addMany(
                $state,
                $cardsByRace->flatMap(fn ($cards) => $cards->sortBy('value')->skip(1)),
            );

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
            $lordDetails = collect($sp['recruited_lords'] ?? [])->map(function ($recruitedLord) use ($lords, $pointsBySlug) {
                $slug = $recruitedLord['lord_slug'];
                $lord = $lords->get($slug);

                return [
                    'slug' => $slug,
                    'name_fa' => $lord?->name_fa ?? $slug,
                    'guild' => $lord?->guild,
                    'points' => $pointsBySlug[$slug] ?? 0,
                    'status' => $recruitedLord['status'] ?? 'free',
                ];
            })->values();
            $lordsIp = $lordDetails->sum('points');

            $affiliatedAllies = collect($sp['affiliated_allies'] ?? []);
            $allyDetails = collect(self::RACES)->map(function ($race) use ($affiliatedAllies) {
                $values = $affiliatedAllies->where('race', $race)
                    ->pluck('value')
                    ->map(fn ($value) => (int) $value)
                    ->sortDesc()
                    ->values();

                return [
                    'race' => $race,
                    'values' => $values->all(),
                    'card_count' => $values->count(),
                    'points' => $values->max() ?? 0,
                ];
            })->filter(fn ($detail) => count($detail['values']) > 0)->values();
            $alliesIp = $allyDetails->sum('points');

            $monsterTokens = collect($sp['monster_tokens_revealed'] ?? [])
                ->map(fn ($value) => (int) $value)
                ->values();
            $monsterIp = $monsterTokens->sum();

            $locationDetails = collect($sp['controlled_locations'] ?? [])->map(function ($slug) use ($locations, $sp, $state, $guildBySlug, $pointsBySlug, $keyCountBySlug) {
                $location = $locations->get($slug);
                $points = $location
                    ? LocationScoringEngine::score($location->scoring_code, $location->params, $sp, $state['seats_public'], $guildBySlug, $pointsBySlug, $keyCountBySlug)
                    : 0;

                return [
                    'slug' => $slug,
                    'name_fa' => $location?->name_fa ?? $slug,
                    'description_fa' => $location?->description_fa,
                    'scoring_code' => $location?->scoring_code,
                    'params' => $location?->params ?? [],
                    'points' => $points,
                ];
            })->values();
            $locationsIp = $locationDetails->sum('points');
            $highestSingleLord = $lordDetails->max('points') ?? 0;

            $scores[$sp['seat_index']] = [
                'lords' => $lordsIp,
                'allies' => $alliesIp,
                'monster_tokens' => $monsterIp,
                'locations' => $locationsIp,
                'total' => $lordsIp + $alliesIp + $monsterIp + $locationsIp,
                'pearls' => $sp['pearls'],
                'highest_single_lord' => $highestSingleLord,
                'tie_breakers' => [
                    'pearls' => $sp['pearls'],
                    'highest_single_lord' => $highestSingleLord,
                ],
                'breakdown' => [
                    'lords' => $lordDetails->all(),
                    'allies' => $allyDetails->all(),
                    'monster_tokens' => $monsterTokens->all(),
                    'locations' => $locationDetails->all(),
                ],
            ];
        }

        // Step 5: winner, tie-broken by Pearls then highest single Lord
        $winnerSeat = collect($scores)->keys()->sort(fn ($a, $b) => [$scores[$b]['total'], $scores[$b]['pearls'], $scores[$b]['highest_single_lord']]
            <=> [$scores[$a]['total'], $scores[$a]['pearls'], $scores[$a]['highest_single_lord']]
        )->first();

        $state['final_scores'] = $scores;
        $state['winner_seat'] = $winnerSeat;
        $game->state = $state;
        $game->status = 'finished';
    }
}
