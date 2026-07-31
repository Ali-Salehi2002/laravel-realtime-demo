<?php

namespace App\Support\Game\Abilities;

class TargetedAbilityRegistry
{
    private const MAP = [
        'disable_one_lord_per_opponent' => AssassinDisableResolver::class,
        'replace_own_lord_with_deck_top' => SchemerReplaceResolver::class,
        'replace_own_lord_with_court_choice' => TraitorReplaceResolver::class,
        'steal_monster_token' => HunterStealResolver::class,
        'swap_own_location_with_available' => PriestSwapResolver::class,
        'take_council_stack_to_hand' => ApprenticeTakeCouncilResolver::class,
        'discount_recruit_second_court_slot' => CorruptorDiscountResolver::class,
        'draw_and_take_location' => DrawAndChooseLocationResolver::class,
    ];

    public static function resolve(string $code): TargetedAbilityResolver
    {
        return app(self::MAP[$code] ?? NoopTargetedResolver::class);
    }
}