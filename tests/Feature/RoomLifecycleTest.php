<?php

namespace Tests\Feature;

use App\Events\GameStateUpdated;
use App\Models\Game;
use App\Services\Game\GameSetupService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use RuntimeException;
use Tests\TestCase;

class RoomLifecycleTest extends TestCase
{
    use RefreshDatabase;

    public function test_room_creation_always_opens_five_seats_without_a_player_count_choice(): void
    {
        $this->post(route('rooms.create'), [
            'disable_seven_lords_trigger' => true,
        ])->assertRedirect();

        $game = Game::query()->sole();

        $this->assertSame(GameSetupService::MAX_PLAYERS, $game->player_count);
        $this->assertSame(GameSetupService::MAX_PLAYERS, $game->seats()->count());
        $this->assertTrue($game->state['settings']['disable_seven_lords_trigger']);
    }

    public function test_a_game_cannot_start_until_two_players_have_joined(): void
    {
        $setup = app(GameSetupService::class);
        $game = $setup->createRoom();
        $player = $setup->claimSeat($game, 'Alice', 'octopus');

        $this->post(route('rooms.start', ['roomCode' => $game->room_code]), [
            'confirmed' => true,
            'seat_index' => $player['seat_index'],
            'rejoin_token' => $player['token'],
        ])->assertSessionHasErrors('start');

        $this->assertSame('lobby', $game->fresh()->status);
        $this->assertSame(GameSetupService::MAX_PLAYERS, $game->seats()->count());
    }

    public function test_any_joined_player_can_confirm_start_and_unused_seats_are_removed(): void
    {
        Event::fake([GameStateUpdated::class]);

        $setup = app(GameSetupService::class);
        $game = $setup->createRoom(['disable_seven_lords_trigger' => true]);
        $alice = $setup->claimSeat($game, 'Alice', 'octopus');
        $setup->claimSeat($game, 'Bob', 'crab');

        $this->post(route('rooms.start', ['roomCode' => $game->room_code]), [
            'confirmed' => true,
            'seat_index' => $alice['seat_index'],
            'rejoin_token' => $alice['token'],
        ])->assertRedirect(route('rooms.play', ['roomCode' => $game->room_code]));

        $game->refresh();

        $this->assertSame('active', $game->status);
        $this->assertSame(2, $game->player_count);
        $this->assertSame(2, $game->seats()->count());
        $this->assertCount(2, $game->state['seats_public']);
        $this->assertContains($game->state['turn']['active_seat'], [0, 1]);
        $this->assertTrue($game->state['settings']['disable_seven_lords_trigger']);
        Event::assertDispatched(GameStateUpdated::class);
    }

    public function test_only_five_players_can_claim_a_room(): void
    {
        $setup = app(GameSetupService::class);
        $game = $setup->createRoom();
        $logos = ['octopus', 'crab', 'jellyfish', 'seahorse', 'nautilus'];

        foreach ($logos as $index => $logo) {
            $setup->claimSeat($game, 'Player '.($index + 1), $logo);
        }

        $this->assertSame(GameSetupService::MAX_PLAYERS, $game->seats()->whereNotNull('rejoin_token_hash')->count());

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('This room is full.');
        $setup->claimSeat($game, 'Player 6', 'crab');
    }

    public function test_nautilus_logo_can_be_selected_and_is_kept_in_the_public_game_state(): void
    {
        $setup = app(GameSetupService::class);
        $game = $setup->createRoom();

        $this->post(route('rooms.join', ['roomCode' => $game->room_code]), [
            'display_name' => 'Alice',
            'logo' => 'nautilus',
        ])->assertSessionHasNoErrors();

        $this->assertSame('nautilus', $game->seats()->where('seat_index', 0)->value('logo'));

        $setup->claimSeat($game, 'Bob', 'crab');
        $setup->startGame($game);

        $alice = collect($game->fresh()->state['seats_public'])->firstWhere('seat_index', 0);
        $this->assertSame('nautilus', $alice['logo']);
    }

    public function test_start_requires_an_explicit_confirmation_from_a_joined_player(): void
    {
        $setup = app(GameSetupService::class);
        $game = $setup->createRoom();
        $setup->claimSeat($game, 'Alice', 'octopus');
        $setup->claimSeat($game, 'Bob', 'crab');

        $this->post(route('rooms.start', ['roomCode' => $game->room_code]), [
            'confirmed' => false,
            'seat_index' => 0,
            'rejoin_token' => 'not-a-valid-token',
        ])->assertSessionHasErrors('confirmed');

        $this->assertSame('lobby', $game->fresh()->status);
    }
}
