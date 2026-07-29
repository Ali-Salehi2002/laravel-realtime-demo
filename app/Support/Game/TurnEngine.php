<?php

namespace App\Support\Game;

class TurnEngine
{
    public static function endAction(array &$state, int $actingSeat, int $playerCount): void
    {
        $seatPublic = collect($state['seats_public'])->firstWhere('seat_index', $actingSeat);

        if ($seatPublic['keys_held'] >= 3) {
            $state['turn']['phase'] = 'must_control_location'; // active_seat unchanged — same player resolves it next
        } else {
            self::advanceTurn($state, $playerCount);
        }
    }

    public static function advanceTurn(array &$state, int $playerCount): void
    {
        $state['turn'] = [
            'active_seat' => ($state['turn']['active_seat'] + 1) % $playerCount,
            'phase' => 'plot_at_court',
            'purchases_this_turn' => [],
            'current_price' => 1,
        ];
        unset($state['turn']['forced_take'], $state['turn']['forced_fight']);
    }
}