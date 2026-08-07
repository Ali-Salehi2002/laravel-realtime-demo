<?php

namespace Tests\Feature;

use App\Models\Game;
use App\Services\Game\GameSetupService;
use Tests\TestCase;

class RoomSettingsTest extends TestCase
{
    public function test_room_creation_passes_the_disabled_seven_lords_rule_to_game_setup(): void
    {
        $game = new Game([
            'room_code' => 'ABYSS',
            'status' => 'lobby',
            'player_count' => 4,
        ]);

        $this->mock(GameSetupService::class)
            ->shouldReceive('createRoom')
            ->once()
            ->with(4, ['disable_seven_lords_trigger' => true])
            ->andReturn($game);

        $this->post(route('rooms.create'), [
            'player_count' => 4,
            'disable_seven_lords_trigger' => true,
        ])->assertRedirect(route('rooms.lobby', ['roomCode' => 'ABYSS']));
    }
}
