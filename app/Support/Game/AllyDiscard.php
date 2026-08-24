<?php

namespace App\Support\Game;

use LogicException;

final class AllyDiscard
{
    /**
     * Return an Ally to the Exploration discard pile.
     *
     * Cards gain temporary IDs while they are in a player's hand. Those IDs
     * must not follow them back into the shared deck when the pile is shuffled.
     */
    public static function add(array &$state, array $card): void
    {
        if (($card['type'] ?? 'ally') !== 'ally') {
            throw new LogicException('Only Ally cards may be returned through the Ally discard helper.');
        }

        unset($card['id']);
        $card['type'] = 'ally';

        $state['board']['exploration_discard'] ??= [];
        $state['board']['exploration_discard'][] = $card;
    }

    public static function addMany(array &$state, iterable $cards): void
    {
        foreach ($cards as $card) {
            self::add($state, $card);
        }
    }
}
