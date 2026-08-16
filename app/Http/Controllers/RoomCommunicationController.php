<?php

namespace App\Http\Controllers;

use App\Events\ChatMessageSent;
use App\Events\VoiceSignalSent;
use App\Models\Game;
use App\Models\GameSeat;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class RoomCommunicationController extends Controller
{
    private const HISTORY_LIMIT = 75;

    public function history(string $roomCode): JsonResponse
    {
        $game = Game::where('room_code', $roomCode)->firstOrFail();

        $messages = $game->chatMessages()
            ->latest('id')
            ->limit(self::HISTORY_LIMIT)
            ->get()
            ->reverse()
            ->values()
            ->map(fn ($message) => $message->toPublicArray());

        return response()->json(['messages' => $messages]);
    }

    public function sendMessage(Request $request, string $roomCode): JsonResponse
    {
        $data = $request->validate([
            'seat_index' => ['required', 'integer', 'min:0'],
            'rejoin_token' => ['required', 'string'],
            'message' => ['required', 'string', 'max:500'],
        ]);

        $game = Game::where('room_code', $roomCode)->firstOrFail();
        $seat = $this->authenticateSeat($game, $data['seat_index'], $data['rejoin_token']);
        $body = trim($data['message']);

        if ($body === '') {
            throw ValidationException::withMessages([
                'message' => ['The message field must not be blank.'],
            ]);
        }

        $message = $game->chatMessages()->create([
            'seat_index' => $seat->seat_index,
            'display_name' => $seat->display_name,
            'logo' => $seat->logo,
            'message' => $body,
        ]);

        event(new ChatMessageSent($game->room_code, $message));

        return response()->json(['message' => $message->toPublicArray()], 201);
    }

    public function signal(Request $request, string $roomCode): JsonResponse
    {
        $data = $request->validate([
            'seat_index' => ['required', 'integer', 'min:0'],
            'rejoin_token' => ['required', 'string'],
            'target_seat_index' => ['required', 'integer', 'min:0'],
            'type' => ['required', 'string', Rule::in(['offer', 'answer', 'ice'])],
            'payload' => ['required', 'array'],
        ]);

        $game = Game::where('room_code', $roomCode)->firstOrFail();
        $sender = $this->authenticateSeat($game, $data['seat_index'], $data['rejoin_token']);

        if ($data['target_seat_index'] === $sender->seat_index) {
            throw ValidationException::withMessages([
                'target_seat_index' => ['The target seat must be another player.'],
            ]);
        }

        $targetExists = $game->seats()
            ->where('seat_index', $data['target_seat_index'])
            ->whereNotNull('rejoin_token_hash')
            ->exists();

        if (! $targetExists) {
            throw ValidationException::withMessages([
                'target_seat_index' => ['The selected target seat is invalid for this room.'],
            ]);
        }

        event(new VoiceSignalSent(
            $game->room_code,
            $data['target_seat_index'],
            $sender->seat_index,
            $data['type'],
            $data['payload'],
        ));

        return response()->json(['status' => 'accepted'], 202);
    }

    public function iceConfig(Request $request, string $roomCode): JsonResponse
    {
        $data = $request->validate([
            'seat_index' => ['required', 'integer', 'min:0'],
            'rejoin_token' => ['required', 'string'],
        ]);

        $game = Game::where('room_code', $roomCode)->firstOrFail();
        $this->authenticateSeat($game, $data['seat_index'], $data['rejoin_token']);

        return response()
            ->json(['iceServers' => $this->configuredIceServers()])
            ->header('Cache-Control', 'private, no-store');
    }

    private function configuredIceServers(): array
    {
        $configured = config('services.webrtc.ice_servers');
        if (is_string($configured)) {
            $configured = json_decode($configured, true);
        }
        if (is_array($configured) && isset($configured['iceServers'])) {
            $configured = $configured['iceServers'];
        }
        if (! is_array($configured)) {
            return [];
        }

        $servers = [];
        foreach ($configured as $server) {
            if (! is_array($server)) {
                continue;
            }

            $urls = is_array($server['urls'] ?? null)
                ? $server['urls']
                : [$server['urls'] ?? null];
            $urls = array_values(array_filter(
                $urls,
                fn ($url): bool => is_string($url)
                    && preg_match('/^(?:stun|stuns|turn|turns):/i', $url) === 1,
            ));

            $hasCredentials = is_string($server['username'] ?? null)
                && $server['username'] !== ''
                && is_string($server['credential'] ?? null)
                && $server['credential'] !== '';
            if (! $hasCredentials) {
                $urls = array_values(array_filter(
                    $urls,
                    fn (string $url): bool => preg_match('/^turns?:/i', $url) !== 1,
                ));
            }
            if ($urls === []) {
                continue;
            }

            $clean = ['urls' => count($urls) === 1 ? $urls[0] : $urls];
            if ($hasCredentials) {
                $clean['username'] = $server['username'];
                $clean['credential'] = $server['credential'];
            }
            $servers[] = $clean;
        }

        return $servers;
    }

    private function authenticateSeat(Game $game, int $seatIndex, string $token): GameSeat
    {
        $seat = $game->seats()->where('seat_index', $seatIndex)->first();

        if (! $seat || ! $seat->rejoin_token_hash || ! Hash::check($token, $seat->rejoin_token_hash)) {
            abort(403, 'Invalid seat token.');
        }

        return $seat;
    }
}
