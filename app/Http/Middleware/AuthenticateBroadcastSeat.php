<?php

namespace App\Http\Middleware;

use App\Models\GameSeat;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Symfony\Component\HttpFoundation\Response;

class AuthenticateBroadcastSeat
{
    public function handle(Request $request, Closure $next): Response
    {
        $roomCode = trim((string) $request->header('X-Room-Code'));
        $seatIndex = $request->header('X-Seat-Index');
        $token = (string) $request->header('X-Rejoin-Token');

        if ($roomCode === '' || $seatIndex === null || ! ctype_digit((string) $seatIndex) || $token === '') {
            abort(403, 'Valid room seat credentials are required.');
        }

        $seat = GameSeat::query()
            ->with('game')
            ->whereHas('game', fn ($query) => $query->where('room_code', $roomCode))
            ->where('seat_index', (int) $seatIndex)
            ->first();

        if (! $seat || ! $seat->rejoin_token_hash || ! Hash::check($token, $seat->rejoin_token_hash)) {
            abort(403, 'Valid room seat credentials are required.');
        }

        $request->setUserResolver(static fn () => $seat);
        Auth::setUser($seat);

        return $next($request);
    }
}
