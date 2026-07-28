<?php

use Illuminate\Support\Facades\Broadcast;

Broadcast::channel('games.{roomCode}', function ($user, $roomCode) {
    return true; // public board state — every connected client may listen
});

Broadcast::channel('games.{roomCode}.seat.{seatIndex}', function ($user, $roomCode, $seatIndex) {
    return false; // TODO: replace with rejoin-token check once seat auth is wired up
});
