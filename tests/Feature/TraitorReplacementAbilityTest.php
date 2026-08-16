<?php

namespace Tests\Feature;

use App\Actions\Game\ResolveAbilityTargetAction;
use App\Models\Game;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class TraitorReplacementAbilityTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function corruptor_recruited_by_traitor_offers_and_completes_its_five_pearl_recruitment(): void
    {
        $game = Game::query()->create([
            'room_code' => 'TRAITOR',
            'status' => 'active',
            'player_count' => 2,
            'state' => [
                'settings' => ['disable_seven_lords_trigger' => true],
                'board' => [
                    'court' => ['court-first', 'corruptor', 'court-second', 'court-third'],
                    'lord_deck' => [],
                    'available_locations' => [],
                ],
                'seats_public' => [
                    [
                        'seat_index' => 0,
                        'pearls' => 5,
                        'free_keys' => 0,
                        'recruited_lords' => [
                            ['instance_id' => 'traitor-source', 'lord_slug' => 'traitor', 'status' => 'free'],
                            ['instance_id' => 'old-lord', 'lord_slug' => 'diplomat', 'status' => 'free'],
                        ],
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
                'turn' => ['active_seat' => 0, 'phase' => 'plot_at_court'],
                'pending' => ['type' => 'ability_target_choice', 'payload' => [
                    'ability_code' => 'replace_own_lord_with_court_choice',
                    'actor_seat' => 0,
                    'eligible_own_lord_instance_ids' => ['old-lord'],
                    'eligible_court_slugs' => ['court-first', 'corruptor', 'court-second', 'court-third'],
                ]],
                'armed_abilities' => [],
            ],
        ]);
        $seat = $game->seats()->create([
            'seat_index' => 0,
            'display_name' => 'Player',
            'private_state' => ['hand' => []],
        ]);

        $action = new ResolveAbilityTargetAction;
        $action->authorize($game, $seat, []);
        $action->apply($game, $seat, [
            'own_lord_instance_id' => 'old-lord',
            'court_lord_slug' => 'corruptor',
        ]);

        $state = $game->state;
        $this->assertSame('ability_target_choice', $state['pending']['type']);
        $this->assertSame('discount_recruit_second_court_slot', $state['pending']['payload']['ability_code']);
        $this->assertSame('court-second', $state['pending']['payload']['target_lord_slug']);
        $this->assertTrue(collect($state['seats_public'][0]['recruited_lords'])->contains('lord_slug', 'corruptor'));
        $this->assertFalse(collect($state['seats_public'][0]['recruited_lords'])->contains('instance_id', 'old-lord'));
        $this->assertSame(0, $state['turn']['active_seat']);

        $action->authorize($game, $seat, []);
        $action->apply($game, $seat, ['accept' => true]);

        $state = $game->state;
        $this->assertSame(0, $state['seats_public'][0]['pearls']);
        $this->assertTrue(collect($state['seats_public'][0]['recruited_lords'])->contains('lord_slug', 'court-second'));
        $this->assertNull($state['pending']);
        $this->assertSame(1, $state['turn']['active_seat']);
    }
}
