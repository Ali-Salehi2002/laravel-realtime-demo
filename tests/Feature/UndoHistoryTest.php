<?php

namespace Tests\Feature;

use App\Events\GameStateUpdated;
use App\Events\SeatHandUpdated;
use App\Services\Game\GameSetupService;
use App\Services\Game\UndoHistoryService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Tests\TestCase;

class UndoHistoryTest extends TestCase
{
    use RefreshDatabase;

    public function test_players_can_undo_every_recorded_move_one_after_another(): void
    {
        Event::fake([GameStateUpdated::class, SeatHandUpdated::class]);

        $setup = app(GameSetupService::class);
        $game = $setup->createRoom();
        $alice = $setup->claimSeat($game, 'Alice', 'octopus');
        $bob = $setup->claimSeat($game, 'Bob', 'crab');
        $setup->startGame($game);

        $game->refresh();
        $state = $game->state;
        $state['turn']['active_seat'] = $alice['seat_index'];
        array_unshift($state['board']['exploration_deck'], [
            'type' => 'ally',
            'race' => 'octopus',
            'value' => 1,
        ]);
        $game->update(['state' => $state]);

        $this->act($game->room_code, $alice, 'explore')
            ->assertOk()
            ->assertJsonPath('state.undo_steps_available', 1)
            ->assertJsonPath('state.pending.type', 'ally_buy_offer');

        $this->act($game->room_code, $bob, 'explore_pass')
            ->assertOk()
            ->assertJsonPath('state.undo_steps_available', 2)
            ->assertJsonPath('state.pending', null)
            ->assertJsonPath('state.board.exploration_track.0.status', 'unsold');

        // A game-ending move must also be reversible from the final scoreboard.
        $game->newQuery()->whereKey($game->getKey())->update(['status' => 'finished']);

        $this->approveUndo($game->room_code, $alice, $bob, 2)
            ->assertJsonPath('state.undo_steps_available', 1)
            ->assertJsonPath('state.pending.type', 'ally_buy_offer')
            ->assertJsonPath('state.board.exploration_track.0.status', 'revealed');
        $this->assertSame('active', $game->fresh()->status);

        $this->approveUndo($game->room_code, $alice, $bob, 1)
            ->assertJsonPath('state.undo_steps_available', 0)
            ->assertJsonPath('state.pending', null)
            ->assertJsonPath('state.turn.phase', 'plot_at_court')
            ->assertJsonCount(0, 'state.board.exploration_track');

        $game->refresh();
        $this->assertFalse(app(UndoHistoryService::class)->hasSnapshots($game));
        $this->assertDatabaseCount('game_undo_snapshots', 0);
    }

    public function test_a_legacy_single_snapshot_becomes_the_oldest_history_entry(): void
    {
        $setup = app(GameSetupService::class);
        $game = $setup->createRoom();
        $legacy = [
            'state' => ['marker' => 'before-first-move'],
            'status' => 'active',
            'event_seq' => 4,
            'seats' => $game->seats()->pluck('private_state', 'seat_index')->all(),
        ];
        $game->update([
            'status' => 'active',
            'event_seq' => 5,
            'state' => ['marker' => 'before-second-move'],
            'undo_snapshot' => $legacy,
        ]);

        $history = app(UndoHistoryService::class);
        $history->push($game);
        $game->save();

        $this->assertSame(2, $history->count($game));
        $this->assertNull($game->undo_snapshot);
        $this->assertSame('before-second-move', $history->pop($game)['state']['marker']);
        $this->assertSame('before-first-move', $history->pop($game)['state']['marker']);
        $this->assertSame(0, $history->count($game));
    }

    private function act(string $roomCode, array $identity, string $action, array $input = [])
    {
        return $this->postJson(route('rooms.actions', ['roomCode' => $roomCode]), [
            'seat_index' => $identity['seat_index'],
            'rejoin_token' => $identity['token'],
            'action' => $action,
            'input' => $input,
        ]);
    }

    private function approveUndo(string $roomCode, array $proposer, array $other, int $expectedSteps)
    {
        $this->act($roomCode, $proposer, 'propose_undo')
            ->assertOk()
            ->assertJsonPath('state.undo_request.steps_available', $expectedSteps);

        return $this->act($roomCode, $other, 'resolve_undo_vote', ['vote' => 'yes'])
            ->assertOk()
            ->assertJsonPath('state.undo_request', null);
    }
}
