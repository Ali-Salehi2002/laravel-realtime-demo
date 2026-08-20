<?php

namespace App\Support\Game;

class PublicStateSerializer
{
    public static function forBroadcast(array $state): array
    {
        $board = $state['board'];

        $board['lord_deck_count'] = count($board['lord_deck'] ?? []);
        $explorationDeckCount = count($board['exploration_deck'] ?? []);
        $explorationDiscardCount = count($board['exploration_discard'] ?? []);

        // Self-heal the public counters for games saved before immediate recycling
        // was introduced. The next gameplay action persists the recycled deck.
        if ($explorationDeckCount === 0 && $explorationDiscardCount > 0) {
            $explorationDeckCount = $explorationDiscardCount;
            $explorationDiscardCount = 0;
        }

        $board['exploration_deck_count'] = $explorationDeckCount;
        $board['location_deck_count'] = count($board['location_deck'] ?? []);
        $board['council'] = array_map('count', $board['council'] ?? []); // counts only, not the cards
        // Games started before the discard pile was introduced do not have this key.
        $board['exploration_discard_count'] = $explorationDiscardCount;

        unset(
            $board['lord_deck'],
            $board['exploration_deck'],
            $board['exploration_discard'],
            $board['location_deck'],
            $board['monster_token_bag'],
            $board['monster_tokens_drawn'],
        );

        return [
            'board' => $board,
            'turn_order' => $state['turn_order'] ?? null,
            'turn' => $state['turn'],
            'armed_abilities' => $state['armed_abilities'],
            'pending' => $state['pending'],
            'seats_public' => $state['seats_public'],
            'final_scores' => $state['final_scores'] ?? null,
            'winner_seat' => $state['winner_seat'] ?? null,
            'end_game' => $state['end_game'] ?? null,
            'settings' => $state['settings'] ?? [],
            'undo_request' => $state['undo_request'] ?? null,
            'undo_steps_available' => $state['undo_steps_available'] ?? null,
        ];
    }
}
