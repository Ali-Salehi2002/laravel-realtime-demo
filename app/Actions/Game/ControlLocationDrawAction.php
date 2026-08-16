<?php

namespace App\Actions\Game;

use App\Actions\Game\Contracts\GameAction;
use App\Exceptions\GameActionException;
use App\Models\Game;
use App\Models\GameSeat;

class ControlLocationDrawAction implements GameAction
{
    public function authorize(Game $game, GameSeat $seat, array $input): void
    {
        if ($game->state['turn']['active_seat'] !== $seat->seat_index) {
            throw new GameActionException('It is not your turn.');
        }
        if ($game->state['turn']['phase'] !== 'must_control_location') {
            throw new GameActionException('You are not required to control a Location right now.');
        }
        if ($game->state['turn']['location_draw_used'] ?? false) {
            throw new GameActionException('You have already drawn tiles for this choice.');
        }

        $n = $input['draw_count'] ?? null;
        if (! is_int($n) || $n < 1 || $n > 4) {
            throw new GameActionException('You must draw between 1 and 4 tiles.');
        }
        $remaining = count($game->state['board']['location_deck']);
        if ($remaining === 0) {
            throw new GameActionException('The Location deck is empty.');
        }
        if ($n > $remaining) {
            throw new GameActionException("Only {$remaining} Location tiles remain.");
        }
    }

    public function apply(Game $game, GameSeat $seat, array $input): array
    {
        $state = $game->state;
        $n = $input['draw_count'];

        $drawn = array_splice($state['board']['location_deck'], 0, $n);
        array_push($state['board']['available_locations'], ...$drawn);
        $state['turn']['location_draw_used'] = true;
        $state['turn']['location_choice_mode'] = 'drawn';
        $state['turn']['location_choice_slugs'] = $drawn;

        $game->state = $state;

        return ['type' => 'locations_drawn', 'payload' => ['seat_index' => $seat->seat_index, 'count' => $n, 'location_slugs' => $drawn]];
    }
}
