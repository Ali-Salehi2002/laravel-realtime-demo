<?php

namespace Tests\Unit;

use App\Support\Game\PublicStateSerializer;
use PHPUnit\Framework\TestCase;

class PublicStateSerializerTest extends TestCase
{
    public function test_it_serializes_games_created_before_the_exploration_discard_was_added(): void
    {
        $state = [
            'board' => [
                'lord_deck' => ['lord-a'],
                'exploration_deck' => [['type' => 'ally']],
                'location_deck' => ['location-a'],
                'council' => ['octopus' => []],
            ],
            'turn' => ['active_seat' => 0],
            'armed_abilities' => [],
            'pending' => null,
            'seats_public' => [],
        ];

        $publicState = PublicStateSerializer::forBroadcast($state);

        $this->assertSame(0, $publicState['board']['exploration_discard_count']);
        $this->assertArrayNotHasKey('exploration_discard', $publicState['board']);
    }
}
