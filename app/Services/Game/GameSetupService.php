<?php

namespace App\Services\Game;

use App\Models\Game;
use App\Models\Lord;
use App\Models\LocationTile;
use App\Support\Game\DeckFactory;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use RuntimeException;

class GameSetupService
{
    public function createRoom(int $playerCount, array $settings = []): Game
    {
        return DB::transaction(function () use ($playerCount, $settings) {
            $game = Game::create([
                'room_code' => $this->generateRoomCode(),
                'status' => 'lobby',
                'player_count' => $playerCount,
                'state' => ['settings' => $settings],
            ]);

            for ($i = 0; $i < $playerCount; $i++) {
                $game->seats()->create([
                    'seat_index' => $i,
                    'display_name' => null,
                    'logo' => null,
                    'rejoin_token_hash' => null,
                    'connection_status' => 'disconnected',
                    'private_state' => ['hand' => []],
                ]);
            }

            return $game;
        });
    }

    /** Assigns the first open seat server-side — the player never picks which one. Returns [seat_index, token]. */
    public function claimSeat(Game $game, string $displayName, string $logo): array
    {
        return DB::transaction(function () use ($game, $displayName, $logo) {
            $seat = $game->seats()->whereNull('rejoin_token_hash')->lockForUpdate()->orderBy('seat_index')->first();
            if (! $seat) {
                throw new RuntimeException('This room is full.');
            }

            $token = Str::random(40);
            $seat->update([
                'display_name' => $displayName,
                'logo' => $logo,
                'rejoin_token_hash' => Hash::make($token),
                'connection_status' => 'connected',
            ]);

            return ['seat_index' => $seat->seat_index, 'token' => $token];
        });
    }

    public function startGame(Game $game): void
    {
        if ($game->seats()->whereNull('rejoin_token_hash')->exists()) {
            throw new RuntimeException('All seats must be claimed before starting.');
        }

        $settings = $game->state['settings'] ?? []; // preserved from createRoom — startGame() overwrites state wholesale otherwise

        $lordSlugs = Lord::pluck('slug')->shuffle()->values();
        $locationSlugs = LocationTile::pluck('slug')->shuffle()->values();

        if ($lordSlugs->count() < 6 || $locationSlugs->isEmpty()) {
            throw new RuntimeException('Game reference data is missing. Run the database migrations before starting a room.');
        }

        $court = $lordSlugs->splice(0, 6)->values()->all();
        $availableLocations = [$locationSlugs->shift()];

        $seatsPublic = $game->seats()->orderBy('seat_index')->get()->map(fn ($seat) => [
            'seat_index' => $seat->seat_index,
            'logo' => $seat->logo,
            'pearls' => 1,
            'free_keys' => 0,
            'affiliated_allies' => [],
            'recruited_lords' => [],
            'controlled_locations' => [],
            'monster_tokens_held' => 0,
        ])->all();

        $game->update([
            'status' => 'active',
            'state' => [
                'settings' => $settings,
                'board' => [
                    'lord_deck' => $lordSlugs->values()->all(),
                    'court' => $court,
                    'exploration_deck' => DeckFactory::buildExplorationDeck(),
                    'exploration_discard' => [],
                    'exploration_track' => [],
                    'council' => array_fill_keys(['octopus', 'crab', 'seahorse', 'jellyfish', 'nautilus'], []),
                    'location_deck' => $locationSlugs->values()->all(),
                    'available_locations' => $availableLocations,
                    'threat_track_position' => 1,
                    'key_pool_remaining' => 10,
                    'monster_token_bag' => DeckFactory::buildMonsterTokenBag(),
                    'monster_tokens_drawn' => [],
                    'undo_request' => null,
                ],
                'turn' => [
                    'active_seat' => random_int(0, $game->player_count - 1),
                    'phase' => 'plot_at_court',
                    'purchases_this_turn' => [],
                    'current_price' => 1,
                    'activated_this_turn' => [],
                ],
                'armed_abilities' => [],
                'pending' => null,
                'seats_public' => $seatsPublic,
            ],
        ]);
    }

    private function generateRoomCode(): string
    {
        do {
            $code = strtoupper(Str::random(5));
        } while (Game::where('room_code', $code)->exists());

        return $code;
    }
}
