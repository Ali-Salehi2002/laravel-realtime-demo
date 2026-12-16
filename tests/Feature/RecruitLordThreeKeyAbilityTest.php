<?php

namespace Tests\Feature;

use App\Actions\Game\RecruitLordAction;
use App\Models\Game;
use App\Models\GameSeat;
use App\Models\Lord;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class RecruitLordThreeKeyAbilityTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function an_on_recruit_ability_is_skipped_when_the_purchase_reaches_three_keys(): void
    {
        [$game, $seat] = $this->recruitmentContext(
            lordSlug: 'threshold-pearl-lord',
            keyCount: 1,
            ability: [
                'ability_code' => 'gain_pearls',
                'trigger' => 'on_recruit',
                'target' => 'none',
                'params' => ['amount' => 4],
                'resolution' => 'immediate',
            ],
            freeKeys: 2,
        );

        $event = $this->recruit($game, $seat, 'threshold-pearl-lord');

        $this->assertSame(0, $game->state['seats_public'][0]['pearls']);
        $this->assertSame('must_control_location', $game->state['turn']['phase']);
        $this->assertTrue($event['payload']['ability_skipped']);
    }

    #[Test]
    public function a_three_key_location_lord_still_triggers_its_location_ability(): void
    {
        [$game, $seat] = $this->recruitmentContext(
            lordSlug: 'threshold-location-lord',
            keyCount: 3,
            ability: [
                'ability_code' => 'draw_and_take_location',
                'trigger' => 'on_recruit',
                'target' => 'location_draw_choice',
                'params' => ['draw_count' => 2],
                'resolution' => 'immediate',
            ],
            freeKeys: 0,
        );
        $state = $game->state;
        $state['board']['location_deck'] = ['hidden-location-a'];
        $game->state = $state;

        $event = $this->recruit($game, $seat, 'threshold-location-lord');

        $this->assertFalse($event['payload']['ability_skipped']);
        $this->assertSame('ability_target_choice', $game->state['pending']['type']);
        $this->assertSame('draw_and_take_location', $game->state['pending']['payload']['ability_code']);
        $this->assertSame(['hidden-location-a', 'revealed-location'], $game->state['pending']['payload']['drawn']);
    }

    #[Test]
    public function a_passive_acquisition_effect_is_also_skipped_at_three_keys(): void
    {
        [$game, $seat] = $this->recruitmentContext(
            lordSlug: 'threshold-hand-limit-lord',
            keyCount: 1,
            ability: [
                'ability_code' => 'opponents_hand_limit',
                'trigger' => 'passive',
                'target' => 'none',
                'params' => ['limit' => 6],
                'resolution' => null,
            ],
            freeKeys: 2,
        );

        $event = $this->recruit($game, $seat, 'threshold-hand-limit-lord');

        $this->assertNull($game->state['pending']);
        $this->assertSame('must_control_location', $game->state['turn']['phase']);
        $this->assertTrue($event['payload']['ability_skipped']);
    }

    #[Test]
    public function an_on_recruit_ability_still_triggers_below_three_keys(): void
    {
        [$game, $seat] = $this->recruitmentContext(
            lordSlug: 'below-threshold-pearl-lord',
            keyCount: 1,
            ability: [
                'ability_code' => 'gain_pearls',
                'trigger' => 'on_recruit',
                'target' => 'none',
                'params' => ['amount' => 4],
                'resolution' => 'immediate',
            ],
            freeKeys: 1,
        );

        $event = $this->recruit($game, $seat, 'below-threshold-pearl-lord');

        $this->assertSame(4, $game->state['seats_public'][0]['pearls']);
        $this->assertFalse($event['payload']['ability_skipped']);
    }

    private function recruitmentContext(
        string $lordSlug,
        int $keyCount,
        array $ability,
        int $freeKeys,
    ): array {
        Lord::query()->create([
            'slug' => $lordSlug,
            'name_fa' => $lordSlug,
            'guild' => 'merchant',
            'required_race_count' => 1,
            'mandatory_race' => 'octopus',
            'min_total_value' => 1,
            'influence_points' => 1,
            'key_count' => $keyCount,
            'ability' => $ability,
        ]);

        $game = Game::query()->create([
            'room_code' => strtoupper(substr(md5($lordSlug), 0, 6)),
            'status' => 'active',
            'player_count' => 2,
            'state' => [
                'settings' => ['disable_seven_lords_trigger' => true],
                'board' => [
                    'court' => [$lordSlug, 'court-a', 'court-b', 'court-c'],
                    'lord_deck' => [],
                    'exploration_discard' => [],
                    'available_locations' => ['revealed-location'],
                    'location_deck' => ['hidden-location-a', 'hidden-location-b'],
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
                    [
                        'seat_index' => 0,
                        'pearls' => 0,
                        'free_keys' => $freeKeys,
                        'affiliated_allies' => [],
                        'recruited_lords' => [],
                        'controlled_locations' => [],
                    ],
                    [
                        'seat_index' => 1,
                        'pearls' => 0,
                        'free_keys' => 0,
                        'affiliated_allies' => [],
                        'recruited_lords' => [],
                        'controlled_locations' => [],
                    ],
                ],
            ],
        ]);

        $seat = $game->seats()->create([
            'seat_index' => 0,
            'display_name' => 'Player',
            'private_state' => ['hand' => [[
                'id' => 'payment-card',
                'race' => 'octopus',
                'value' => 1,
            ]]],
        ]);
        $game->seats()->create([
            'seat_index' => 1,
            'display_name' => 'Opponent',
            'private_state' => ['hand' => array_map(
                fn (int $number): array => [
                    'id' => "opponent-card-{$number}",
                    'race' => 'crab',
                    'value' => 1,
                ],
                range(1, 7),
            )],
        ]);

        return [$game, $seat];
    }

    private function recruit(Game $game, GameSeat $seat, string $lordSlug): array
    {
        $action = new RecruitLordAction;
        $input = [
            'lord_slug' => $lordSlug,
            'ally_card_ids' => ['payment-card'],
        ];

        $action->authorize($game, $seat, $input);

        return $action->apply($game, $seat, $input);
    }
}
