<?php

namespace Tests\Unit;

use App\Support\Game\EndGameEngine;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

class EndGameEngineTest extends TestCase
{
    #[Test]
    public function seven_lords_does_not_end_the_game_when_the_rule_is_disabled(): void
    {
        $state = $this->state(disableSevenLordsTrigger: true);

        EndGameEngine::checkAndMaybeStart($state, 0, 2);

        $this->assertArrayNotHasKey('end_game', $state);
    }

    #[Test]
    public function seven_lords_still_starts_the_final_round_by_default(): void
    {
        $state = $this->state(disableSevenLordsTrigger: false);

        EndGameEngine::checkAndMaybeStart($state, 0, 2);

        $this->assertSame('seven_lords', $state['end_game']['reason']);
        $this->assertSame([1], $state['end_game']['remaining_final_turns']);
    }

    #[Test]
    public function an_incomplete_required_court_refill_starts_the_final_round(): void
    {
        $state = $this->state(disableSevenLordsTrigger: true);
        $state['board']['court'] = ['lord-1', 'lord-2', 'lord-3', 'lord-4', 'lord-5'];
        $state['board']['lord_deck'] = [];

        EndGameEngine::checkAndMaybeStart($state, 0, 2, courtRefillIncomplete: true);

        $this->assertSame('court_starved', $state['end_game']['reason']);
        $this->assertSame([1], $state['end_game']['remaining_final_turns']);
    }

    #[Test]
    public function an_empty_deck_does_not_end_the_game_without_a_failed_refill(): void
    {
        $state = $this->state(disableSevenLordsTrigger: true);
        $state['board']['court'] = ['lord-1', 'lord-2', 'lord-3', 'lord-4', 'lord-5'];
        $state['board']['lord_deck'] = [];

        EndGameEngine::checkAndMaybeStart($state, 0, 2);

        $this->assertArrayNotHasKey('end_game', $state);
    }

    #[Test]
    public function final_turns_can_only_be_consumed_in_turn_order(): void
    {
        $state = $this->state(disableSevenLordsTrigger: false, playerCount: 3);

        EndGameEngine::checkAndMaybeStart($state, 0, 3);

        $this->assertSame([0, 1, 2], $state['end_game']['final_turn_order']);
        $this->assertSame([0], $state['end_game']['completed_final_turns']);
        $this->assertFalse(EndGameEngine::consumeFinalTurnIfNeeded($state, 2));
        $this->assertSame([1, 2], $state['end_game']['remaining_final_turns']);

        $this->assertFalse(EndGameEngine::consumeFinalTurnIfNeeded($state, 1));
        $this->assertSame([2], $state['end_game']['remaining_final_turns']);
        $this->assertSame([0, 1], $state['end_game']['completed_final_turns']);

        $this->assertTrue(EndGameEngine::consumeFinalTurnIfNeeded($state, 2));
        $this->assertSame([], $state['end_game']['remaining_final_turns']);
        $this->assertSame([0, 1, 2], $state['end_game']['completed_final_turns']);
    }

    public function test_final_turns_follow_the_randomized_turn_order(): void
    {
        $state = $this->state(disableSevenLordsTrigger: false, playerCount: 3);
        $state['turn_order'] = [0, 2, 1];

        EndGameEngine::checkAndMaybeStart($state, 0, 3);

        $this->assertSame([0, 2, 1], $state['end_game']['final_turn_order']);
        $this->assertSame([2, 1], $state['end_game']['remaining_final_turns']);
    }

    #[Test]
    public function an_empty_final_turn_queue_cannot_be_finished_again_by_an_unrelated_action(): void
    {
        $state = $this->state(disableSevenLordsTrigger: false);
        $state['end_game'] = [
            'triggered_by_seat' => 0,
            'reason' => 'seven_lords',
            'remaining_final_turns' => [],
        ];

        $this->assertFalse(EndGameEngine::consumeFinalTurnIfNeeded($state, 0));
    }

    private function state(bool $disableSevenLordsTrigger, int $playerCount = 2): array
    {
        $seats = [];
        for ($seatIndex = 0; $seatIndex < $playerCount; $seatIndex++) {
            $seats[] = [
                'seat_index' => $seatIndex,
                'recruited_lords' => $seatIndex === 0
                    ? array_fill(0, 7, ['lord_slug' => 'test-lord'])
                    : [],
            ];
        }

        return [
            'settings' => ['disable_seven_lords_trigger' => $disableSevenLordsTrigger],
            'board' => [
                'court' => ['lord-1', 'lord-2', 'lord-3'],
                'lord_deck' => ['lord-4'],
            ],
            'seats_public' => $seats,
        ];
    }
}
