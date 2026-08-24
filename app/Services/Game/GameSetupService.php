<?php

namespace App\Services\Game;

use App\Models\Game;
use App\Models\LocationTile;
use App\Models\Lord;
use App\Support\Game\DeckFactory;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use RuntimeException;

class GameSetupService
{
    public const MIN_PLAYERS = 2;

    public const MAX_PLAYERS = 5;

    public const PLAYER_LOGOS = ['octopus', 'crab', 'jellyfish', 'seahorse', 'nautilus'];

    public function createRoom(array $settings = []): Game
    {
        $settings['enable_pearl_donations'] = (bool) ($settings['enable_pearl_donations'] ?? false);

        return DB::transaction(function () use ($settings) {
            $game = Game::create([
                'room_code' => $this->generateRoomCode(),
                'status' => 'lobby',
                'player_count' => self::MAX_PLAYERS,
                'state' => ['settings' => $settings],
            ]);

            for ($i = 0; $i < self::MAX_PLAYERS; $i++) {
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
            $lockedGame = Game::query()->lockForUpdate()->findOrFail($game->getKey());

            if ($lockedGame->hasStarted()) {
                throw new RuntimeException('This game has already started.');
            }

            $seat = $lockedGame->seats()->whereNull('rejoin_token_hash')->lockForUpdate()->orderBy('seat_index')->first();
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

    public function startGame(Game $game, ?array $testLordSlugs = null): void
    {
        DB::transaction(function () use ($game, $testLordSlugs) {
            $game = Game::query()->lockForUpdate()->findOrFail($game->getKey());

            if ($game->hasStarted()) {
                throw new RuntimeException('This game has already started.');
            }

            $claimedSeats = $game->seats()
                ->whereNotNull('rejoin_token_hash')
                ->lockForUpdate()
                ->orderBy('seat_index')
                ->get();
            $playerCount = $claimedSeats->count();

            if ($playerCount < self::MIN_PLAYERS) {
                throw new RuntimeException('At least two players are required to start.');
            }

            if ($playerCount > self::MAX_PLAYERS) {
                throw new RuntimeException('A room can have at most five players.');
            }

            if ($testLordSlugs !== null) {
                $selectedLordSlugs = collect($testLordSlugs)
                    ->filter(fn ($slug) => is_string($slug) && $slug !== '')
                    ->unique()
                    ->values();

                if ($selectedLordSlugs->count() !== count($testLordSlugs)) {
                    throw new RuntimeException('The test lord selection must contain distinct lord IDs.');
                }

                if ($selectedLordSlugs->isEmpty()) {
                    throw new RuntimeException('Select at least one lord for a test game.');
                }

                if (Lord::query()->whereIn('slug', $selectedLordSlugs)->count() !== $selectedLordSlugs->count()) {
                    throw new RuntimeException('The test lord selection contains an unknown lord.');
                }

                $state = $game->state;
                $state['settings'] ??= [];
                $state['settings']['test_lord_slugs'] = $selectedLordSlugs->all();
                $game->state = $state;
            }

            $game->seats()->whereNull('rejoin_token_hash')->delete();

            $this->initializeGame($game, $claimedSeats);
        });
    }

    /**
     * Reset a finished game in place so its room, seats, names, and rejoin tokens survive.
     * Returns false when another player has already restarted the game.
     */
    public function restartGame(Game $game): bool
    {
        return DB::transaction(function () use ($game) {
            $game = Game::query()->lockForUpdate()->findOrFail($game->getKey());

            // Multiple players can press restart at nearly the same time. Once the
            // first request wins the lock, every later request becomes a safe no-op.
            if ($game->status === 'active') {
                return false;
            }

            if ($game->status !== 'finished') {
                throw new RuntimeException('Only a finished game can be restarted.');
            }

            $claimedSeats = $game->seats()
                ->whereNotNull('rejoin_token_hash')
                ->lockForUpdate()
                ->orderBy('seat_index')
                ->get();

            if ($claimedSeats->count() < self::MIN_PLAYERS) {
                throw new RuntimeException('At least two players are required to restart.');
            }

            $game->events()->delete();
            $game->undoSnapshots()->delete();
            $this->initializeGame($game, $claimedSeats);

            return true;
        });
    }

    private function initializeGame(Game $game, Collection $claimedSeats): void
    {
        $playerCount = $claimedSeats->count();

        foreach ($claimedSeats as $seat) {
            $seat->update(['private_state' => ['hand' => []]]);
        }

        $settings = $game->state['settings'] ?? [];
        $testLordSlugs = $settings['test_lord_slugs'] ?? null;
        if (is_array($testLordSlugs)) {
            $lordSlugs = Lord::query()->whereIn('slug', $testLordSlugs)->pluck('slug');
            if ($lordSlugs->count() !== count($testLordSlugs) || $lordSlugs->isEmpty()) {
                throw new RuntimeException('The saved test lord selection is no longer valid.');
            }
        } else {
            $lordSlugs = Lord::pluck('slug');
        }
        $lordSlugs = $lordSlugs->shuffle()->values();
        $locationSlugs = LocationTile::pluck('slug')->shuffle()->values();

        if ($lordSlugs->isEmpty() || $locationSlugs->isEmpty()) {
            throw new RuntimeException('Game reference data is missing. Run the database migrations before starting a room.');
        }

        $court = $lordSlugs->splice(0, 6)->values()->all();
        $availableLocations = [$locationSlugs->shift()];
        $seatsPublic = $claimedSeats->map(fn ($seat) => [
            'seat_index' => $seat->seat_index,
            'logo' => $seat->logo,
            'pearls' => 1,
            'free_keys' => 0,
            'hand' => [],
            'affiliated_allies' => [],
            'recruited_lords' => [],
            'controlled_locations' => [],
            'monster_tokens_held' => 0,
        ])->all();
        $turnOrder = $claimedSeats->pluck('seat_index')->shuffle()->values()->all();

        $game->update([
            'player_count' => $playerCount,
            'status' => 'active',
            'event_seq' => 0,
            'undo_snapshot' => null,
            'state' => [
                'settings' => $settings,
                'turn_order' => $turnOrder,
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
                    'active_seat' => $turnOrder[0],
                    'phase' => 'plot_at_court',
                    'purchases_this_turn' => [],
                    'current_price' => 1,
                    'activated_this_turn' => [],
                ],
                'armed_abilities' => [],
                'pending' => null,
                'undo_request' => null,
                'undo_steps_available' => 0,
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
