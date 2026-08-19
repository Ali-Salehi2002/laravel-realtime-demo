<?php

namespace Tests\Feature;

use App\Actions\Game\RecruitLordAction;
use App\Actions\Game\ResolveAbilityTargetAction;
use App\Exceptions\GameActionException;
use App\Models\Game;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class TraitorRecruitmentTimingTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function traitor_only_offers_lords_left_in_court_before_it_is_refilled(): void
    {
        $game = Game::query()->create([
            'room_code' => 'TRTIME',
            'status' => 'active',
            'player_count' => 2,
            'state' => [
                'settings' => ['disable_seven_lords_trigger' => true],
                'board' => [
                    'court' => ['traitor', 'peddler', 'guardian'],
                    'lord_deck' => ['trader', 'warden', 'priest', 'hunter', 'jailor'],
                    'exploration_discard' => [],
                    'available_locations' => [],
                ],
                'turn' => [
                    'active_seat' => 0,
                    'phase' => 'plot_at_court',
                    'purchases_this_turn' => [],
                    'current_price' => 1,
                    'activated_this_turn' => [],
                ],
                'pending' => null,
                'armed_abilities' => [],
                'seats_public' => [
                    [
                        'seat_index' => 0,
                        'pearls' => 0,
                        'free_keys' => 0,
                        'affiliated_allies' => [],
                        'recruited_lords' => [
                            ['instance_id' => 'existing-lord', 'lord_slug' => 'diplomat', 'status' => 'free'],
                        ],
                        'controlled_locations' => [],
                    ],
                    [
                        'seat_index' => 1,
                        'pearls' => 0,
                        'free_keys' => 0,
                        'affiliated_allies' => [],
                        'recruited_lords' => [],
                        'controlled_locations' => [],
                    ],
                ],
            ],
        ]);
        $seat = $game->seats()->create([
            'seat_index' => 0,
            'display_name' => 'Player',
            'private_state' => ['hand' => [
                ['id' => 'octopus-card', 'race' => 'octopus', 'value' => 4],
                ['id' => 'crab-card', 'race' => 'crab', 'value' => 5],
                ['id' => 'seahorse-card', 'race' => 'seahorse', 'value' => 3],
            ]],
        ]);
        $input = [
            'lord_slug' => 'traitor',
            'ally_card_ids' => ['octopus-card', 'crab-card', 'seahorse-card'],
        ];

        $action = new RecruitLordAction;
        $action->authorize($game, $seat, $input);
        $action->apply($game, $seat, $input);

        $state = $game->state;
        $this->assertSame('ability_target_choice', $state['pending']['type']);
        $this->assertSame('replace_own_lord_with_court_choice', $state['pending']['payload']['ability_code']);
        $this->assertSame(['peddler', 'guardian'], $state['pending']['payload']['eligible_court_slugs']);
        $this->assertSame(['peddler', 'guardian'], $state['board']['court']);
        $this->assertSame(0, $state['seats_public'][0]['pearls']);

        try {
            (new ResolveAbilityTargetAction)->apply($game, $seat, [
                'own_lord_instance_id' => 'existing-lord',
                'court_lord_slug' => 'trader',
            ]);
            $this->fail('A newly dealt Lord must not be accepted as a Traitor choice.');
        } catch (GameActionException $exception) {
            $this->assertSame('That Lord was not an eligible Court choice.', $exception->getMessage());
        }

        (new ResolveAbilityTargetAction)->apply($game, $seat, [
            'own_lord_instance_id' => 'existing-lord',
            'court_lord_slug' => 'guardian',
        ]);

        $state = $game->state;
        $this->assertCount(6, $state['board']['court']);
        $this->assertSame(['peddler', 'trader', 'warden', 'priest', 'hunter', 'jailor'], $state['board']['court']);
        $this->assertSame(2, $state['seats_public'][0]['pearls']);
        $this->assertTrue(collect($state['seats_public'][0]['recruited_lords'])->contains('lord_slug', 'guardian'));
    }
}
