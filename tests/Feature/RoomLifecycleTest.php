<?php

namespace Tests\Feature;

use App\Events\GameStateUpdated;
use App\Events\SeatHandUpdated;
use App\Models\Game;
use App\Models\Lord;
use App\Services\Game\GameSetupService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Hash;
use Inertia\Testing\AssertableInertia as Assert;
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
        $this->assertFalse($game->state['settings']['enable_pearl_donations']);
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

    public function test_the_public_lobby_does_not_receive_testing_tools_or_lord_catalog(): void
    {
        $game = app(GameSetupService::class)->createRoom();

        $this->get(route('rooms.lobby', ['roomCode' => $game->room_code]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Lobby')
                ->missing('lords')
                ->missing('testStartUrl')
            );
    }

    public function test_the_secret_testing_lobby_receives_the_lord_catalog(): void
    {
        $game = app(GameSetupService::class)->createRoom();

        $this->get(route('rooms.testing', ['roomCode' => $game->room_code]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('TestingLobby')
                ->has('lords', Lord::query()->count())
                ->has('lords.0.slug')
                ->has('lords.0.name_fa')
                ->has('lords.0.image_path')
                ->has('lords.0.guild')
                ->where('testStartUrl', route('rooms.testing.start', ['roomCode' => $game->room_code]))
            );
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
        $turnOrder = $game->state['turn_order'];
        $sortedTurnOrder = $turnOrder;
        sort($sortedTurnOrder);
        $this->assertSame([0, 1], $sortedTurnOrder);
        $this->assertSame($turnOrder[0], $game->state['turn']['active_seat']);
        $this->assertTrue($game->state['settings']['disable_seven_lords_trigger']);
        Event::assertDispatched(GameStateUpdated::class);
    }

    public function test_a_joined_player_can_start_a_test_game_with_an_exact_lord_pool(): void
    {
        Event::fake([GameStateUpdated::class]);

        $setup = app(GameSetupService::class);
        $game = $setup->createRoom();
        $alice = $setup->claimSeat($game, 'Alice', 'octopus');
        $setup->claimSeat($game, 'Bob', 'crab');
        $selectedLords = Lord::query()->orderBy('slug')->limit(1)->pluck('slug')->all();

        $this->post(route('rooms.testing.start', ['roomCode' => $game->room_code]), [
            'confirmed' => true,
            'seat_index' => $alice['seat_index'],
            'rejoin_token' => $alice['token'],
            'test_lord_slugs' => $selectedLords,
        ])->assertRedirect(route('rooms.play', ['roomCode' => $game->room_code]));

        $state = $game->fresh()->state;
        $actualLordPool = [...$state['board']['court'], ...$state['board']['lord_deck']];
        $savedLordPool = $state['settings']['test_lord_slugs'];
        sort($actualLordPool);
        sort($savedLordPool);
        sort($selectedLords);

        $this->assertSame($selectedLords, $actualLordPool);
        $this->assertCount(1, $state['board']['court']);
        $this->assertCount(0, $state['board']['lord_deck']);
        $this->assertSame($selectedLords, $savedLordPool);
    }

    public function test_the_public_start_endpoint_rejects_test_lord_overrides(): void
    {
        $setup = app(GameSetupService::class);
        $game = $setup->createRoom();
        $alice = $setup->claimSeat($game, 'Alice', 'octopus');
        $setup->claimSeat($game, 'Bob', 'crab');

        $this->post(route('rooms.start', ['roomCode' => $game->room_code]), [
            'confirmed' => true,
            'seat_index' => $alice['seat_index'],
            'rejoin_token' => $alice['token'],
            'test_lord_slugs' => Lord::query()->limit(1)->pluck('slug')->all(),
        ])->assertSessionHasErrors('test_lord_slugs');

        $this->assertSame('lobby', $game->fresh()->status);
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

    public function test_a_finished_game_restarts_in_the_same_room_with_the_same_players(): void
    {
        Event::fake([GameStateUpdated::class, SeatHandUpdated::class]);

        $setup = app(GameSetupService::class);
        $game = $setup->createRoom(['disable_seven_lords_trigger' => true]);
        $alice = $setup->claimSeat($game, 'Alice', 'octopus');
        $bob = $setup->claimSeat($game, 'Bob', 'crab');
        $setup->startGame($game);

        $finishedState = $game->fresh()->state;
        $finishedState['final_scores'] = ['0' => ['total' => 10], '1' => ['total' => 8]];
        $finishedState['winner_seat'] = 0;
        $game->update([
            'status' => 'finished',
            'event_seq' => 3,
            'state' => $finishedState,
            'undo_snapshot' => ['legacy' => true],
        ]);
        $game->events()->create(['seq' => 3, 'type' => 'game_finished', 'payload' => []]);
        $game->undoSnapshots()->create([
            'state' => $finishedState,
            'status' => 'active',
            'event_seq' => 2,
            'seats' => [],
        ]);
        $game->seats()->where('seat_index', 0)->update([
            'private_state' => ['hand' => [['id' => 'old-card', 'type' => 'ally']]],
        ]);

        $roomCode = $game->room_code;

        $this->post(route('rooms.restart', ['roomCode' => $roomCode]), [
            'seat_index' => $alice['seat_index'],
            'rejoin_token' => $alice['token'],
        ])->assertRedirect(route('rooms.play', ['roomCode' => $roomCode]));

        $game->refresh();

        $this->assertSame($roomCode, $game->room_code);
        $this->assertSame('active', $game->status);
        $this->assertSame(0, $game->event_seq);
        $this->assertNull($game->undo_snapshot);
        $this->assertTrue($game->state['settings']['disable_seven_lords_trigger']);
        $this->assertArrayNotHasKey('final_scores', $game->state);
        $this->assertSame(['Alice', 'Bob'], $game->seats()->orderBy('seat_index')->pluck('display_name')->all());
        $this->assertTrue(Hash::check($alice['token'], $game->seats()->where('seat_index', 0)->value('rejoin_token_hash')));
        $this->assertTrue(Hash::check($bob['token'], $game->seats()->where('seat_index', 1)->value('rejoin_token_hash')));
        $this->assertSame(['hand' => []], $game->seats()->where('seat_index', 0)->value('private_state'));
        $this->assertSame(['hand' => []], $game->seats()->where('seat_index', 1)->value('private_state'));
        $this->assertCount(0, $game->events);
        $this->assertCount(0, $game->undoSnapshots);
        Event::assertDispatchedTimes(GameStateUpdated::class, 1);
        Event::assertDispatchedTimes(SeatHandUpdated::class, 2);

        // A nearly simultaneous click from another player must not reset the new game again.
        $restartedState = $game->state;
        $this->post(route('rooms.restart', ['roomCode' => $roomCode]), [
            'seat_index' => $bob['seat_index'],
            'rejoin_token' => $bob['token'],
        ])->assertRedirect(route('rooms.play', ['roomCode' => $roomCode]));

        $this->assertSame($restartedState, $game->fresh()->state);
        Event::assertDispatchedTimes(GameStateUpdated::class, 1);
    }

    public function test_restart_requires_a_valid_player_from_the_finished_room(): void
    {
        $setup = app(GameSetupService::class);
        $game = $setup->createRoom();
        $setup->claimSeat($game, 'Alice', 'octopus');
        $setup->claimSeat($game, 'Bob', 'crab');
        $setup->startGame($game);
        $game->update(['status' => 'finished']);

        $this->post(route('rooms.restart', ['roomCode' => $game->room_code]), [
            'seat_index' => 0,
            'rejoin_token' => 'not-a-valid-token',
        ])->assertSessionHasErrors('restart');

        $this->assertSame('finished', $game->fresh()->status);
    }
}
