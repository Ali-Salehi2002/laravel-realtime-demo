<?php

namespace Tests\Unit;

use App\Actions\Game\ExploreContinueAction;
use App\Actions\Game\ExploreFightMonsterAction;
use App\Exceptions\GameActionException;
use App\Models\Game;
use App\Models\GameSeat;
use App\Support\Game\ExplorationEngine;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class ExplorationForcedMonsterTest extends TestCase
{
    #[Test]
    public function revealing_a_monster_at_the_final_threat_position_forces_the_fight(): void
    {
        $state = [
            'board' => [
                'exploration_deck' => [['type' => 'monster']],
                'exploration_discard' => [],
                'exploration_track' => [],
                'threat_track_position' => ExplorationEngine::FINAL_THREAT_POSITION,
            ],
            'turn' => [
                'purchases_this_turn' => [],
                'current_price' => 1,
            ],
            'pending' => null,
            'seats_public' => [
                ['seat_index' => 0, 'pearls' => 0],
                ['seat_index' => 1, 'pearls' => 0],
            ],
        ];

        $result = ExplorationEngine::revealNextCard($state, 0, 2);

        $this->assertFalse($result['track_full']);
        $this->assertTrue($state['turn']['forced_fight']);
    }

    #[Test]
    public function continuing_is_rejected_at_the_final_threat_position_even_without_a_saved_force_flag(): void
    {
        $game = new Game([
            'state' => [
                'board' => [
                    'exploration_track' => [['card' => ['type' => 'monster'], 'status' => 'revealed']],
                    'exploration_deck' => [['type' => 'ally', 'race' => 'crab', 'value' => 1]],
                    'exploration_discard' => [],
                    'threat_track_position' => ExplorationEngine::FINAL_THREAT_POSITION,
                ],
                'turn' => ['active_seat' => 0, 'phase' => 'exploring'],
                'pending' => null,
            ],
        ]);
        $seat = new GameSeat(['seat_index' => 0]);

        $this->expectException(GameActionException::class);
        $this->expectExceptionMessage('You must fight this Monster.');

        (new ExploreContinueAction)->authorize($game, $seat, []);
    }

    #[Test]
    public function a_threat_track_forced_fight_does_not_grant_the_full_exploration_track_pearl(): void
    {
        $game = new Game([
            'status' => 'active',
            'player_count' => 2,
            'state' => [
                'settings' => ['disable_seven_lords_trigger' => true],
                'board' => [
                    'court' => [],
                    'lord_deck' => [],
                    'exploration_track' => [['card' => ['type' => 'monster'], 'status' => 'revealed']],
                    'exploration_discard' => [],
                    'council' => [],
                    'available_locations' => [],
                    'threat_track_position' => ExplorationEngine::FINAL_THREAT_POSITION,
                ],
                'turn' => [
                    'active_seat' => 0,
                    'phase' => 'exploring',
                    'forced_fight' => true,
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
                        'recruited_lords' => [],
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
        $seat = new GameSeat(['seat_index' => 0]);
        $action = new ExploreFightMonsterAction;

        $action->authorize($game, $seat, []);
        $event = $action->apply($game, $seat, []);

        $state = $game->state;
        $this->assertFalse($event['payload']['bonus_pearl']);
        $this->assertSame(0, $state['seats_public'][0]['pearls']);
        $this->assertSame(2, $state['seats_public'][0]['free_keys']);
        $this->assertSame(1, $state['board']['threat_track_position']);
        $this->assertSame(1, $state['turn']['active_seat']);
    }
}
