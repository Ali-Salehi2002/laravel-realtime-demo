<?php

use App\Http\Controllers\GameActionController;
use App\Http\Controllers\GameRoomController;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

// routes/web.php — add a create form + wire flash into Inertia shared props
Route::get('/', fn () => Inertia::render('Home'));

Route::post('/rooms', [GameRoomController::class, 'create'])->name('rooms.create');
Route::get('/rooms/{roomCode}', [GameRoomController::class, 'lobby'])->name('rooms.lobby');
Route::post('/rooms/{roomCode}/join', [GameRoomController::class, 'join'])->name('rooms.join');
Route::post('/rooms/{roomCode}/start', [GameRoomController::class, 'start'])->name('rooms.start');
Route::post('/rooms/{roomCode}/actions', [GameActionController::class, 'handle'])->name('rooms.actions');
