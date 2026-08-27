<?php

use App\Models\GameSeat;
use Illuminate\Support\Facades\Broadcast;

Broadcast::channel('games.{roomCode}', function ($user, $roomCode) {
    return true;
});

Broadcast::channel('games.{roomCode}.seat.{seatIndex}', function (GameSeat $user, string $roomCode, string $seatIndex) {
    return $user->game?->room_code === $roomCode
        && $user->seat_index === (int) $seatIndex;
});

Broadcast::channel('games.{roomCode}.voice', function (GameSeat $user, string $roomCode) {
    if ($user->game?->room_code !== $roomCode) {
        return false;
    }

    return [
        'seat_index' => $user->seat_index,
        'display_name' => $user->display_name,
        'logo' => $user->logo,
    ];
});

Broadcast::channel('games.{roomCode}.presence', function (GameSeat $user, string $roomCode) {
    if ($user->game?->room_code !== $roomCode) {
        return false;
    }

    return [
        'seat_index' => $user->seat_index,
        'display_name' => $user->display_name,
        'logo' => $user->logo,
    ];
});
