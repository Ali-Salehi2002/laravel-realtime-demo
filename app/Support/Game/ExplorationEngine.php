<?php

namespace App\Support\Game;

use App\Models\Game;
use App\Support\Game\Abilities\PassiveModifiers;

class ExplorationEngine
{
    public const TRACK_CAPACITY = 7;

    public const FINAL_THREAT_POSITION = 6;

    /** Reshuffles the discard pile into a fresh deck if the deck is empty and there's something to recycle. */
    public static function ensureDeckNotEmpty(array &$state): bool
    {
        if (count($state['board']['exploration_deck']) > 0) return true;
        if (empty($state['board']['exploration_discard'])) return false;

        $state['board']['exploration_deck'] = $state['board']['exploration_discard'];
        shuffle($state['board']['exploration_deck']);
        $state['board']['exploration_discard'] = [];
        return true;
    }

    public static function revealNextCard(array &$state, int $activeSeat, int $playerCount): array
    {
        self::ensureDeckNotEmpty($state);

        $card = array_shift($state['board']['exploration_deck']);
        if ($card === null) {
            throw new \RuntimeException('Exploration deck and discard pile are both empty.');
        }

        // Recycle immediately after the final card is drawn so the public board
        // never sits at "deck 0 / discard N" between exploration actions.
        self::ensureDeckNotEmpty($state);

        $state['board']['exploration_track'][] = ['card' => $card, 'status' => 'revealed'];
        $lastIndex = count($state['board']['exploration_track']) - 1;
        $trackFull = count($state['board']['exploration_track']) >= self::TRACK_CAPACITY;

        if ($card['type'] === 'ally') {
            $queue = self::buyerQueue(
                $activeSeat, $playerCount, $state['turn']['purchases_this_turn'],
                $state['seats_public'], $state['turn']['current_price']
            );

            if (empty($queue)) {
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
                        'track_full' => $trackFull,
                    ],
                ];
            }
        } else {
            $state['pending'] = null;
            $threatTrackFull = ($state['board']['threat_track_position'] ?? 1) >= self::FINAL_THREAT_POSITION;
            $state['turn']['forced_fight'] = $trackFull || $threatTrackFull;
        }

        return ['card' => $card, 'track_full' => $trackFull];
    }

    public static function sweepAndAdvanceTurn(Game $game, int $actingSeat): void
    {
        $state = $game->state;
        $sweptRaces = [];

        foreach ($state['board']['exploration_track'] as $entry) {
            if ($entry['card']['type'] === 'ally') {
                $race = $entry['card']['race'];
                $state['board']['council'][$race][] = $entry['card'];
                $sweptRaces[$race] = true;
            } elseif ($entry['card']['type'] === 'monster') {
                // Declined monster, never fought — recycles into the discard pile, same as a fought one.
                $state['board']['exploration_discard'][] = $entry['card'];
            }
        }
        $state['board']['exploration_track'] = [];

        $distinctRaceCount = count($sweptRaces);
        if ($distinctRaceCount > 0 && PassiveModifiers::hasFreeLord($state, $actingSeat, 'harbormaster')) {
            foreach ($state['seats_public'] as &$sp) {
                if ($sp['seat_index'] === $actingSeat) $sp['pearls'] += $distinctRaceCount;
            }
            unset($sp);
        }

        $game->state = $state;
        TurnEngine::endAction($game, $actingSeat);
    }

    private static function buyerQueue(int $activeSeat, int $playerCount, array $alreadyPurchased, array $seatsPublic, int $price): array
    {
        $queue = [];
        for ($i = 1; $i < $playerCount; $i++) {
            $seat = ($activeSeat + $i) % $playerCount;
            if (in_array($seat, $alreadyPurchased, true)) continue;

            $sp = collect($seatsPublic)->firstWhere('seat_index', $seat);
            if (($sp['pearls'] ?? 0) < $price) continue;

            $queue[] = $seat;
        }
        return $queue;
    }
}
