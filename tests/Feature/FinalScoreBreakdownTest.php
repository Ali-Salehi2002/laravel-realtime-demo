<?php

namespace Tests\Feature;

use App\Models\Game;
use App\Models\LocationTile;
use App\Models\Lord;
use App\Support\Game\ScoringEngine;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class FinalScoreBreakdownTest extends TestCase
{
    use RefreshDatabase;

    public function test_final_scores_include_the_items_that_contributed_to_each_category(): void
    {
        Lord::create([
            'slug' => 'test-lord',
            'name_fa' => 'لرد آزمایشی',
            'guild' => 'merchant',
            'required_race_count' => 1,
            'mandatory_race' => 'octopus',
            'min_total_value' => 1,
            'influence_points' => 6,
            'key_count' => 1,
            'ability' => [],
        ]);

        LocationTile::create([
            'slug' => 'test-location',
            'name_fa' => 'منطقه آزمایشی',
            'description_fa' => 'امتیاز بر اساس هم‌پیمانان اختاپوس.',
            'scoring_code' => 'per_affiliated_race',
            'params' => ['race' => 'octopus', 'base' => 3, 'per_unit' => 2],
        ]);

        $game = Game::create([
            'room_code' => 'SCORE1',
            'status' => 'final_round',
            'player_count' => 2,
            'state' => [
                'board' => [
                    'monster_tokens_drawn' => [0 => [2, 4], 1 => []],
                ],
                'seats_public' => [
                    [
                        'seat_index' => 0,
                        'recruited_lords' => [['lord_slug' => 'test-lord', 'status' => 'free']],
                        'affiliated_allies' => [
                            ['race' => 'octopus', 'value' => 2],
                            ['race' => 'octopus', 'value' => 4],
                            ['race' => 'crab', 'value' => 1],
                        ],
                        'controlled_locations' => ['test-location'],
                        'pearls' => 7,
                    ],
                    [
                        'seat_index' => 1,
                        'recruited_lords' => [],
                        'affiliated_allies' => [],
                        'controlled_locations' => [],
                        'pearls' => 2,
                    ],
                ],
            ],
        ]);

        $game->seats()->createMany([
            [
                'seat_index' => 0,
                'display_name' => 'Alice',
                'private_state' => ['hand' => [
                    ['id' => 'ally-1', 'race' => 'octopus', 'value' => 3],
                    ['id' => 'ally-2', 'race' => 'crab', 'value' => 5],
                    ['id' => 'ally-3', 'race' => 'octopus', 'value' => 5],
                ]],
            ],
            [
                'seat_index' => 1,
                'display_name' => 'Bob',
                'private_state' => ['hand' => []],
            ],
        ]);

        ScoringEngine::finalize($game);

        $score = $game->state['final_scores'][0];

        $this->assertSame([
            ['race' => 'octopus', 'value' => 5, 'type' => 'ally'],
        ], $game->state['board']['exploration_discard']);

        $this->assertSame(6, $score['lords']);
        $this->assertSame(9, $score['allies']);
        $this->assertSame(6, $score['monster_tokens']);
        $this->assertSame(9, $score['locations']);
        $this->assertSame(30, $score['total']);
        $this->assertSame([
            'slug' => 'test-lord',
            'name_fa' => 'لرد آزمایشی',
            'guild' => 'merchant',
            'points' => 6,
            'status' => 'free',
        ], $score['breakdown']['lords'][0]);
        $this->assertSame(
            ['race' => 'octopus', 'values' => [4, 3, 2], 'card_count' => 3, 'points' => 4],
            $score['breakdown']['allies'][0],
        );
        $this->assertSame([2, 4], $score['breakdown']['monster_tokens']);
        $this->assertSame([
            'slug' => 'test-location',
            'name_fa' => 'منطقه آزمایشی',
            'description_fa' => 'امتیاز بر اساس هم‌پیمانان اختاپوس.',
            'scoring_code' => 'per_affiliated_race',
            'params' => ['race' => 'octopus', 'base' => 3, 'per_unit' => 2],
            'points' => 9,
        ], $score['breakdown']['locations'][0]);
        $this->assertSame([
            'pearls' => 7,
            'highest_single_lord' => 6,
        ], $score['tie_breakers']);
    }

    public function test_glass_city_scores_the_best_opponent_location_using_its_owners_tableau(): void
    {
        $lords = Lord::query()->orderBy('slug')->limit(3)->pluck('slug')
            ->map(fn (string $slug) => ['lord_slug' => $slug, 'status' => 'free'])->all();

        $game = Game::create([
            'room_code' => 'GLASS',
            'status' => 'final_round',
            'player_count' => 3,
            'state' => [
                'board' => ['monster_tokens_drawn' => []],
                'seats_public' => [
                    [
                        'seat_index' => 0,
                        'recruited_lords' => $lords,
                        'affiliated_allies' => [
                            ['race' => 'octopus', 'value' => 2],
                            ['race' => 'octopus', 'value' => 4],
                        ],
                        'controlled_locations' => ['glass_city', 'coral_dam'],
                        'pearls' => 1,
                    ],
                    [
                        'seat_index' => 1,
                        'recruited_lords' => [],
                        'affiliated_allies' => [],
                        'controlled_locations' => ['prison'],
                        'pearls' => 1,
                    ],
                    [
                        'seat_index' => 2,
                        'recruited_lords' => [],
                        'affiliated_allies' => [],
                        'controlled_locations' => ['oceanic_senate_assembly'],
                        'pearls' => 1,
                    ],
                ],
            ],
        ]);

        $game->seats()->createMany([
            [
                'seat_index' => 0,
                'display_name' => 'Alice',
                'private_state' => ['hand' => [['id' => 'ally-1', 'race' => 'octopus', 'value' => 3]]],
            ],
            ['seat_index' => 1, 'display_name' => 'Bob', 'private_state' => ['hand' => []]],
            ['seat_index' => 2, 'display_name' => 'Carol', 'private_state' => ['hand' => []]],
        ]);

        ScoringEngine::finalize($game);

        $scores = $game->state['final_scores'];
        $glassCity = $scores[0]['breakdown']['locations'][0];
        $this->assertSame(15, $scores[1]['locations']);
        $this->assertSame(4, $scores[2]['locations']);
        $this->assertSame(13, $glassCity['points']);
        $this->assertSame([
            'slug' => 'oceanic_senate_assembly',
            'name_fa' => 'مجمع سنای اقیانوسی',
            'seat_index' => 2,
        ], $glassCity['copied_location']);
        $this->assertSame(30, $scores[0]['locations']);
    }
}
