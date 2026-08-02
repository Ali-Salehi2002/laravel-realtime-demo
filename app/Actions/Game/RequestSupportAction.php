<?php

namespace App\Actions\Game;

use App\Actions\Game\Contracts\GameAction;
use App\Exceptions\GameActionException;
use App\Models\Game;
use App\Models\GameSeat;
use App\Support\Game\Abilities\PassiveModifiers;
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

        $races = array_values(array_filter([$input['race'] ?? null, $input['second_race'] ?? null]));
        $hasAlchemist = PassiveModifiers::hasFreeLord($game->state, $seat->seat_index, 'alchemist');

        if (empty($races)) throw new GameActionException('Choose at least one race.');
        if (! $hasAlchemist && count($races) > 1) throw new GameActionException('You may only take one Council stack.');
        if (count($races) > 2) throw new GameActionException('You may take at most two Council stacks.');
        if (count($races) !== count(array_unique($races))) throw new GameActionException('Choose two different races.');

        foreach ($races as $race) {
            if (! in_array($race, self::RACES, true)) throw new GameActionException('Invalid race.');
            if (count($game->state['board']['council'][$race] ?? []) === 0) throw new GameActionException('That Council stack is empty.');
        }
    }

    public function apply(Game $game, GameSeat $seat, array $input): array
    {
        $state = $game->state;
        $races = array_values(array_filter([$input['race'] ?? null, $input['second_race'] ?? null]));

        $private = $seat->private_state;
        $totalTaken = 0;
        foreach ($races as $race) {
            foreach ($state['board']['council'][$race] as $card) {
                $private['hand'][] = CardId::tag($card);
                $totalTaken++;
            }
            $state['board']['council'][$race] = [];
        }
        $seat->update(['private_state' => $private]);

        $game->state = $state;
        TurnEngine::endAction($game, $seat->seat_index);

        return ['type' => 'support_requested', 'payload' => ['seat_index' => $seat->seat_index, 'races' => $races, 'count' => $totalTaken]];
    }
}