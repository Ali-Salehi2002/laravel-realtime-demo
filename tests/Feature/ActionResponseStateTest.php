<?php

namespace Tests\Feature;

use App\Services\Game\GameSetupService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ActionResponseStateTest extends TestCase
{
    use RefreshDatabase;

    public function test_request_support_returns_immediately_usable_public_council_counts(): void
    {
        $setup = app(GameSetupService::class);
        $game = $setup->createRoom();
        $alice = $setup->claimSeat($game, 'Alice', 'octopus');
        $setup->claimSeat($game, 'Bob', 'crab');
        $setup->startGame($game);

        $game->refresh();
        $state = $game->state;
        $state['turn']['active_seat'] = $alice['seat_index'];
        $state['turn']['phase'] = 'plot_at_court';
        $state['board']['council']['crab'] = [
            ['type' => 'ally', 'race' => 'crab', 'value' => 2],
            ['type' => 'ally', 'race' => 'crab', 'value' => 4],
        ];
        $game->update(['state' => $state]);

        $response = $this->postJson(route('rooms.actions', ['roomCode' => $game->room_code]), [
            'seat_index' => $alice['seat_index'],
            'rejoin_token' => $alice['token'],
            'action' => 'request_support',
            'input' => ['race' => 'crab'],
        ]);

        $response
            ->assertOk()
            ->assertJsonPath('state.board.council.crab', 0)
            ->assertJsonPath('last_event.type', 'support_requested')
            ->assertJsonPath('last_event.actor_seat', $alice['seat_index'])
            ->assertJsonPath('last_event.details.count', 2)
            ->assertJsonPath('status', 'active');

        $this->assertArrayNotHasKey('lord_deck', $response->json('state.board'));

        $this->getJson(route('rooms.state', ['roomCode' => $game->room_code]))
            ->assertOk()
            ->assertJsonPath('event_seq', 1)
            ->assertJsonPath('last_event.type', 'support_requested')
            ->assertJsonPath('last_event.actor_seat', $alice['seat_index'])
            ->assertJsonPath('state.board.council.crab', 0);
    }
}
