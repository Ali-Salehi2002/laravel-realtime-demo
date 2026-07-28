<?php

namespace App\Http\Controllers;

use App\Models\Game;
use App\Services\Game\GameSetupService;
use Illuminate\Http\Request;
use Inertia\Inertia;

class GameRoomController extends Controller
{
    public function __construct(private GameSetupService $setup) {}

    public function create(Request $request)
    {
        $data = $request->validate(['player_count' => ['required', 'integer', 'min:2', 'max:4']]);
        $game = $this->setup->createRoom($data['player_count']);

        return redirect()->route('rooms.lobby', ['roomCode' => $game->room_code]);
    }

    public function lobby(string $roomCode)
    {
        $game = Game::where('room_code', $roomCode)->firstOrFail();

        return Inertia::render('Lobby', [
            'roomCode' => $game->room_code,
            'status' => $game->status,
            'playerCount' => $game->player_count,
            'seats' => $game->seats()->orderBy('seat_index')->get(['seat_index', 'display_name'])
                ->map(fn ($s) => ['seat_index' => $s->seat_index, 'display_name' => $s->display_name, 'claimed' => $s->display_name !== null]),
        ]);
    }

    public function join(Request $request, string $roomCode)
    {
        $data = $request->validate([
            'seat_index' => ['required', 'integer', 'min:0'],
            'display_name' => ['required', 'string', 'max:40'],
        ]);

        $game = Game::where('room_code', $roomCode)->firstOrFail();
        $token = $this->setup->claimSeat($game, $data['seat_index'], $data['display_name']);

        return back()->with('rejoin_token', $token); // frontend must save this to localStorage on receipt
    }

    public function start(string $roomCode)
    {
        $game = Game::where('room_code', $roomCode)->firstOrFail();
        $this->setup->startGame($game);

        return back();
    }
}