<?php

namespace Tests\Feature;

use App\Actions\Game\ResolveAbilityTargetAction;
use App\Models\Game;
use App\Models\Lord;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class LordAbilityAcquisitionChainTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function schemer_replacement_triggers_the_new_lords_recruitment_ability(): void
    {
        [$game, $seat] = $this->gameWithPendingAbility(
            abilityCode: 'replace_own_lord_with_deck_top',
            abilityPayload: ['eligible_lord_instance_ids' => ['old-lord']],
            court: ['court-first', 'court-second', 'court-third'],
            lordDeck: ['peddler'],
            pearls: 0,
            recruitedLords: [
                ['instance_id' => 'schemer-source', 'lord_slug' => 'schemer', 'status' => 'free'],
                ['instance_id' => 'old-lord', 'lord_slug' => 'diplomat', 'status' => 'free'],
            ],
        );

        $action = new ResolveAbilityTargetAction;
        $action->authorize($game, $seat, []);
        $action->apply($game, $seat, ['lord_instance_id' => 'old-lord']);

        $state = $game->state;
        $this->assertSame(2, $state['seats_public'][0]['pearls']);
        $this->assertTrue(collect($state['seats_public'][0]['recruited_lords'])->contains('lord_slug', 'peddler'));
        $this->assertFalse(collect($state['seats_public'][0]['recruited_lords'])->contains('instance_id', 'old-lord'));
        $this->assertNull($state['pending']);
        $this->assertSame(1, $state['turn']['active_seat']);
    }

    #[Test]
    public function corruptor_purchase_triggers_the_new_lords_recruitment_ability(): void
    {
        [$game, $seat] = $this->gameWithPendingAbility(
            abilityCode: 'discount_recruit_second_court_slot',
            abilityPayload: ['target_lord_slug' => 'peddler'],
            court: ['court-first', 'peddler', 'court-third'],
            lordDeck: [],
            pearls: 5,
            recruitedLords: [
                ['instance_id' => 'corruptor-source', 'lord_slug' => 'corruptor', 'status' => 'free'],
            ],
        );

        $action = new ResolveAbilityTargetAction;
        $action->authorize($game, $seat, []);
        $action->apply($game, $seat, ['accept' => true]);

        $state = $game->state;
        $this->assertSame(2, $state['seats_public'][0]['pearls']);
        $this->assertTrue(collect($state['seats_public'][0]['recruited_lords'])->contains('lord_slug', 'peddler'));
        $this->assertNull($state['pending']);
        $this->assertSame(1, $state['turn']['active_seat']);
    }

    #[Test]
    public function corruptor_purchase_skips_the_new_lords_ability_when_it_reaches_three_keys(): void
    {
        Lord::query()->create([
            'slug' => 'corruptor-threshold-lord',
            'name_fa' => 'corruptor-threshold-lord',
            'guild' => 'merchant',
            'required_race_count' => 1,
            'mandatory_race' => 'octopus',
            'min_total_value' => 1,
            'influence_points' => 1,
            'key_count' => 1,
            'ability' => [
                'ability_code' => 'gain_pearls',
                'trigger' => 'on_recruit',
                'target' => 'none',
                'params' => ['amount' => 4],
                'resolution' => 'immediate',
            ],
        ]);

        [$game, $seat] = $this->gameWithPendingAbility(
            abilityCode: 'discount_recruit_second_court_slot',
            abilityPayload: ['target_lord_slug' => 'corruptor-threshold-lord'],
            court: ['court-first', 'corruptor-threshold-lord', 'court-third'],
            lordDeck: [],
            pearls: 5,
            recruitedLords: [
                ['instance_id' => 'corruptor-source', 'lord_slug' => 'corruptor', 'status' => 'free'],
            ],
            freeKeys: 2,
        );

        $action = new ResolveAbilityTargetAction;
        $action->authorize($game, $seat, []);
        $action->apply($game, $seat, ['accept' => true]);

        $state = $game->state;
        $this->assertSame(0, $state['seats_public'][0]['pearls']);
        $this->assertSame('must_control_location', $state['turn']['phase']);
        $this->assertNull($state['pending']);
    }

    private function gameWithPendingAbility(
        string $abilityCode,
        array $abilityPayload,
        array $court,
        array $lordDeck,
        int $pearls,
        array $recruitedLords,
        int $freeKeys = 0,
    ): array {
        $game = Game::query()->create([
            'room_code' => 'CHAIN'.strtoupper(substr(md5($abilityCode), 0, 3)),
            'status' => 'active',
            'player_count' => 2,
            'state' => [
                'settings' => ['disable_seven_lords_trigger' => true],
                'board' => [
                    'court' => $court,
                    'lord_deck' => $lordDeck,
                    'available_locations' => [],
                ],
                'seats_public' => [
                    [
                        'seat_index' => 0,
                        'pearls' => $pearls,
                        'free_keys' => $freeKeys,
                        'recruited_lords' => $recruitedLords,
                        'controlled_locations' => [],
                    ],
                    [
                        'seat_index' => 1,
                        'pearls' => 0,
                        'free_keys' => 0,
                        'recruited_lords' => [],
                        'controlled_locations' => [],
                    ],
                ],
                'turn' => ['active_seat' => 0, 'phase' => 'plot_at_court'],
                'pending' => ['type' => 'ability_target_choice', 'payload' => [
                    'ability_code' => $abilityCode,
                    'actor_seat' => 0,
                    ...$abilityPayload,
                ]],
                'armed_abilities' => [],
            ],
        ]);

        $seat = $game->seats()->create([
            'seat_index' => 0,
            'display_name' => 'Player',
            'private_state' => ['hand' => []],
        ]);

        return [$game, $seat];
    }
}
