<?php

namespace App\Support\Game;

class EndGameEngine
{
    public static function checkAndMaybeStart(array &$state, int $triggeringSeat, int $playerCount): void
    {
        if (isset($state['end_game'])) return; // already triggered, don't re-trigger

        $sp = collect($state['seats_public'])->firstWhere('seat_index', $triggeringSeat);
        $sevenLordsEnabled = ! ($state['settings']['disable_seven_lords_trigger'] ?? false);
        $sevenLords = $sevenLordsEnabled && count($sp['recruited_lords']) >= 7;
        $courtStarved = count($state['board']['court']) <= 2 && count($state['board']['lord_deck']) === 0;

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