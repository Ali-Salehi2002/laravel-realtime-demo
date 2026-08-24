<?php

namespace Tests\Feature;

use App\Actions\Game\ExploreBuyAction;
use App\Actions\Game\ResolveHandDiscardAction;
use App\Actions\Game\ResolveSeatDiscardAction;
use App\Actions\Game\SlaverDiscardForPearlsAction;
use App\Models\Game;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class AllyDiscardConservationTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function commanders_end_of_turn_hand_limit_returns_excess_allies_to_the_discard_pile(): void
    {
        [$game, $seat] = $this->gameWithHands([
            0 => [
                $this->ally('keep', 'crab', 2),
                $this->ally('discard', 'octopus', 4),
            ],
            1 => [],
        ]);
        $state = $game->state;
        $state['pending'] = [
            'type' => 'hand_discard_choice',
            'payload' => ['actor_seat' => 0, 'discard_count' => 1],
        ];
        $game->state = $state;

        $action = new ResolveHandDiscardAction;
        $input = ['card_ids' => ['discard']];
        $action->authorize($game, $seat, $input);
        $action->apply($game, $seat, $input);

        $this->assertSame(
            ['keep'],
            collect($seat->fresh()->private_state['hand'])->pluck('id')->all(),
        );
        $this->assertSame([
            ['type' => 'ally', 'race' => 'octopus', 'value' => 4],
        ], $game->state['board']['exploration_discard']);
    }

    #[Test]
    public function jailor_and_commanders_immediate_discards_return_allies_to_the_discard_pile(): void
    {
        foreach (['opponents_discard_ally', 'opponents_hand_limit_immediate'] as $index => $abilityCode) {
            [$game, , $opponent] = $this->gameWithHands([
                0 => [],
                1 => [$this->ally("discard-{$index}", 'seahorse', $index + 1)],
            ], 'DIS'.($index + 1));
            $state = $game->state;
            $state['pending'] = [
                'type' => 'multi_seat_discard',
                'payload' => [
                    'ability_code' => $abilityCode,
                    'actor_seat' => 0,
                    'queue' => [['seat_index' => 1, 'discard_count' => 1]],
                ],
            ];
            $game->state = $state;

            $action = new ResolveSeatDiscardAction;
            $input = ['card_ids' => ["discard-{$index}"]];
            $action->authorize($game, $opponent, $input);
            $action->apply($game, $opponent, $input);

            $this->assertSame([], $opponent->fresh()->private_state['hand']);
            $this->assertSame([
                ['type' => 'ally', 'race' => 'seahorse', 'value' => $index + 1],
            ], $game->state['board']['exploration_discard']);
        }
    }

    #[Test]
    public function slaver_returns_the_spent_ally_to_the_discard_pile(): void
    {
        [$game, $seat] = $this->gameWithHands([
            0 => [$this->ally('slaver-payment', 'nautilus', 3)],
            1 => [],
        ]);
        $state = $game->state;
        $state['seats_public'][0]['recruited_lords'] = [
            ['instance_id' => 'slaver-instance', 'lord_slug' => 'slaver', 'status' => 'free'],
        ];
        $game->state = $state;

        $action = new SlaverDiscardForPearlsAction;
        $input = ['ally_card_id' => 'slaver-payment'];
        $action->authorize($game, $seat, $input);
        $action->apply($game, $seat, $input);

        $this->assertSame([], $seat->fresh()->private_state['hand']);
        $this->assertSame(3, $game->state['seats_public'][0]['pearls']);
        $this->assertSame([
            ['type' => 'ally', 'race' => 'nautilus', 'value' => 3],
        ], $game->state['board']['exploration_discard']);
    }

    #[Test]
    public function an_opponent_who_buys_a_seventh_ally_under_commander_must_immediately_discard_before_exploration_resumes(): void
    {
        $nextAlly = ['type' => 'ally', 'race' => 'crab', 'value' => 2];
        $game = Game::query()->create([
            'room_code' => 'BUYMAX',
            'status' => 'active',
            'player_count' => 3,
            'state' => [
                'board' => [
                    'exploration_deck' => [
                        $nextAlly,
                        ['type' => 'ally', 'race' => 'jellyfish', 'value' => 3],
                    ],
                    'exploration_discard' => [],
                    'exploration_track' => [[
                        'card' => ['type' => 'ally', 'race' => 'octopus', 'value' => 5],
                        'status' => 'revealed',
                    ]],
                    'threat_track_position' => 1,
                ],
                'turn' => [
                    'active_seat' => 0,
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
                        'queue' => [1, 2],
                        'current_seat' => 1,
                        'track_full' => false,
                    ],
                ],
                'armed_abilities' => [],
                'seats_public' => [
                    $this->publicSeat(0, recruitedLords: [[
                        'instance_id' => 'commander-instance',
                        'lord_slug' => 'commander',
                        'status' => 'free',
                    ]]),
                    $this->publicSeat(1, pearls: 1),
                    $this->publicSeat(2, pearls: 2),
                ],
            ],
        ]);
        $game->seats()->create([
            'seat_index' => 0,
            'display_name' => 'Explorer',
            'private_state' => ['hand' => []],
        ]);
        $buyer = $game->seats()->create([
            'seat_index' => 1,
            'display_name' => 'Buyer',
            'private_state' => ['hand' => array_map(
                fn (int $number): array => $this->ally("held-{$number}", 'seahorse', 1),
                range(1, 6),
            )],
        ]);
        $game->seats()->create([
            'seat_index' => 2,
            'display_name' => 'Next buyer',
            'private_state' => ['hand' => []],
        ]);

        $buy = new ExploreBuyAction;
        $buy->authorize($game, $buyer, []);
        $buy->apply($game, $buyer, []);

        $this->assertCount(7, $buyer->fresh()->private_state['hand']);
        $this->assertSame('multi_seat_discard', $game->state['pending']['type']);
        $this->assertSame('opponents_hand_limit_immediate', $game->state['pending']['payload']['ability_code']);
        $this->assertSame(
            [['seat_index' => 1, 'discard_count' => 1]],
            $game->state['pending']['payload']['queue'],
        );
        $this->assertSame([], $game->state['board']['exploration_track']);

        $discard = new ResolveSeatDiscardAction;
        $input = ['card_ids' => ['held-1']];
        $discard->authorize($game, $buyer, $input);
        $discard->apply($game, $buyer, $input);

        $this->assertCount(6, $buyer->fresh()->private_state['hand']);
        $this->assertSame([
            ['type' => 'ally', 'race' => 'seahorse', 'value' => 1],
        ], $game->state['board']['exploration_discard']);
        $this->assertSame(0, $game->state['turn']['active_seat']);
        $this->assertSame('exploring', $game->state['turn']['phase']);
        $this->assertSame('ally_buy_offer', $game->state['pending']['type']);
        $this->assertSame(2, $game->state['pending']['payload']['current_seat']);
        $this->assertSame($nextAlly, $game->state['board']['exploration_track'][0]['card']);
    }

    private function gameWithHands(array $hands, string $roomCode = 'DISCARD'): array
    {
        $game = Game::query()->create([
            'room_code' => $roomCode,
            'status' => 'active',
            'player_count' => 2,
            'state' => [
                'board' => [
                    'exploration_discard' => [],
                    'available_locations' => [],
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
                    [
                        'seat_index' => 0,
                        'pearls' => 1,
                        'free_keys' => 0,
                        'affiliated_allies' => [],
                        'recruited_lords' => [],
                        'controlled_locations' => [],
                    ],
                    [
                        'seat_index' => 1,
                        'pearls' => 1,
                        'free_keys' => 0,
                        'affiliated_allies' => [],
                        'recruited_lords' => [],
                        'controlled_locations' => [],
                    ],
                ],
            ],
        ]);

        $seats = [];
        foreach ([0, 1] as $seatIndex) {
            $seats[] = $game->seats()->create([
                'seat_index' => $seatIndex,
                'display_name' => "Player {$seatIndex}",
                'private_state' => ['hand' => $hands[$seatIndex]],
            ]);
        }

        return [$game, ...$seats];
    }

    private function ally(string $id, string $race, int $value): array
    {
        return ['id' => $id, 'type' => 'ally', 'race' => $race, 'value' => $value];
    }

    private function publicSeat(int $seatIndex, int $pearls = 0, array $recruitedLords = []): array
    {
        return [
            'seat_index' => $seatIndex,
            'pearls' => $pearls,
            'free_keys' => 0,
            'affiliated_allies' => [],
            'recruited_lords' => $recruitedLords,
            'controlled_locations' => [],
        ];
    }
}
