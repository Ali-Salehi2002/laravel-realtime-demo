<?php

namespace Tests\Feature;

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
}
