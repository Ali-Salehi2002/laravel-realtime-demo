<?php

namespace App\Support\Game;

class PublicStateSerializer
{
    public static function forBroadcast(array $state): array
    {
        $board = $state['board'];

        $board['lord_deck_count'] = count($board['lord_deck']);
        $board['exploration_deck_count'] = count($board['exploration_deck']);
        $board['location_deck_count'] = count($board['location_deck']);
        $board['council'] = array_map('count', $board['council']); // counts only, not the cards

        unset(
            $board['lord_deck'],
            $board['exploration_deck'],
            $board['location_deck'],
            $board['monster_token_bag'],      // sealed, never leaves the server
            $board['monster_tokens_drawn'],   // sealed, even from the owner — reflected only via seats_public counts
        );

        return [
            'board' => $board,
            'turn' => $state['turn'],
            'armed_abilities' => $state['armed_abilities'],
            'pending' => $state['pending'],
            'seats_public' => $state['seats_public'],
            'final_scores' => $state['final_scores'] ?? null,
            'winner_seat' => $state['winner_seat'] ?? null,
        ];
    }
}