<?php

namespace App\Support\Game;

class CourtRefill
{
    public static function refill(array &$state): bool
    {
        if (count($state['board']['court']) >= 6 || empty($state['board']['lord_deck'])) {
            return false;
        }

        $need = min(6 - count($state['board']['court']), count($state['board']['lord_deck']));
        array_push($state['board']['court'], ...array_splice($state['board']['lord_deck'], 0, $need));

        return $need > 0;
    }

    public static function isIncomplete(array $state): bool
    {
        return count($state['board']['court']) < 6
            && empty($state['board']['lord_deck']);
    }

    public static function awardPearls(array &$state, int $seatIndex, int $amount = 2): void
    {
        foreach ($state['seats_public'] as &$seatPublic) {
            if ($seatPublic['seat_index'] === $seatIndex) {
                $seatPublic['pearls'] += $amount;
                break;
            }
        }
        unset($seatPublic);
    }

    public static function afterAbilityResolution(array &$state, array $pendingPayload): void
    {
        $deferred = $pendingPayload['deferred_court_refill'] ?? null;
        if ($deferred === null && count($state['board']['court']) > 2) {
            return;
        }

        $refilled = self::refill($state);
        if ($refilled && $deferred !== null) {
            self::awardPearls(
                $state,
                $deferred['reward_seat'],
                $deferred['pearl_bonus'] ?? 2,
            );
        }

        EndGameEngine::checkAndMaybeStart(
            $state,
            $pendingPayload['actor_seat'],
            count($state['seats_public']),
            self::isIncomplete($state),
        );
    }
}
