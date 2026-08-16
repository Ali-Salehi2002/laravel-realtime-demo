<?php

namespace Tests\Unit;

use App\Support\Game\ExplorationEngine;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

class ExplorationDeckTest extends TestCase
{
    #[Test]
    public function drawing_the_last_card_immediately_recycles_the_discard_pile(): void
    {
        $lastCard = ['type' => 'ally', 'race' => 'octopus', 'value' => 2];
        $discardedCards = [
            ['type' => 'ally', 'race' => 'crab', 'value' => 3],
            ['type' => 'monster'],
        ];
        $state = [
            'board' => [
                'exploration_deck' => [$lastCard],
                'exploration_discard' => $discardedCards,
                'exploration_track' => [],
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

        $this->assertSame($lastCard, $result['card']);
        $this->assertCount(2, $state['board']['exploration_deck']);
        $this->assertEqualsCanonicalizing($discardedCards, $state['board']['exploration_deck']);
        $this->assertSame([], $state['board']['exploration_discard']);
    }
}
