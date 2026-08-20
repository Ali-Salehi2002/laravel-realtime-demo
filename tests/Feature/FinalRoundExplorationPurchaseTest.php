<?php

namespace Tests\Feature;

use App\Actions\Game\ExploreBuyAction;
use App\Actions\Game\ExploreTakeFreeAction;
use App\Models\Game;
use App\Support\Game\TurnEngine;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class FinalRoundExplorationPurchaseTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_last_player_buying_during_the_penultimate_players_exploration_does_not_end_the_game(): void
    {
        $game = Game::create([
            'room_code' => 'DEEP01',
            'status' => 'active',
            'player_count' => 3,
            'state' => [
                'settings' => ['disable_seven_lords_trigger' => true],
                'board' => [
                    'court' => [],
                    'lord_deck' => [],
                    'exploration_deck' => [$this->ally('crab', 2)],
                    'exploration_discard' => [],
                    'exploration_track' => [[
                        'card' => $this->ally('octopus', 1),
                        'status' => 'revealed',
                    ]],
                    'council' => [
                        'octopus' => [],
                        'crab' => [],
                        'seahorse' => [],
                        'jellyfish' => [],
                        'nautilus' => [],
                    ],
                    'available_locations' => [],
                    'monster_tokens_drawn' => [0 => [], 1 => [], 2 => []],
                ],
                'turn' => [
                    'active_seat' => 1,
                    'phase' => 'exploring',
                    'purchases_this_turn' => [],
                    'current_price' => 1,
                    'activated_this_turn' => [],
                ],
                'pending' => [
                    'type' => 'ally_buy_offer',
                    'payload' => [
                        'card_index' => 0,
                        'price' => 1,
                        'queue' => [2],
                        'current_seat' => 2,
                        'track_full' => false,
                    ],
                ],
                'armed_abilities' => [],
                'end_game' => [
                    'triggered_by_seat' => 0,
                    'reason' => 'seven_lords',
                    'remaining_final_turns' => [1, 2],
                ],
                'seats_public' => [
                    $this->publicSeat(0),
                    $this->publicSeat(1),
                    $this->publicSeat(2, pearls: 1),
                ],
            ],
        ]);

        $game->seats()->createMany([
            ['seat_index' => 0, 'display_name' => 'A', 'private_state' => ['hand' => []]],
            ['seat_index' => 1, 'display_name' => 'B', 'private_state' => ['hand' => []]],
            ['seat_index' => 2, 'display_name' => 'C', 'private_state' => ['hand' => []]],
        ]);

        $penultimatePlayer = $game->seats()->where('seat_index', 1)->firstOrFail();
        $lastPlayer = $game->seats()->where('seat_index', 2)->firstOrFail();

        $buy = new ExploreBuyAction;
        $buy->authorize($game, $lastPlayer, []);
        $buy->apply($game, $lastPlayer, []);

        $this->assertSame('active', $game->status);
        $this->assertSame(1, $game->state['turn']['active_seat']);
        $this->assertSame([1, 2], $game->state['end_game']['remaining_final_turns']);

        try {
            TurnEngine::endAction($game, $lastPlayer->seat_index);
            $this->fail('An off-turn purchase responder was allowed to end a turn.');
        } catch (\LogicException $exception) {
            $this->assertSame('Only the active seat can end a turn.', $exception->getMessage());
        }

        $this->assertSame(1, $game->state['turn']['active_seat']);
        $this->assertSame([1, 2], $game->state['end_game']['remaining_final_turns']);

        $take = new ExploreTakeFreeAction;
        $take->authorize($game, $penultimatePlayer, []);
        $take->apply($game, $penultimatePlayer, []);

        $this->assertSame('active', $game->status);
        $this->assertSame(2, $game->state['turn']['active_seat']);
        $this->assertSame([2], $game->state['end_game']['remaining_final_turns']);
    }

    private function ally(string $race, int $value): array
    {
        return ['type' => 'ally', 'race' => $race, 'value' => $value];
    }

    private function publicSeat(int $seatIndex, int $pearls = 0): array
    {
        return [
            'seat_index' => $seatIndex,
            'pearls' => $pearls,
            'free_keys' => 0,
            'affiliated_allies' => [],
            'recruited_lords' => [],
            'controlled_locations' => [],
        ];
    }
}
