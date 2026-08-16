<?php

namespace App\Support\Game;

use App\Models\Game;

class PublicHandState
{
    /**
     * Add display-safe hand cards to each public seat without exposing internal card IDs.
     */
    public static function forGame(Game $game, ?array $state = null): array
    {
        $state ??= $game->state;
        $hands = $game->seats()
            ->get(['seat_index', 'private_state'])
            ->mapWithKeys(fn ($seat) => [
                $seat->seat_index => array_map(
                    fn (array $card): array => array_filter([
                        'type' => $card['type'] ?? 'ally',
                        'race' => $card['race'] ?? null,
                        'value' => $card['value'] ?? null,
                    ], fn ($value) => $value !== null),
                    $seat->private_state['hand'] ?? [],
                ),
            ]);

        if (! isset($state['seats_public']) || ! is_array($state['seats_public'])) {
            return $state;
        }

        foreach ($state['seats_public'] as &$seatPublic) {
            $seatPublic['hand'] = $hands->get($seatPublic['seat_index'], []);
        }
        unset($seatPublic);

        return $state;
    }
}
