<?php

namespace App\Support\Game\Abilities;

class AbilityRegistry
{
    private const MAP = [
        'gain_pearls' => GainPearlsHandler::class,
        'opponents_pay_pearls' => OpponentsPayPearlsHandler::class,
        'extra_turn' => ExtraTurnHandler::class,
        'take_location_free' => TakeAvailableLocationHandler::class,
        'draw_and_take_location' => DrawAndChooseLocationResolver::class,
    ];

    public static function resolve(string $code): LordAbilityHandler
    {
        return app(self::MAP[$code] ?? NoopHandler::class);
    }

    public static function voidArmedAbilities(array &$state, string $lordInstanceId): void
    {
        $state['armed_abilities'] = array_values(array_filter(
            $state['armed_abilities'],
            fn ($a) => $a['source_lord_instance_id'] !== $lordInstanceId
        ));
    }

    public static function isImmuneToMilitary(array $state, int $seatIndex): bool
    {
        return PassiveModifiers::hasFreeLord($state, $seatIndex, 'witch');
    }

}