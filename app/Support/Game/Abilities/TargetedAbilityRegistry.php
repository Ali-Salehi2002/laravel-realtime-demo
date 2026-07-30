<?php

namespace App\Support\Game\Abilities;

class TargetedAbilityRegistry
{
    private const MAP = [
        'disable_one_lord_per_opponent' => AssassinDisableResolver::class,
        'replace_own_lord_with_deck_top' => SchemerReplaceResolver::class,
        'replace_own_lord_with_court_choice' => TraitorReplaceResolver::class,
    ];

    public static function resolve(string $code): TargetedAbilityResolver
    {
        return app(self::MAP[$code] ?? NoopTargetedResolver::class);
    }
}