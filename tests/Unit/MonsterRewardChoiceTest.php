<?php

namespace Tests\Unit;

use App\Actions\Game\ExploreFightMonsterAction;
use App\Models\Game;
use App\Models\GameSeat;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class MonsterRewardChoiceTest extends TestCase
{
    #[Test]
    #[DataProvider('choiceRewardPositions')]
    public function pending_reward_choice_reports_guaranteed_keys(
        int $threatPosition,
        int $expectedKeys,
        int $expectedIcons,
    ): void {
        $game = new Game([
            'status' => 'active',
            'player_count' => 2,
            'state' => [
                'board' => [
                    'exploration_track' => [['card' => ['type' => 'monster'], 'status' => 'revealed']],
                    'exploration_discard' => [],
                    'threat_track_position' => $threatPosition,
                ],
                'turn' => ['active_seat' => 0, 'phase' => 'exploring'],
                'pending' => null,
                'armed_abilities' => [],
                'seats_public' => [
                    [
                        'seat_index' => 0,
                        'pearls' => 0,
                        'free_keys' => 0,
                        'recruited_lords' => [],
                    ],
                    [
                        'seat_index' => 1,
                        'pearls' => 0,
                        'free_keys' => 0,
                        'recruited_lords' => [],
                    ],
                ],
            ],
        ]);
        $seat = new GameSeat(['seat_index' => 0]);

        (new ExploreFightMonsterAction)->apply($game, $seat, []);

        $state = $game->state;
        $this->assertSame($expectedKeys, $state['seats_public'][0]['free_keys']);
        $this->assertSame('monster_reward_choice', $state['pending']['type']);
        $this->assertSame($expectedIcons, $state['pending']['payload']['icons']);
        $this->assertSame($expectedKeys, $state['pending']['payload']['keys']);
    }

    public static function choiceRewardPositions(): array
    {
        return [
            'icons without a key' => [2, 0, 2],
            'one key and one icon' => [4, 1, 1],
            'one key and two icons' => [5, 1, 2],
        ];
    }
}
