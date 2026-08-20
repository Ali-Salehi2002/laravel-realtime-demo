<?php

namespace Tests\Feature;

use App\Actions\Game\RecruitLordAction;
use App\Models\Game;
use App\Models\Lord;
use App\Support\Game\TurnEngine;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class IncompleteCourtRefillEndGameTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_refill_that_cannot_restore_six_lords_gives_every_other_player_one_last_turn(): void
    {
        Lord::create([
            'slug' => 'endgame-test-lord',
            'name_fa' => 'لرد پایان بازی',
            'guild' => 'merchant',
            'required_race_count' => 1,
            'mandatory_race' => 'octopus',
            'min_total_value' => 1,
            'influence_points' => 1,
            'key_count' => 0,
            'ability' => [],
        ]);

        $game = Game::create([
            'room_code' => 'LAST01',
            'status' => 'active',
            'player_count' => 3,
            'state' => [
                'settings' => ['disable_seven_lords_trigger' => true],
                'board' => [
                    'court' => ['endgame-test-lord', 'court-a', 'court-b'],
                    'lord_deck' => ['deck-a', 'deck-b', 'deck-c'],
                    'exploration_discard' => [],
                    'available_locations' => [],
                    'monster_tokens_drawn' => [0 => [], 1 => [], 2 => []],
                ],
                'turn' => [
                    'active_seat' => 0,
                    'phase' => 'plot_at_court',
                    'purchases_this_turn' => [],
                    'current_price' => 1,
                    'activated_this_turn' => [],
                ],
                'pending' => null,
                'armed_abilities' => [],
                'seats_public' => [
                    $this->publicSeat(0),
                    $this->publicSeat(1),
                    $this->publicSeat(2),
                ],
            ],
        ]);

        $game->seats()->createMany([
            ['seat_index' => 0, 'display_name' => 'A', 'private_state' => ['hand' => [
                ['id' => 'payment', 'race' => 'octopus', 'value' => 1],
            ]]],
            ['seat_index' => 1, 'display_name' => 'B', 'private_state' => ['hand' => []]],
            ['seat_index' => 2, 'display_name' => 'C', 'private_state' => ['hand' => []]],
        ]);

        $seat = $game->seats()->where('seat_index', 0)->firstOrFail();
        $action = new RecruitLordAction;
        $input = ['lord_slug' => 'endgame-test-lord', 'ally_card_ids' => ['payment']];

        $action->authorize($game, $seat, $input);
        $action->apply($game, $seat, $input);

        $this->assertCount(5, $game->state['board']['court']);
        $this->assertSame([], $game->state['board']['lord_deck']);
        $this->assertSame(2, $game->state['seats_public'][0]['pearls']);
        $this->assertSame('court_starved', $game->state['end_game']['reason']);
        $this->assertSame([1, 2], $game->state['end_game']['remaining_final_turns']);
        $this->assertSame(1, $game->state['turn']['active_seat']);

        $this->assertSame('continues', TurnEngine::endAction($game, 1));
        $this->assertSame([2], $game->state['end_game']['remaining_final_turns']);
        $this->assertSame(2, $game->state['turn']['active_seat']);

        $this->assertSame('finished', TurnEngine::endAction($game, 2));
        $this->assertSame('finished', $game->status);
    }

    public function test_recruiter_gets_two_refill_pearls_when_the_lord_deck_is_already_empty(): void
    {
        Lord::create([
            'slug' => 'empty-deck-test-lord',
            'name_fa' => 'لرد آزمایش پاداش',
            'guild' => 'merchant',
            'required_race_count' => 1,
            'mandatory_race' => 'octopus',
            'min_total_value' => 1,
            'influence_points' => 1,
            'key_count' => 0,
            'ability' => [],
        ]);

        $game = Game::create([
            'room_code' => 'EMPTY',
            'status' => 'active',
            'player_count' => 2,
            'state' => [
                'settings' => ['disable_seven_lords_trigger' => true],
                'board' => [
                    'court' => ['empty-deck-test-lord', 'court-a', 'court-b'],
                    'lord_deck' => [],
                    'exploration_discard' => [],
                    'available_locations' => [],
                    'monster_tokens_drawn' => [0 => [], 1 => []],
                ],
                'turn' => [
                    'active_seat' => 0,
                    'phase' => 'plot_at_court',
                    'purchases_this_turn' => [],
                    'current_price' => 1,
                    'activated_this_turn' => [],
                ],
                'pending' => null,
                'armed_abilities' => [],
                'seats_public' => [
                    $this->publicSeat(0),
                    $this->publicSeat(1),
                ],
            ],
        ]);

        $game->seats()->createMany([
            ['seat_index' => 0, 'display_name' => 'A', 'private_state' => ['hand' => [
                ['id' => 'payment', 'race' => 'octopus', 'value' => 1],
            ]]],
            ['seat_index' => 1, 'display_name' => 'B', 'private_state' => ['hand' => []]],
        ]);

        $seat = $game->seats()->where('seat_index', 0)->firstOrFail();
        $action = new RecruitLordAction;
        $input = ['lord_slug' => 'empty-deck-test-lord', 'ally_card_ids' => ['payment']];

        $action->authorize($game, $seat, $input);
        $action->apply($game, $seat, $input);

        $this->assertSame(2, $game->state['seats_public'][0]['pearls']);
        $this->assertCount(2, $game->state['board']['court']);
        $this->assertSame([], $game->state['board']['lord_deck']);
        $this->assertSame('court_starved', $game->state['end_game']['reason']);
    }

    private function publicSeat(int $seatIndex): array
    {
        return [
            'seat_index' => $seatIndex,
            'pearls' => 0,
            'free_keys' => 0,
            'affiliated_allies' => [],
            'recruited_lords' => [],
            'controlled_locations' => [],
        ];
    }
}
