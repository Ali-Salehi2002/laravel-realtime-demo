<?php

namespace Tests\Feature;

use App\Events\SeatClaimed;
use App\Models\Game;
use App\Services\Game\GameSetupService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class SeatIdentityTest extends TestCase
{
    use RefreshDatabase;

    public function test_claimed_seat_identity_survives_a_started_game_redirect(): void
    {
        Event::fake([SeatClaimed::class]);

        $game = app(GameSetupService::class)->createRoom();
        $lobbyUrl = route('rooms.lobby', ['roomCode' => $game->room_code]);

        $joinResponse = $this->from($lobbyUrl)->post(route('rooms.join', ['roomCode' => $game->room_code]), [
            'display_name' => 'Alice',
            'logo' => 'octopus',
        ]);

        $joinResponse
            ->assertRedirect($lobbyUrl)
            ->assertSessionHas("seat_identity:{$game->room_code}", fn (array $identity) => $identity['seat_index'] === 0 && is_string($identity['token']) && $identity['token'] !== ''
            );

        $this->get($lobbyUrl)
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Lobby')
                ->where('seatIdentity.seat_index', 0)
                ->where('seatIdentity.token', fn ($token) => is_string($token) && $token !== '')
            );

        $game->update(['status' => 'active']);

        $this->get($lobbyUrl)
            ->assertRedirect(route('rooms.play', ['roomCode' => $game->room_code]));

        $this->get(route('rooms.play', ['roomCode' => $game->room_code]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Board')
                ->where('seatIdentity.seat_index', 0)
                ->where('seatIdentity.token', fn ($token) => is_string($token) && $token !== '')
            );
    }

    public function test_an_unclaimed_visitor_does_not_receive_a_seat_identity(): void
    {
        $game = Game::create([
            'room_code' => 'WATCH',
            'status' => 'active',
            'player_count' => 2,
            'state' => [],
        ]);

        $this->get(route('rooms.play', ['roomCode' => $game->room_code]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Board')
                ->where('seatIdentity', null)
            );
    }
}
