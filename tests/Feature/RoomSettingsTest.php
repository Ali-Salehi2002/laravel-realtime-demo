<?php

namespace Tests\Feature;

use App\Models\Game;
use App\Services\Game\GameSetupService;
use Tests\TestCase;

class RoomSettingsTest extends TestCase
{
    public function test_room_creation_passes_enabled_settings_to_game_setup(): void
    {
        $game = new Game([
            'room_code' => 'ABYSS',
            'status' => 'lobby',
            'player_count' => 5,
        ]);

        $this->mock(GameSetupService::class)
            ->shouldReceive('createRoom')
            ->once()
            ->with([
                'disable_seven_lords_trigger' => true,
                'enable_pearl_donations' => true,
            ])
            ->andReturn($game);

        $this->post(route('rooms.create'), [
            'disable_seven_lords_trigger' => true,
            'enable_pearl_donations' => true,
        ])->assertRedirect(route('rooms.lobby', ['roomCode' => 'ABYSS']));
    }

    public function test_pearl_donations_are_off_by_default(): void
    {
        $game = new Game([
            'room_code' => 'QUIET',
            'status' => 'lobby',
            'player_count' => 5,
        ]);

        $this->mock(GameSetupService::class)
            ->shouldReceive('createRoom')
            ->once()
            ->with([
                'disable_seven_lords_trigger' => false,
                'enable_pearl_donations' => false,
            ])
            ->andReturn($game);

        $this->post(route('rooms.create'))
            ->assertRedirect(route('rooms.lobby', ['roomCode' => 'QUIET']));
    }
}
