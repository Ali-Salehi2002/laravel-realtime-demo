<?php

namespace Tests\Unit;

use App\Support\Game\ExplorationEngine;
use App\Support\Game\TurnEngine;
use App\Support\Game\TurnOrder;
use PHPUnit\Framework\TestCase;

class TurnOrderTest extends TestCase
{
    public function test_it_follows_the_saved_randomized_order(): void
    {
        $state = [
            'turn_order' => [2, 0, 1],
            'seats_public' => [
                ['seat_index' => 0],
                ['seat_index' => 1],
                ['seat_index' => 2],
            ],
        ];

        $this->assertSame(2, TurnOrder::nextSeat($state, 1, 3));
        $this->assertSame(0, TurnOrder::nextSeat($state, 2, 3));
        $this->assertSame([1, 2], TurnOrder::after($state, 0, 3));
    }

    public function test_games_without_a_saved_order_keep_the_legacy_seat_order(): void
    {
        $state = ['seats_public' => [
            ['seat_index' => 0],
            ['seat_index' => 1],
            ['seat_index' => 2],
        ]];

        $this->assertSame([1, 2], TurnOrder::after($state, 0, 3));
        $this->assertSame(0, TurnOrder::nextSeat($state, 2, 3));
    }

    public function test_an_invalid_saved_order_safely_falls_back(): void
    {
        $state = [
            'turn_order' => [0, 0, 8],
            'seats_public' => [
                ['seat_index' => 0],
                ['seat_index' => 1],
                ['seat_index' => 2],
            ],
        ];

        $this->assertSame([1, 2], TurnOrder::after($state, 0, 3));
    }

    public function test_turn_advancement_and_ally_offers_use_the_randomized_order(): void
    {
        $state = [
            'turn_order' => [0, 2, 1],
            'turn' => [
                'active_seat' => 0,
                'phase' => 'plot_at_court',
                'purchases_this_turn' => [],
                'current_price' => 1,
                'activated_this_turn' => [],
            ],
            'board' => [
                'exploration_deck' => [['type' => 'ally', 'race' => 'crab', 'value' => 2]],
                'exploration_discard' => [],
                'exploration_track' => [],
                'threat_track_position' => 1,
            ],
            'seats_public' => [
                ['seat_index' => 0, 'pearls' => 1, 'recruited_lords' => []],
                ['seat_index' => 1, 'pearls' => 1, 'recruited_lords' => []],
                ['seat_index' => 2, 'pearls' => 1, 'recruited_lords' => []],
            ],
            'armed_abilities' => [],
            'pending' => null,
        ];

        $explorationState = $state;
        ExplorationEngine::revealNextCard($explorationState, 0, 3);
        $this->assertSame([2, 1], $explorationState['pending']['payload']['queue']);

        TurnEngine::advanceTurn($state, 3);
        $this->assertSame(2, $state['turn']['active_seat']);
        TurnEngine::advanceTurn($state, 3);
        $this->assertSame(1, $state['turn']['active_seat']);
        TurnEngine::advanceTurn($state, 3);
        $this->assertSame(0, $state['turn']['active_seat']);
    }

    public function test_final_round_advancement_follows_the_saved_remaining_player_queue(): void
    {
        $state = [
            'turn_order' => [0, 1, 2],
            'turn' => [
                'active_seat' => 0,
                'phase' => 'plot_at_court',
            ],
            'end_game' => [
                'triggered_by_seat' => 0,
                'final_turn_order' => [0, 2, 1],
                'completed_final_turns' => [0],
                'remaining_final_turns' => [2, 1],
            ],
            'seats_public' => [
                ['seat_index' => 0, 'recruited_lords' => []],
                ['seat_index' => 1, 'recruited_lords' => []],
                ['seat_index' => 2, 'recruited_lords' => []],
            ],
        ];

        TurnEngine::advanceTurn($state, 3);

        $this->assertSame(2, $state['turn']['active_seat']);
    }
}
