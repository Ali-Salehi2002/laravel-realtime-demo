<?php

namespace Tests\Feature;

use App\Models\Game;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class GameEventHistoryTest extends TestCase
{
    use RefreshDatabase;

    public function test_history_exposes_only_public_event_details(): void
    {
        $game = $this->createGame('HIST01');

        $game->events()->create([
            'seq' => 1,
            'type' => 'ally_bought',
            'payload' => [
                'buyer_seat' => 1,
                'price' => 2,
                'card' => [
                    'id' => 'private-card-id',
                    'type' => 'ally',
                    'race' => 'crab',
                    'value' => 4,
                ],
                'private_note' => 'must-not-leak',
            ],
        ]);

        $game->events()->create([
            'seq' => 2,
            'type' => 'locations_drawn',
            'payload' => [
                'seat_index' => 0,
                'count' => 2,
                'location_slugs' => ['secret_location_one', 'secret_location_two'],
            ],
        ]);

        $response = $this->getJson(route('rooms.events.index', ['roomCode' => $game->room_code]));

        $response->assertOk()->assertJsonCount(2, 'events');

        $this->assertSame([
            'seq' => 1,
            'type' => 'ally_bought',
            'actor_seat' => 1,
            'details' => [
                'price' => 2,
                'card' => [
                    'type' => 'ally',
                    'race' => 'crab',
                    'value' => 4,
                ],
            ],
        ], $response->json('events.0'));

        $this->assertSame([
            'seq' => 2,
            'type' => 'locations_drawn',
            'actor_seat' => 0,
            'details' => ['count' => 2],
        ], $response->json('events.1'));
    }

    public function test_history_returns_the_latest_fifty_events_in_chronological_order(): void
    {
        $game = $this->createGame('HIST02');

        foreach (range(1, 55) as $seq) {
            $game->events()->create([
                'seq' => $seq,
                'type' => 'explore_continued',
                'payload' => ['seat_index' => $seq % 2],
            ]);
        }

        $response = $this->getJson(route('rooms.events.index', ['roomCode' => $game->room_code]));

        $response
            ->assertOk()
            ->assertJsonCount(50, 'events')
            ->assertJsonPath('events.0.seq', 6)
            ->assertJsonPath('events.49.seq', 55);
    }

    private function createGame(string $roomCode): Game
    {
        return Game::query()->create([
            'room_code' => $roomCode,
            'status' => 'active',
            'player_count' => 2,
            'event_seq' => 0,
            'state' => [],
        ]);
    }
}
