<?php

namespace App\Support\Game\Abilities;

class AbilityRegistry
{
    private const MAP = [
        'gain_pearls' => GainPearlsHandler::class,
        // remaining ability_codes fall through to NoopHandler until they get real handlers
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
}