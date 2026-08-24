<?php

use App\Http\Controllers\GameActionController;
use App\Http\Controllers\GameRoomController;
use App\Http\Controllers\RoomCommunicationController;
use App\Models\AllyDefinition;
use App\Models\LocationTile;
use App\Models\Lord;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

// routes/web.php — add a create form + wire flash into Inertia shared props
Route::get('/', fn () => Inertia::render('Home'));

Route::post('/rooms', [GameRoomController::class, 'create'])->name('rooms.create');
Route::get('/rooms/{roomCode}', [GameRoomController::class, 'lobby'])->name('rooms.lobby');
Route::post('/rooms/{roomCode}/join', [GameRoomController::class, 'join'])->name('rooms.join');
Route::post('/rooms/{roomCode}/start', [GameRoomController::class, 'start'])->name('rooms.start');
if (app()->environment(['local', 'testing'])) {
    Route::get('/_testing/rooms/{roomCode}', [GameRoomController::class, 'testingLobby'])
        ->name('rooms.testing');
    Route::post('/_testing/rooms/{roomCode}/start', [GameRoomController::class, 'startTest'])
        ->name('rooms.testing.start');
}
Route::post('/rooms/{roomCode}/restart', [GameRoomController::class, 'restart'])->name('rooms.restart');
Route::post('/rooms/{roomCode}/actions', [GameActionController::class, 'handle'])->name('rooms.actions');
Route::get('/rooms/{roomCode}/play', [GameRoomController::class, 'play'])->name('rooms.play');
Route::get('/rooms/{roomCode}/state', [GameRoomController::class, 'state'])->name('rooms.state');
Route::get('/rooms/{roomCode}/events', [GameRoomController::class, 'events'])
    ->middleware('throttle:60,1')
    ->name('rooms.events.index');
Route::post('/rooms/{roomCode}/hand', [GameRoomController::class, 'hand'])->name('rooms.hand');
Route::get('/rooms/{roomCode}/chat', [RoomCommunicationController::class, 'history'])
    ->middleware('throttle:60,1')
    ->name('rooms.chat.index');
Route::post('/rooms/{roomCode}/chat', [RoomCommunicationController::class, 'sendMessage'])
    ->middleware('throttle:20,1')
    ->name('rooms.chat.store');
Route::post('/rooms/{roomCode}/voice/signal', [RoomCommunicationController::class, 'signal'])
    ->middleware('throttle:voice-signals')
    ->name('rooms.voice.signal');
Route::post('/rooms/{roomCode}/voice/config', [RoomCommunicationController::class, 'iceConfig'])
    ->middleware('throttle:30,1')
    ->name('rooms.voice.config');
Route::get('/lord-definitions', fn () => response()->json(Lord::all()->keyBy('slug')))->name('lords.index');
Route::get('/ally-definitions', fn () => response()->json(AllyDefinition::all()->keyBy('slug')))->name('allies.index');
Route::get('/locations', fn () => response()->json(LocationTile::all()->keyBy('slug')))->name('locations.index');
