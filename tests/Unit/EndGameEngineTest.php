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

    private function state(bool $disableSevenLordsTrigger): array
    {
        return [
            'settings' => ['disable_seven_lords_trigger' => $disableSevenLordsTrigger],
            'board' => [
                'court' => ['lord-1', 'lord-2', 'lord-3'],
                'lord_deck' => ['lord-4'],
            ],
            'seats_public' => [
                [
                    'seat_index' => 0,
                    'recruited_lords' => array_fill(0, 7, ['lord_slug' => 'test-lord']),
                ],
                [
                    'seat_index' => 1,
                    'recruited_lords' => [],
                ],
            ],
        ];
    }
}
