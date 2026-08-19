<?php

namespace Tests\Unit;

use App\Support\Game\PublicStateSerializer;
use PHPUnit\Framework\TestCase;

class PublicStateSerializerTest extends TestCase
{
    public function test_it_reports_an_old_empty_deck_as_recycled_when_discarded_cards_exist(): void
    {
        $state = [
            'board' => [
                'lord_deck' => [],
                'exploration_deck' => [],
                'exploration_discard' => [
                    ['type' => 'ally'],
                    ['type' => 'monster'],
                ],
                'location_deck' => [],
                'council' => [],
            ],
            'turn' => [],
            'armed_abilities' => [],
            'pending' => null,
            'seats_public' => [],
        ];

        $publicState = PublicStateSerializer::forBroadcast($state);

        $this->assertSame(2, $publicState['board']['exploration_deck_count']);
        $this->assertSame(0, $publicState['board']['exploration_discard_count']);
    }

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

    public function test_it_exposes_the_final_turn_queue_to_all_players(): void
    {
        $state = [
            'board' => [
                'lord_deck' => [],
                'exploration_deck' => [],
                'location_deck' => [],
                'council' => [],
            ],
            'turn' => ['active_seat' => 1],
            'armed_abilities' => [],
            'pending' => null,
            'seats_public' => [],
            'end_game' => [
                'triggered_by_seat' => 0,
                'reason' => 'court_starved',
                'remaining_final_turns' => [1, 2],
            ],
        ];

        $publicState = PublicStateSerializer::forBroadcast($state);

        $this->assertSame([1, 2], $publicState['end_game']['remaining_final_turns']);
    }
}
