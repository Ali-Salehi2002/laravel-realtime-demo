<?php

namespace App\Support\Game;

class EndGameEngine
{
    public static function checkAndMaybeStart(
        array &$state,
        int $triggeringSeat,
        int $playerCount,
        bool $courtRefillIncomplete = false,
    ): void {
        // The first end-game trigger owns the final-turn order.
        if (isset($state['end_game'])) {
            return;
        }

        $sp = collect($state['seats_public'])->firstWhere('seat_index', $triggeringSeat);
        $sevenLordsEnabled = ! ($state['settings']['disable_seven_lords_trigger'] ?? false);
        $sevenLords = $sevenLordsEnabled && count($sp['recruited_lords']) >= 7;
        // The deck condition fires only when a required refill cannot restore all six
        // Court slots. An empty deck beside a previously full Court must not end the
        // game early; play continues until the next refill is actually required.
        $courtStarved = $courtRefillIncomplete;

        if (! $sevenLords && ! $courtStarved) {
            return;
        }

        $remaining = [];
        for ($i = 1; $i < $playerCount; $i++) {
            $remaining[] = ($triggeringSeat + $i) % $playerCount;
        }

        $state['end_game'] = [
            'triggered_by_seat' => $triggeringSeat,
            'reason' => $sevenLords ? 'seven_lords' : 'court_starved',
            'remaining_final_turns' => $remaining,
        ];
    }

    /** Returns true once every other seat has finished its final turn, in turn order. */
    public static function consumeFinalTurnIfNeeded(array &$state, int $endingSeat): bool
    {
        if (! isset($state['end_game'])) {
            return false;
        }

        $remaining = array_values($state['end_game']['remaining_final_turns'] ?? []);

        // Final turns form a strict queue. An off-turn interaction (for example,
        // buying an Ally during another player's exploration) must never count as
        // that buyer having completed their final turn.
        if ($remaining === [] || $remaining[0] !== $endingSeat) {
            return false;
        }

        array_shift($remaining);
        $state['end_game']['remaining_final_turns'] = $remaining;

        return $remaining === [];
    }
}
