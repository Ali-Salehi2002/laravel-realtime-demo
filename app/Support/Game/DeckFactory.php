<?php

namespace App\Support\Game;

class DeckFactory
{
    private const RACES = ['octopus', 'crab', 'seahorse', 'jellyfish', 'nautilus'];
    private const VALUE_COUNTS = [1 => 4, 2 => 3, 3 => 3, 4 => 2, 5 => 1]; // 13 per race = 65 total
    private const MONSTER_CARD_COUNT = 6;                                  // 65 + 6 = 71
    private const MONSTER_TOKENS = [2 => 9, 3 => 9, 4 => 2];               // 20 total

    public static function buildExplorationDeck(): array
    {
        $cards = [];
        foreach (self::RACES as $race) {
            foreach (self::VALUE_COUNTS as $value => $count) {
                for ($i = 0; $i < $count; $i++) {
                    $cards[] = ['type' => 'ally', 'race' => $race, 'value' => $value];
                }
            }
        }
        for ($i = 0; $i < self::MONSTER_CARD_COUNT; $i++) {
            $cards[] = ['type' => 'monster'];
        }
        shuffle($cards);
        return $cards;
    }

    public static function buildMonsterTokenBag(): array
    {
        $tokens = [];
        foreach (self::MONSTER_TOKENS as $value => $count) {
            for ($i = 0; $i < $count; $i++) $tokens[] = $value;
        }
        shuffle($tokens);
        return $tokens;
    }
}