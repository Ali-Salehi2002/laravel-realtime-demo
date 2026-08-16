<?php

namespace Tests\Feature;

use App\Models\Game;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PublicPlayerHandsTest extends TestCase
{
    use RefreshDatabase;

    public function test_room_state_exposes_displayable_hand_cards_without_internal_ids(): void
    {
        $game = Game::query()->create([
            'room_code' => 'HANDS',
            'status' => 'active',
            'player_count' => 2,
            'state' => [
                'board' => [
                    'lord_deck' => [],
                    'exploration_deck' => [],
                    'exploration_discard' => [],
                    'location_deck' => [],
                    'council' => [],
                ],
                'turn' => ['active_seat' => 0],
                'armed_abilities' => [],
                'pending' => null,
                'seats_public' => [
                    ['seat_index' => 0],
                    ['seat_index' => 1],
                ],
            ],
        ]);

        $game->seats()->create([
            'seat_index' => 0,
            'display_name' => 'Alice',
            'private_state' => [
                'hand' => [[
                    'id' => 'private-card-id',
                    'type' => 'ally',
                    'race' => 'octopus',
                    'value' => 4,
                ]],
            ],
        ]);
        $game->seats()->create([
            'seat_index' => 1,
            'display_name' => 'Bob',
            'private_state' => ['hand' => []],
        ]);

        $response = $this->getJson(route('rooms.state', ['roomCode' => $game->room_code]));

        $response
            ->assertOk()
            ->assertJsonPath('state.seats_public.0.hand.0', [
                'type' => 'ally',
                'race' => 'octopus',
                'value' => 4,
            ])
            ->assertJsonPath('state.seats_public.1.hand', []);

        $this->assertArrayNotHasKey('id', $response->json('state.seats_public.0.hand.0'));
    }
}
