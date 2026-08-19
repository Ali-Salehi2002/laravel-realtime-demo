<?php

namespace App\Support\Game;

class EndGameEngine
{
    public static function checkAndMaybeStart(
        array &$state,
        int $triggeringSeat,
        int $playerCount,
        bool $courtRefillIncomplete = false,
    ): void
    {
        if (isset($state['end_game'])) return; // already triggered, don't re-trigger

        $sp = collect($state['seats_public'])->firstWhere('seat_index', $triggeringSeat);
        $sevenLordsEnabled = ! ($state['settings']['disable_seven_lords_trigger'] ?? false);
        $sevenLords = $sevenLordsEnabled && count($sp['recruited_lords']) >= 7;
        // The deck condition fires only when a required refill cannot restore all six
        // Court slots. An empty deck beside a previously full Court must not end the
        // game early; play continues until the next refill is actually required.
        $courtStarved = $courtRefillIncomplete;

        if (! $sevenLords && ! $courtStarved) return;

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

    /** Returns true once every other seat has had exactly one more turn. */
    public static function consumeFinalTurnIfNeeded(array &$state, int $endingSeat): bool
    {
        if (! isset($state['end_game'])) return false;

        $remaining = $state['end_game']['remaining_final_turns'];
        $key = array_search($endingSeat, $remaining, true);
        if ($key !== false) {
            array_splice($remaining, $key, 1);
            $state['end_game']['remaining_final_turns'] = $remaining;
        }

        return empty($remaining);
    }
}
