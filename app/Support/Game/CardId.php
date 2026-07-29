<?php

namespace App\Support\Game;
use Illuminate\Support\Str;

class CardId
{
    public static function tag(array $card): array
    {
        $card['id'] = (string) Str::uuid();
        return $card;
    }
}