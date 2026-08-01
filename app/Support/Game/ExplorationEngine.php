<?php

namespace App\Support\Game;

use App\Models\Game;
use App\Support\Game\Abilities\PassiveModifiers;

class ExplorationEngine
{
    public static function revealNextCard(array &$state, int $activeSeat, int $playerCount): array
    {
        $card = array_shift($state['board']['exploration_deck']);
        if ($card === null) {
            throw new \RuntimeException('Exploration deck is empty.');
        }

        $state['board']['exploration_track'][] = ['card' => $card, 'status' => 'revealed'];
        $lastIndex = count($state['board']['exploration_track']) - 1;
        $trackFull = count($state['board']['exploration_track']) >= 7;

        if ($card['type'] === 'ally') {
            $queue = self::buyerQueue($activeSeat, $playerCount, $state['turn']['purchases_this_turn']);

            if ($trackFull || empty($queue)) {
                $state['board']['exploration_track'][$lastIndex]['status'] = 'unsold';
                $state['pending'] = null;
                $state['turn']['forced_take'] = $trackFull;
            } else {
                $state['pending'] = [
                    'type' => 'ally_buy_offer',
                    'payload' => [
                        'card_index' => $lastIndex,
                        'price' => $state['turn']['current_price'],
                        'queue' => $queue,
                        'current_seat' => $queue[0],
                    ],
                ];
            }
        } else { // monster
            $state['pending'] = null;
            $state['turn']['forced_fight'] = $trackFull;
        }

        return ['card' => $card, 'track_full' => $trackFull];
    }

    public static function sweepAndAdvanceTurn(Game $game, int $actingSeat): void
    {
        $state = $game->state;
        $sweptCount = 0;

        // Anything still in the array here was never bought/taken/fought (those are already
        // spliced out the instant they resolve) — so every Ally left over genuinely needs
        // sweeping to Council, and leftover Monster cards are simply dropped.
        foreach ($state['board']['exploration_track'] as $entry) {
            if ($entry['card']['type'] === 'ally') {
                $state['board']['council'][$entry['card']['race']][] = $entry['card'];
                $sweptCount++;
            }
        }
        $state['board']['exploration_track'] = [];

        if ($sweptCount > 0 && PassiveModifiers::hasFreeLord($state, $actingSeat, 'harbormaster')) {
            foreach ($state['seats_public'] as &$sp) {
                if ($sp['seat_index'] === $actingSeat) $sp['pearls'] += $sweptCount;
            }
            unset($sp);
        }

        $game->state = $state;
        TurnEngine::endAction($game, $actingSeat);
    }

    private static function buyerQueue(int $activeSeat, int $playerCount, array $alreadyPurchased): array
    {
        $queue = [];
        for ($i = 1; $i < $playerCount; $i++) {
            $seat = ($activeSeat + $i) % $playerCount;
            if (! in_array($seat, $alreadyPurchased, true)) $queue[] = $seat;
        }
        return $queue;
    }
}