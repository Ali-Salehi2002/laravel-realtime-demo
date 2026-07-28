<?php

namespace App\Support\Game;

class ExplorationEngine
{
    public static function revealNextCard(array &$state, int $activeSeat, int $playerCount): array
    {
        $card = array_shift($state['board']['exploration_deck']);
        if ($card === null) {
            throw new \RuntimeException('Exploration deck is empty.');
        }

        $state['board']['exploration_track'][] = ['card' => $card, 'status' => 'revealed'];
        $trackFull = count($state['board']['exploration_track']) >= 7;

        if ($card['type'] === 'ally') {
            $queue = self::buyerQueue($activeSeat, $playerCount, $state['turn']['purchases_this_turn']);

            if ($trackFull || empty($queue)) {
                $state['pending'] = null;
                $state['turn']['forced_take'] = $trackFull;
            } else {
                $state['pending'] = [
                    'type' => 'ally_buy_offer',
                    'payload' => [
                        'card_index' => count($state['board']['exploration_track']) - 1,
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

    public static function sweepAndAdvanceTurn(array &$state, int $playerCount): void
    {
        foreach ($state['board']['exploration_track'] as $entry) {
            if ($entry['card']['type'] === 'ally' && $entry['status'] === 'revealed') {
                $state['board']['council'][$entry['card']['race']][] = $entry['card'];
            }
        }
        $state['board']['exploration_track'] = [];
        $state['turn'] = [
            'active_seat' => ($state['turn']['active_seat'] + 1) % $playerCount,
            'phase' => 'plot_at_court',
            'purchases_this_turn' => [],
            'current_price' => 1,
        ];
        // TODO, next handlers: 12-Ally hand limit, end-game trigger (7th Lord /
        // Court can't refill), and the "3 Keys → must Control a Location" interrupt
        // are intentionally not enforced yet.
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