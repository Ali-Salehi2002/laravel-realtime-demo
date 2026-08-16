<?php

namespace App\Support\Game\Abilities;

class PassiveModifiers
{
    public static function hasFreeLord(array $state, int $seatIndex, string $lordSlug): bool
    {
        $sp = collect($state['seats_public'])->firstWhere('seat_index', $seatIndex);
        return collect($sp['recruited_lords'] ?? [])->contains(fn ($rl) => $rl['lord_slug'] === $lordSlug && $rl['status'] === 'free');
    }

    public static function anyOtherSeatHasFreeLord(array $state, int $excludeSeat, string $lordSlug): bool
    {
        return collect($state['seats_public'])->contains(function ($sp) use ($excludeSeat, $lordSlug) {
            if ($sp['seat_index'] === $excludeSeat) return false;
            return collect($sp['recruited_lords'])->contains(fn ($rl) => $rl['lord_slug'] === $lordSlug && $rl['status'] === 'free');
        });
    }

    public static function recruitCostAdjustment(array $state, int $recruitingSeat): int
    {
        if (self::anyOtherSeatHasFreeLord($state, $recruitingSeat, 'taskmaster') && ! AbilityRegistry::isImmuneToMilitary($state, $recruitingSeat)) {
            return 2; // Taskmaster surcharge
        }
        return 0;
    }

    public static function canChooseAnyRecruitRace(array $state, int $recruitingSeat): bool
    {
        return self::hasFreeLord($state, $recruitingSeat, 'diplomat');
    }
}
