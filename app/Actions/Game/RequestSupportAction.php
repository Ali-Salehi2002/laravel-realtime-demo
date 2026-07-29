<?php

namespace App\Actions\Game;

use App\Actions\Game\Contracts\GameAction;
use App\Exceptions\GameActionException;
use App\Models\Game;
use App\Models\GameSeat;
use App\Support\Game\CardId;
use App\Support\Game\TurnEngine;

class RequestSupportAction implements GameAction
{
    private const RACES = ['octopus', 'crab', 'seahorse', 'jellyfish', 'nautilus'];

    public function authorize(Game $game, GameSeat $seat, array $input): void
    {
        if ($game->status !== 'active') throw new GameActionException('Game is not active.');
        if ($game->state['turn']['active_seat'] !== $seat->seat_index) throw new GameActionException('It is not your turn.');
        if ($game->state['turn']['phase'] !== 'plot_at_court') throw new GameActionException('You have already taken your action this turn.');

        $race = $input['race'] ?? null;
        if (! in_array($race, self::RACES, true)) throw new GameActionException('Invalid race.');

        $stack = $game->state['board']['council'][$race] ?? [];
        if (count($stack) === 0) throw new GameActionException('That Council stack is empty.');
    }

    public function apply(Game $game, GameSeat $seat, array $input): array
    {
        $state = $game->state;
        $race = $input['race'];
        $cards = $state['board']['council'][$race];
        $state['board']['council'][$race] = [];

        $private = $seat->private_state;
        foreach ($cards as $card) {
            $private['hand'][] = CardId::tag($card); // Council cards never had an instance id — tag now, same as any card entering a hand
        }
        $seat->update(['private_state' => $private]);

        $game->state = $state;
        TurnEngine::endAction($game, $seat->seat_index);

        return ['type' => 'support_requested', 'payload' => [
            'seat_index' => $seat->seat_index,
            'race' => $race,
            'count' => count($cards),
        ]];
    }
}