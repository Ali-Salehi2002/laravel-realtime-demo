<?php

namespace Tests\Unit;

use App\Models\Game;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

class GameStatusTest extends TestCase
{
    #[Test]
    public function a_new_lobby_room_has_not_started(): void
    {
        $this->assertFalse((new Game(['status' => 'lobby']))->hasStarted());
        $this->assertFalse((new Game(['status' => 'waiting']))->hasStarted());
    }

    #[Test]
    public function active_and_completed_games_count_as_started(): void
    {
        $this->assertTrue((new Game(['status' => 'active']))->hasStarted());
        $this->assertTrue((new Game(['status' => 'final_round']))->hasStarted());
        $this->assertTrue((new Game(['status' => 'finished']))->hasStarted());
    }
}
