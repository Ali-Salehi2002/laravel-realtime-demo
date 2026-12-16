<?php

namespace Tests\Unit;

use App\Actions\Game\ControlLocationAction;
use App\Actions\Game\ControlLocationDrawAction;
use App\Exceptions\GameActionException;
use App\Models\Game;
use App\Models\GameSeat;
use App\Support\Game\Abilities\DrawAndChooseLocationResolver;
use App\Support\Game\Abilities\OnRecruitAbilityTrigger;
use App\Support\Game\TurnEngine;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

class LocationControlRulesTest extends TestCase
{
    #[Test]
    public function reaching_three_keys_immediately_enters_the_required_location_phase(): void
    {
        $game = $this->game(
            ['available_locations' => ['revealed-1', 'revealed-2']],
            ['phase' => 'plot_at_court'],
        );

        $result = TurnEngine::endAction($game, 0);

        $this->assertSame('must_control_location', $result);
        $this->assertSame('must_control_location', $game->state['turn']['phase']);
        $this->assertSame('revealed', $game->state['turn']['location_choice_mode']);
        $this->assertSame(['revealed-1', 'revealed-2'], $game->state['turn']['location_choice_slugs']);
    }

    #[Test]
    public function drawing_locations_replaces_the_current_choice_without_hiding_old_revealed_tiles(): void
    {
        $game = $this->game([
            'available_locations' => ['old-1', 'old-2', 'old-3', 'old-4', 'old-5'],
            'location_deck' => ['new-1', 'new-2', 'new-3', 'new-4', 'new-5'],
        ]);
        $seat = new GameSeat(['seat_index' => 0]);

        $action = new ControlLocationDrawAction;
        $action->authorize($game, $seat, ['draw_count' => 4]);
        $action->apply($game, $seat, ['draw_count' => 4]);

        $state = $game->state;
        $this->assertSame(['new-1', 'new-2', 'new-3', 'new-4'], $state['turn']['location_choice_slugs']);
        $this->assertSame('drawn', $state['turn']['location_choice_mode']);
        $this->assertSame(
            ['old-1', 'old-2', 'old-3', 'old-4', 'old-5', 'new-1', 'new-2', 'new-3', 'new-4'],
            $state['board']['available_locations'],
        );
    }

    #[Test]
    public function a_player_cannot_request_more_location_tiles_than_remain_in_the_deck(): void
    {
        $game = $this->game(['location_deck' => ['new-1', 'new-2']]);
        $seat = new GameSeat(['seat_index' => 0]);

        $this->expectException(GameActionException::class);
        $this->expectExceptionMessage('Only 2 Location tiles remain.');

        (new ControlLocationDrawAction)->authorize($game, $seat, ['draw_count' => 3]);
    }

    #[Test]
    public function a_player_who_drew_new_locations_cannot_choose_an_old_revealed_location(): void
    {
        $game = $this->game([
            'available_locations' => ['old-1', 'new-1'],
            'location_deck' => ['face-down'],
        ], [
            'location_draw_used' => true,
            'location_choice_mode' => 'drawn',
            'location_choice_slugs' => ['new-1'],
        ]);
        $seat = new GameSeat(['seat_index' => 0]);

        $this->expectException(GameActionException::class);
        $this->expectExceptionMessage('current choice');

        (new ControlLocationAction)->authorize($game, $seat, ['location_slug' => 'old-1']);
    }

    #[Test]
    public function black_chimney_is_immediately_replaced_and_is_never_controlled(): void
    {
        $game = $this->game([
            'available_locations' => ['black_chimney', 'old-1'],
            'location_deck' => ['hidden-a', 'hidden-b'],
        ]);
        $seat = new GameSeat(['seat_index' => 0]);
        $action = new ControlLocationAction;

        $action->authorize($game, $seat, ['location_slug' => 'black_chimney']);
        $event = $action->apply($game, $seat, ['location_slug' => 'black_chimney']);

        $state = $game->state;
        $controlled = $state['seats_public'][0]['controlled_locations'];

        $this->assertCount(1, $controlled);
        $this->assertContains($controlled[0], ['hidden-a', 'hidden-b']);
        $this->assertNotContains('black_chimney', $controlled);
        $this->assertContains('black_chimney', $state['board']['location_deck']);
        $this->assertSame('black_chimney', $event['payload']['selected_location_slug']);
        $this->assertSame($controlled[0], $event['payload']['location_slug']);
        $this->assertNull($state['pending']);
    }

    #[Test]
    public function a_draw_and_choose_location_ability_replaces_black_chimney_and_covers_its_lord(): void
    {
        $game = $this->game([
            'available_locations' => ['old-1'],
            'location_deck' => ['black_chimney', 'drawn-other', 'hidden-replacement'],
        ]);
        $state = $game->state;
        $state['seats_public'][0]['recruited_lords'] = [[
            'instance_id' => 'ambassador-1',
            'lord_slug' => 'sage',
            'status' => 'free',
        ]];

        $resolver = new DrawAndChooseLocationResolver;
        $pending = $resolver->computePending($state, 'ambassador-1', 0, ['draw_count' => 2]);
        $resolver->resolve($state, $pending, ['chosen_location_slug' => 'black_chimney'], $game);

        $this->assertSame(['hidden-replacement'], $state['seats_public'][0]['controlled_locations']);
        $this->assertSame('covered', $state['seats_public'][0]['recruited_lords'][0]['status']);
        $this->assertSame(
            'hidden-replacement',
            $state['seats_public'][0]['recruited_lords'][0]['covered_by_location_slug'],
        );
        $this->assertSame(['old-1', 'drawn-other'], $state['board']['available_locations']);
        $this->assertSame(['black_chimney'], $state['board']['location_deck']);
    }

    #[Test]
    public function a_one_region_lord_ability_covers_only_its_source_lord_and_preserves_free_keys(): void
    {
        $game = $this->game([
            'available_locations' => ['old-1'],
            'location_deck' => ['hidden-choice', 'still-hidden'],
        ]);
        $state = $game->state;
        $state['seats_public'][0]['free_keys'] = 1;
        $state['seats_public'][0]['recruited_lords'] = [[
            'instance_id' => 'ascetic-1',
            'lord_slug' => 'ascetic',
            'status' => 'free',
        ]];

        $resolver = new DrawAndChooseLocationResolver;
        $pending = $resolver->computePending($state, 'ascetic-1', 0, ['draw_count' => 1]);

        $this->assertSame(['hidden-choice'], $pending['drawn']);
        $this->assertSame(['old-1'], $state['board']['available_locations']);

        $resolver->resolve($state, $pending, ['chosen_location_slug' => 'hidden-choice'], $game);
        $game->state = $state;
        $result = TurnEngine::endAction($game, 0);
        $state = $game->state;

        $this->assertSame('continues', $result);
        $this->assertSame(1, $state['seats_public'][0]['free_keys']);
        $this->assertSame(['hidden-choice'], $state['seats_public'][0]['controlled_locations']);
        $this->assertSame('covered', $state['seats_public'][0]['recruited_lords'][0]['status']);
        $this->assertSame('hidden-choice', $state['seats_public'][0]['recruited_lords'][0]['covered_by_location_slug']);
        $this->assertSame(['old-1'], $state['board']['available_locations']);
        $this->assertSame(['still-hidden'], $state['board']['location_deck']);
        $this->assertSame('plot_at_court', $state['turn']['phase']);
    }

    #[Test]
    public function ascetic_randomly_controls_a_revealed_location_without_a_prompt_when_the_deck_is_empty(): void
    {
        $revealed = ['revealed-1', 'revealed-2', 'revealed-3'];
        $game = $this->game([
            'available_locations' => $revealed,
            'location_deck' => [],
        ], [
            'phase' => 'plot_at_court',
        ]);
        $state = $game->state;
        $state['seats_public'][0]['free_keys'] = 0;
        $state['seats_public'][0]['recruited_lords'] = [[
            'instance_id' => 'ascetic-1',
            'lord_slug' => 'ascetic',
            'status' => 'free',
        ]];

        $abilitySkipped = OnRecruitAbilityTrigger::apply(
            $state,
            $game,
            0,
            'ascetic-1',
            [
                'ability_code' => 'draw_and_take_location',
                'trigger' => 'on_recruit',
                'target' => 'location_draw_choice',
                'params' => ['draw_count' => 1],
                'resolution' => 'immediate',
            ],
        );

        $controlled = $state['seats_public'][0]['controlled_locations'];
        $this->assertFalse($abilitySkipped);
        $this->assertNull($state['pending']);
        $this->assertCount(1, $controlled);
        $this->assertContains($controlled[0], $revealed);
        $this->assertCount(2, $state['board']['available_locations']);
        $this->assertNotContains($controlled[0], $state['board']['available_locations']);
        $this->assertSame('covered', $state['seats_public'][0]['recruited_lords'][0]['status']);
        $this->assertSame($controlled[0], $state['seats_public'][0]['recruited_lords'][0]['covered_by_location_slug']);

        $game->state = $state;
        $this->assertSame('continues', TurnEngine::endAction($game, 0));
        $this->assertSame('plot_at_court', $game->state['turn']['phase']);
    }

    #[Test]
    public function multi_region_lords_sample_only_their_allowed_number_from_revealed_locations(): void
    {
        $revealed = ['revealed-1', 'revealed-2', 'revealed-3', 'revealed-4'];
        $game = $this->game([
            'available_locations' => $revealed,
            'location_deck' => [],
        ]);
        $state = $game->state;

        $pending = (new DrawAndChooseLocationResolver)->computePending(
            $state,
            'sage-1',
            0,
            ['draw_count' => 2],
        );

        $this->assertSame('revealed', $pending['draw_source']);
        $this->assertCount(2, $pending['drawn']);
        $this->assertEmpty(array_diff($pending['drawn'], $revealed));
        $this->assertArrayNotHasKey('auto_resolve_input', $pending);
        $this->assertSame($revealed, $state['board']['available_locations']);
    }

    #[Test]
    #[TestWith([2, ['hidden-1'], true])]
    #[TestWith([3, ['hidden-1'], false])]
    #[TestWith([3, ['hidden-1', 'hidden-2'], true])]
    public function a_short_location_draw_is_filled_from_revealed_tiles(int $drawCount, array $hidden, bool $chooseRevealed): void
    {
        $revealed = ['revealed-1', 'revealed-2', 'revealed-3', 'revealed-4'];
        $game = $this->game([
            'available_locations' => $revealed,
            'location_deck' => $hidden,
        ]);
        $state = $game->state;
        $resolver = new DrawAndChooseLocationResolver;
        $pending = $resolver->computePending($state, 'ambassador-1', 0, ['draw_count' => $drawCount]);
        $revealedChoices = array_slice($pending['drawn'], count($hidden));

        $this->assertSame('mixed', $pending['draw_source']);
        $this->assertCount($drawCount, $pending['drawn']);
        $this->assertCount($drawCount, array_unique($pending['drawn']));
        $this->assertSame($hidden, array_slice($pending['drawn'], 0, count($hidden)));
        $this->assertEmpty(array_diff($revealedChoices, $revealed));
        $this->assertArrayNotHasKey('auto_resolve_input', $pending);
        $this->assertSame([], $state['board']['location_deck']);
        $this->assertSame($revealed, $state['board']['available_locations']);

        $chosen = $chooseRevealed ? $revealedChoices[0] : $hidden[0];
        $resolver->resolve($state, $pending, ['chosen_location_slug' => $chosen], $game);

        $this->assertSame([$chosen], $state['seats_public'][0]['controlled_locations']);
        $this->assertSame(
            array_values(array_diff([...$revealed, ...$hidden], [$chosen])),
            $state['board']['available_locations'],
        );
    }

    #[Test]
    public function a_short_location_draw_only_offers_black_chimney_if_it_has_a_hidden_replacement(): void
    {
        $revealed = ['revealed-1', 'revealed-2'];
        $game = $this->game([
            'available_locations' => $revealed,
            'location_deck' => ['black_chimney', 'hidden-1'],
        ]);
        $state = $game->state;

        $pending = (new DrawAndChooseLocationResolver)->computePending($state, 'elder-1', 0, ['draw_count' => 3]);

        $this->assertEqualsCanonicalizing(['hidden-1', ...$revealed], $pending['drawn']);
        $this->assertSame(['black_chimney'], $state['board']['location_deck']);
    }

    #[Test]
    public function three_key_lord_definitions_draw_exactly_one_two_or_three_hidden_regions(): void
    {
        $definitions = collect(json_decode(
            file_get_contents(database_path('seeders/data/lords.json')),
            true,
            flags: JSON_THROW_ON_ERROR,
        ))->keyBy('id');

        foreach (['ascetic' => 1, 'sage' => 2, 'elder' => 3] as $slug => $drawCount) {
            $ability = $definitions[$slug]['ability'];

            $this->assertSame('draw_and_take_location', $ability['ability_code']);
            $this->assertSame('location_draw_choice', $ability['target']);
            $this->assertSame($drawCount, $ability['params']['draw_count']);
        }
    }

    #[Test]
    public function lords_that_supply_keys_are_covered_by_the_location_and_lose_their_armed_ability(): void
    {
        $originalDefault = config('database.default');
        config([
            'database.default' => 'location-rules',
            'database.connections.location-rules' => [
                'driver' => 'sqlite',
                'database' => ':memory:',
                'prefix' => '',
                'foreign_key_constraints' => true,
            ],
        ]);

        try {
            Schema::connection('location-rules')->create('lords', function (Blueprint $table): void {
                $table->id();
                $table->string('slug')->unique();
                $table->unsignedTinyInteger('key_count');
            });
            DB::connection('location-rules')->table('lords')->insert([
                'slug' => 'key-lord',
                'key_count' => 2,
            ]);

            $game = $this->game();
            $state = $game->state;
            $state['seats_public'][0]['free_keys'] = 1;
            $state['seats_public'][0]['recruited_lords'] = [[
                'instance_id' => 'lord-instance-1',
                'lord_slug' => 'key-lord',
                'status' => 'free',
            ]];
            $state['armed_abilities'] = [[
                'source_lord_instance_id' => 'lord-instance-1',
                'fires_on' => 'future_action',
            ]];
            $game->state = $state;

            $seat = new GameSeat(['seat_index' => 0]);
            $action = new ControlLocationAction;
            $action->authorize($game, $seat, ['location_slug' => 'old-1']);
            $action->apply($game, $seat, ['location_slug' => 'old-1']);

            $state = $game->state;
            $coveredLord = $state['seats_public'][0]['recruited_lords'][0];
            $this->assertSame('covered', $coveredLord['status']);
            $this->assertSame('old-1', $coveredLord['covered_by_location_slug']);
            $this->assertSame([], $state['armed_abilities']);
            $this->assertSame(0, $state['seats_public'][0]['free_keys']);
        } finally {
            DB::purge('location-rules');
            config(['database.default' => $originalDefault]);
        }
    }

    private function game(array $boardOverrides = [], array $turnOverrides = []): Game
    {
        return new Game([
            'status' => 'active',
            'player_count' => 2,
            'state' => [
                'settings' => ['disable_seven_lords_trigger' => true],
                'board' => array_replace([
                    'available_locations' => ['old-1'],
                    'location_deck' => ['hidden-a'],
                    'court' => ['lord-1', 'lord-2', 'lord-3'],
                    'lord_deck' => ['lord-4'],
                ], $boardOverrides),
                'seats_public' => [
                    [
                        'seat_index' => 0,
                        'free_keys' => 3,
                        'pearls' => 0,
                        'recruited_lords' => [],
                        'controlled_locations' => [],
                    ],
                    [
                        'seat_index' => 1,
                        'free_keys' => 0,
                        'pearls' => 0,
                        'recruited_lords' => [],
                        'controlled_locations' => [],
                    ],
                ],
                'turn' => array_replace([
                    'active_seat' => 0,
                    'phase' => 'must_control_location',
                    'location_draw_used' => false,
                    'location_choice_mode' => 'revealed',
                    'location_choice_slugs' => $boardOverrides['available_locations'] ?? ['old-1'],
                ], $turnOverrides),
                'pending' => null,
                'armed_abilities' => [],
            ],
        ]);
    }
}
