<?php

namespace App\Support\Game;

final class TurnOrder
{
    /** @return list<int> */
    public static function seats(array $state, int $playerCount): array
    {
        $fallback = array_values(array_map(
            fn ($seat): int => (int) ($seat['seat_index'] ?? -1),
            $state['seats_public'] ?? [],
        ));
        $fallback = array_values(array_filter(
            array_unique($fallback),
            fn (int $seat): bool => $seat >= 0,
        ));

        if (count($fallback) !== $playerCount) {
            $fallback = $playerCount > 0 ? range(0, $playerCount - 1) : [];
        }

        $configured = array_values(array_map('intval', $state['turn_order'] ?? []));
        $configuredSet = $configured;
        $fallbackSet = $fallback;
        sort($configuredSet);
        sort($fallbackSet);

        if (
            count($configured) !== $playerCount
            || count(array_unique($configured)) !== $playerCount
            || $configuredSet !== $fallbackSet
        ) {
            return $fallback;
        }

        return $configured;
    }

    public static function nextSeat(array $state, int $currentSeat, int $playerCount): int
    {
        $following = self::after($state, $currentSeat, $playerCount);

        return $following[0] ?? $currentSeat;
    }

    /** @return list<int> */
    public static function after(array $state, int $currentSeat, int $playerCount): array
    {
        $order = self::seats($state, $playerCount);
        $position = array_search($currentSeat, $order, true);
        if ($position === false) {
            return array_values(array_filter($order, fn (int $seat): bool => $seat !== $currentSeat));
        }

        return array_values(array_merge(
            array_slice($order, $position + 1),
            array_slice($order, 0, $position),
        ));
    }
}
