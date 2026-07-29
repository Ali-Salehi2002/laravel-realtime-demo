<?php

namespace App\Support\Game;

use App\Models\Game;

class TurnEngine
{
    /** Always call this last in any action — reads/writes $game->state directly. */
    public static function endAction(Game $game, int $actingSeat): string
    {
        $state = $game->state;
        $seatPublic = collect($state['seats_public'])->firstWhere('seat_index', $actingSeat);

        if ($seatPublic['keys_held'] >= 3) {
            $state['turn']['phase'] = 'must_control_location';
            $game->state = $state;
            return 'must_control_location';
        }

        if (EndGameEngine::consumeFinalTurnIfNeeded($state, $actingSeat)) {
            $game->state = $state;
            ScoringEngine::finalize($game); // sets $game->state and $game->status itself
            return 'finished';
        }

        self::advanceTurn($state, $game->player_count);
        $game->state = $state;
        return 'continues';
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