<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $lordRows = json_decode(
            file_get_contents(database_path('seeders/data/lords.json')),
            true,
            flags: JSON_THROW_ON_ERROR,
        );
        $locationRows = json_decode(
            file_get_contents(database_path('seeders/data/locations.json')),
            true,
            flags: JSON_THROW_ON_ERROR,
        );
        $now = now();

        DB::table('lords')->upsert(array_map(fn (array $row): array => [
            'slug' => $row['id'],
            'name_fa' => $row['name_fa'],
            'guild' => $row['guild'],
            'race_fa' => $row['race_fa'],
            'required_race_count' => $row['cost']['required_race_count'],
            'mandatory_race' => $row['cost']['mandatory_race'],
            'min_total_value' => $row['cost']['min_total_value'],
            'influence_points' => $row['influence_points'],
            'key_count' => $row['key_count'],
            'ability' => json_encode($row['ability'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR),
            'created_at' => $now,
            'updated_at' => $now,
        ], $lordRows), ['slug'], [
            'name_fa',
            'guild',
            'race_fa',
            'required_race_count',
            'mandatory_race',
            'min_total_value',
            'influence_points',
            'key_count',
            'ability',
            'updated_at',
        ]);

        DB::table('locations')->upsert(array_map(fn (array $row): array => [
            'slug' => $row['id'],
            'name_fa' => $row['name_fa'],
            'description_fa' => $row['description_fa'],
            'scoring_code' => $row['scoring_code'],
            'params' => json_encode($row['params'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR),
            'created_at' => $now,
            'updated_at' => $now,
        ], $locationRows), ['slug'], [
            'name_fa',
            'description_fa',
            'scoring_code',
            'params',
            'updated_at',
        ]);

        $this->repairRoomsCreatedWithoutReferenceData(
            array_column($lordRows, 'id'),
            array_column($locationRows, 'id'),
        );
    }

    public function down(): void
    {
        // These catalogs are required application data and may be in use by active games.
    }

    private function repairRoomsCreatedWithoutReferenceData(array $lordSlugs, array $locationSlugs): void
    {
        $games = DB::table('games')
            ->whereIn('status', ['active', 'final_round'])
            ->get(['id', 'state']);

        foreach ($games as $game) {
            $state = json_decode($game->state, true, flags: JSON_THROW_ON_ERROR);
            $board = $state['board'] ?? null;

            if (! is_array($board)) {
                continue;
            }

            $availableLocations = $board['available_locations'] ?? [];
            $wasCreatedWithoutCatalogs = empty($board['court'])
                && empty($board['lord_deck'])
                && count(array_filter($availableLocations)) === 0;

            if (! $wasCreatedWithoutCatalogs) {
                continue;
            }

            $shuffledLords = $lordSlugs;
            $shuffledLocations = $locationSlugs;
            shuffle($shuffledLords);
            shuffle($shuffledLocations);

            $state['board']['court'] = array_splice($shuffledLords, 0, 6);
            $state['board']['lord_deck'] = $shuffledLords;
            $state['board']['available_locations'] = [array_shift($shuffledLocations)];
            $state['board']['location_deck'] = $shuffledLocations;

            DB::table('games')->where('id', $game->id)->update([
                'state' => json_encode($state, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR),
                'updated_at' => now(),
            ]);
        }
    }
};
