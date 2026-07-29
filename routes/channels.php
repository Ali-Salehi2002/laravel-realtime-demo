<?php

use App\Models\GameSeat;
use Illuminate\Support\Facades\Broadcast;
use Illuminate\Support\Facades\Hash;

Broadcast::channel('games.{roomCode}', function ($user, $roomCode) {
    return true;
});

Broadcast::channel('games.{roomCode}.seat.{seatIndex}', function ($user, $roomCode, $seatIndex) {
    $token = request()->header('X-Rejoin-Token');
    if (! $token) return false;

    $seat = GameSeat::whereHas('game', fn ($q) => $q->where('room_code', $roomCode))
        ->where('seat_index', $seatIndex)
        ->first();

    return $seat && $seat->rejoin_token_hash && Hash::check($token, $seat->rejoin_token_hash);
});