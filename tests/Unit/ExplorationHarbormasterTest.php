<?php

namespace Tests\Unit;

use App\Actions\Game\ExploreTakeFreeAction;
use App\Models\Game;
use App\Models\GameSeat;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class ExplorationHarbormasterTest extends TestCase
{
    #[Test]
    public function it_awards_one_pearl_per_distinct_swept_race_plus_the_last_slot_bonus(): void
    {
        $originalDefault = config('database.default');
        config([
            'database.default' => 'harbormaster-rules',
            'database.connections.harbormaster-rules' => [
                'driver' => 'sqlite',
                'database' => ':memory:',
                'prefix' => '',
                'foreign_key_constraints' => true,
            ],
        ]);
        DB::purge('harbormaster-rules');

        try {
            Schema::connection('harbormaster-rules')->create('lords', function (Blueprint $table): void {
                $table->id();
                $table->string('slug')->unique();
                $table->unsignedTinyInteger('key_count');
            });
            DB::connection('harbormaster-rules')->table('lords')->insert([
                'slug' => 'harbormaster',
                'key_count' => 1,
            ]);

            $track = collect([
                $this->ally('octopus', 1),
                $this->ally('octopus', 2),
                $this->ally('crab', 3),
                $this->ally('crab', 4),
                $this->ally('seahorse', 1),
                $this->ally('seahorse', 2),
                $this->ally('jellyfish', 5),
            ])->map(fn (array $card) => ['card' => $card, 'status' => 'unsold'])->all();

            $game = new Game([
                'status' => 'active',
                'player_count' => 2,
                'state' => [
                    'board' => [
                        'exploration_track' => $track,
                        'exploration_discard' => [],
                        'council' => [
                            'octopus' => [],
                            'crab' => [],
                            'seahorse' => [],
                            'jellyfish' => [],
                            'nautilus' => [],
                        ],
                    ],
                    'turn' => [
                        'active_seat' => 0,
                        'phase' => 'explore',
                        'forced_take' => true,
                        'purchases_this_turn' => [],
                        'current_price' => 1,
                        'activated_this_turn' => [],
                    ],
                    'pending' => null,
                    'armed_abilities' => [],
                    'seats_public' => [
                        [
                            'seat_index' => 0,
                            'pearls' => 2,
                            'free_keys' => 0,
                            'recruited_lords' => [[
                                'instance_id' => 'harbormaster-1',
                                'lord_slug' => 'harbormaster',
                                'status' => 'free',
                            ]],
                            'controlled_locations' => [],
                        ],
                        [
                            'seat_index' => 1,
                            'pearls' => 0,
                            'free_keys' => 0,
                            'recruited_lords' => [],
                            'controlled_locations' => [],
                        ],
                    ],
                ],
            ]);
            $seat = new class([
                'seat_index' => 0,
                'private_state' => ['hand' => []],
            ]) extends GameSeat {
                public function update(array $attributes = [], array $options = []): bool
                {
                    $this->fill($attributes);

                    return true;
                }
            };

            $event = (new ExploreTakeFreeAction)->apply($game, $seat, []);
            $state = $game->state;

            $this->assertTrue($event['payload']['bonus_pearl']);
            $this->assertSame(6, $state['seats_public'][0]['pearls']);
            $this->assertCount(2, $state['board']['council']['octopus']);
            $this->assertCount(2, $state['board']['council']['crab']);
            $this->assertCount(2, $state['board']['council']['seahorse']);
            $this->assertCount(0, $state['board']['council']['jellyfish']);
            $this->assertCount(1, $seat->private_state['hand']);
            $this->assertSame([], $state['board']['exploration_track']);
        } finally {
            Schema::connection('harbormaster-rules')->dropIfExists('lords');
            DB::purge('harbormaster-rules');
            config(['database.default' => $originalDefault]);
        }
    }

    private function ally(string $race, int $value): array
    {
        return ['type' => 'ally', 'race' => $race, 'value' => $value];
    }
}
