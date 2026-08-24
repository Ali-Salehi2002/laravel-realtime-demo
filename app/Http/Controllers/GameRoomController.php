<?php

namespace App\Http\Controllers;

use App\Events\GameStateUpdated;
use App\Events\SeatClaimed;
use App\Events\SeatHandUpdated;
use App\Models\Game;
use App\Models\Lord;
use App\Services\Game\GameSetupService;
use App\Support\Game\PublicGameEventSerializer;
use App\Support\Game\PublicHandState;
use App\Support\Game\PublicStateSerializer;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

class GameRoomController extends Controller
{
    public function __construct(private GameSetupService $setup) {}

    public function create(Request $request)
    {
        $data = $request->validate([
            'disable_seven_lords_trigger' => ['sometimes', 'boolean'],
            'enable_pearl_donations' => ['sometimes', 'boolean'],
        ]);
        $game = $this->setup->createRoom([
            'disable_seven_lords_trigger' => (bool) ($data['disable_seven_lords_trigger'] ?? false),
            'enable_pearl_donations' => (bool) ($data['enable_pearl_donations'] ?? false),
        ]);

        return redirect()->route('rooms.lobby', ['roomCode' => $game->room_code]);
    }

    public function lobby(Request $request, string $roomCode)
    {
        $game = Game::where('room_code', $roomCode)->firstOrFail();

        if ($game->hasStarted()) {
            return redirect()->route('rooms.play', ['roomCode' => $game->room_code]);
        }

        return Inertia::render('Lobby', [
            'roomCode' => $game->room_code,
            'status' => $game->status,
            'seatIdentity' => $request->session()->get("seat_identity:{$roomCode}"),
            'seats' => $game->seats()->orderBy('seat_index')->get(['seat_index', 'display_name', 'logo'])
                ->map(fn ($s) => [
                    'seat_index' => $s->seat_index,
                    'display_name' => $s->display_name,
                    'logo' => $s->logo,
                    'claimed' => $s->display_name !== null,
                ]),
        ]);
    }

    public function testingLobby(Request $request, string $roomCode)
    {
        abort_unless($this->testingToolsEnabled(), 404);

        $game = Game::where('room_code', $roomCode)->firstOrFail();

        if ($game->hasStarted()) {
            return redirect()->route('rooms.play', ['roomCode' => $game->room_code]);
        }

        return Inertia::render('TestingLobby', [
            'roomCode' => $game->room_code,
            'status' => $game->status,
            'seatIdentity' => $request->session()->get("seat_identity:{$roomCode}"),
            'testStartUrl' => route('rooms.testing.start', ['roomCode' => $game->room_code]),
            'lords' => Lord::query()
                ->orderBy('guild')
                ->orderBy('name_fa')
                ->get(['slug', 'name_fa', 'image_path', 'guild']),
            'seats' => $game->seats()->orderBy('seat_index')->get(['seat_index', 'display_name', 'logo'])
                ->map(fn ($s) => [
                    'seat_index' => $s->seat_index,
                    'display_name' => $s->display_name,
                    'logo' => $s->logo,
                    'claimed' => $s->display_name !== null,
                ]),
        ]);
    }

    public function join(Request $request, string $roomCode)
    {
        $data = $request->validate([
            'display_name' => ['required', 'string', 'max:40'],
            'logo' => ['required', 'string', Rule::in(GameSetupService::PLAYER_LOGOS)],
        ]);

        $sessionKey = "claimed_seat:{$roomCode}";
        if ($request->session()->has($sessionKey)) {
            throw ValidationException::withMessages([
                'display_name' => ['شما قبلاً یکی از صندلی‌های این اتاق را گرفته‌اید.'],
            ]);
        }

        $game = Game::where('room_code', $roomCode)->firstOrFail();

        try {
            $result = $this->setup->claimSeat($game, $data['display_name'], $data['logo']);
        } catch (\RuntimeException $e) {
            throw ValidationException::withMessages(['display_name' => [$e->getMessage()]]);
        }

        $request->session()->put([
            $sessionKey => $result['seat_index'],
            "seat_identity:{$roomCode}" => $result,
        ]);
        event(new SeatClaimed($roomCode, $result['seat_index'], $data['display_name'], $data['logo']));

        return back()->with('rejoin_token', $result['token'])->with('claimed_seat_index', $result['seat_index']);
    }

    public function start(Request $request, string $roomCode)
    {
        return $this->startRoom($request, $roomCode, false);
    }

    public function startTest(Request $request, string $roomCode)
    {
        abort_unless($this->testingToolsEnabled(), 404);

        return $this->startRoom($request, $roomCode, true);
    }

    private function startRoom(Request $request, string $roomCode, bool $testing)
    {
        $rules = [
            'confirmed' => ['accepted'],
            'seat_index' => ['required', 'integer', 'min:0', 'max:4'],
            'rejoin_token' => ['required', 'string'],
            'test_lord_slugs' => $testing
                ? ['sometimes', 'array', 'min:1']
                : ['prohibited'],
        ];
        if ($testing) {
            $rules['test_lord_slugs.*'] = ['required', 'string', 'distinct', Rule::exists('lords', 'slug')];
        }

        $data = $request->validate($rules);
        $game = Game::where('room_code', $roomCode)->firstOrFail();
        $seat = $game->seats()->where('seat_index', $data['seat_index'])->first();

        if (! $seat?->rejoin_token_hash || ! Hash::check($data['rejoin_token'], $seat->rejoin_token_hash)) {
            throw ValidationException::withMessages([
                'start' => ['Only a player in this room can start the game.'],
            ]);
        }

        try {
            $this->setup->startGame($game, $data['test_lord_slugs'] ?? null);
        } catch (\RuntimeException $e) {
            throw ValidationException::withMessages(['start' => [$e->getMessage()]]);
        }

        $freshGame = $game->fresh();
        event(new GameStateUpdated($roomCode, $freshGame->state, 0, ['type' => 'game_started'], $freshGame->status));

        return redirect()->route('rooms.play', ['roomCode' => $roomCode]);
    }

    private function testingToolsEnabled(): bool
    {
        return app()->environment(['local', 'testing']);
    }

    public function restart(Request $request, string $roomCode)
    {
        $data = $request->validate([
            'seat_index' => ['required', 'integer', 'min:0', 'max:4'],
            'rejoin_token' => ['required', 'string'],
        ]);
        $game = Game::where('room_code', $roomCode)->firstOrFail();
        $seat = $game->seats()->where('seat_index', $data['seat_index'])->first();

        if (! $seat?->rejoin_token_hash || ! Hash::check($data['rejoin_token'], $seat->rejoin_token_hash)) {
            throw ValidationException::withMessages([
                'restart' => ['Only a player in this room can restart the game.'],
            ]);
        }

        try {
            $restarted = $this->setup->restartGame($game);
        } catch (\RuntimeException $e) {
            throw ValidationException::withMessages(['restart' => [$e->getMessage()]]);
        }

        if ($restarted) {
            $freshGame = $game->fresh();
            $event = ['type' => 'game_restarted', 'payload' => ['seat_index' => $seat->seat_index]];
            event(new GameStateUpdated($roomCode, $freshGame->state, 0, $event, $freshGame->status));

            foreach ($freshGame->seats()->get() as $freshSeat) {
                event(new SeatHandUpdated($roomCode, $freshSeat->seat_index, []));
            }
        }

        return redirect()->route('rooms.play', ['roomCode' => $roomCode]);
    }

    public function play(Request $request, string $roomCode)
    {
        $game = Game::where('room_code', $roomCode)->firstOrFail();

        if (! $game->hasStarted()) {
            return redirect()->route('rooms.lobby', ['roomCode' => $game->room_code]);
        }

        return Inertia::render('Board', [
            'roomCode' => $roomCode,
            'seatNames' => $game->seats()->orderBy('seat_index')->pluck('display_name', 'seat_index'),
            'seatIdentity' => $request->session()->get("seat_identity:{$roomCode}"),
        ]);
    }

    public function state(string $roomCode)
    {
        $game = Game::where('room_code', $roomCode)->firstOrFail();
        $latestEvent = $game->events()->orderByDesc('seq')->first();
        $publicLastEvent = $latestEvent
            ? PublicGameEventSerializer::serialize([
                'type' => $latestEvent->type,
                'payload' => $latestEvent->payload,
            ], $latestEvent->seq)
            : null;

        return response()->json([
            'status' => $game->status,
            'event_seq' => $game->event_seq,
            'last_event' => $publicLastEvent,
            'state' => PublicStateSerializer::forBroadcast(PublicHandState::forGame($game)),
        ]);
    }

    public function events(string $roomCode)
    {
        $game = Game::where('room_code', $roomCode)->firstOrFail();
        $events = $game->events()
            ->orderByDesc('seq')
            ->limit(50)
            ->get()
            ->reverse()
            ->values()
            ->map(fn ($event) => PublicGameEventSerializer::serialize([
                'type' => $event->type,
                'payload' => $event->payload,
            ], $event->seq));

        return response()->json(['events' => $events]);
    }

    public function hand(Request $request, string $roomCode)
    {
        $data = $request->validate([
            'seat_index' => ['required', 'integer'],
            'rejoin_token' => ['required', 'string'],
        ]);

        $game = Game::where('room_code', $roomCode)->firstOrFail();
        $seat = $game->seats()->where('seat_index', $data['seat_index'])->firstOrFail();

        if (! $seat->rejoin_token_hash || ! Hash::check($data['rejoin_token'], $seat->rejoin_token_hash)) {
            abort(403, 'Invalid seat token.');
        }

        return response()->json(['hand' => $seat->private_state['hand'] ?? []]);
    }
}
