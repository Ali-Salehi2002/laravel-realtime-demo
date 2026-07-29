<?php

namespace App\Actions\Game;

use App\Actions\Game\Contracts\GameAction;
use App\Exceptions\GameActionException;
use App\Models\Game;
use App\Models\GameSeat;
use App\Support\Game\TurnEngine;

class ControlLocationAction implements GameAction
{
    public function authorize(Game $game, GameSeat $seat, array $input): void
    {
        if ($game->state['turn']['active_seat'] !== $seat->seat_index) throw new GameActionException('It is not your turn.');
        if ($game->state['turn']['phase'] !== 'must_control_location') throw new GameActionException('You are not required to control a Location right now.');
        if (empty($game->state['board']['available_locations'])) throw new GameActionException('No Location is currently available.');
    }

    public function apply(Game $game, GameSeat $seat, array $input): array
    {
        $state = $game->state;
        $locationSlug = array_shift($state['board']['available_locations']);

        foreach ($state['seats_public'] as &$sp) {
            if ($sp['seat_index'] === $seat->seat_index) {
                $sp['keys_held'] -= 3;
                $sp['controlled_locations'][] = $locationSlug;
            }
        }
        unset($sp);

        if (count($state['board']['location_deck']) > 0) {
            $state['board']['available_locations'][] = array_shift($state['board']['location_deck']);
        }

        TurnEngine::endAction($state, $seat->seat_index, $game->player_count); // re-checks in case >=6 Keys somehow
        $game->state = $state;

        return ['type' => 'location_controlled', 'payload' => ['seat_index' => $seat->seat_index, 'location_slug' => $locationSlug]];
    }
}