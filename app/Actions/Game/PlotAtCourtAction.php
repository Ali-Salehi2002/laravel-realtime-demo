<?php

namespace App\Actions\Game;

use App\Actions\Game\Contracts\GameAction;
use App\Exceptions\GameActionException;
use App\Models\Game;
use App\Models\GameSeat;

class PlotAtCourtAction implements GameAction
{
    public function authorize(Game $game, GameSeat $seat, array $input): void
    {
        if ($game->status !== 'active') {
            throw new GameActionException('Game is not active.');
        }
        if ($game->state['turn']['active_seat'] !== $seat->seat_index) {
            throw new GameActionException('It is not your turn.');
        }
        if ($game->state['turn']['phase'] !== 'plot_at_court') {
            throw new GameActionException('You can only plot at court at the start of your turn.');
        }
        if (count($game->state['board']['court']) >= 6) {
            throw new GameActionException('The Court is full.');
        }
        if (count($game->state['board']['lord_deck']) === 0) {
            throw new GameActionException('The Lord deck is empty.');
        }

        $seatPublic = collect($game->state['seats_public'])->firstWhere('seat_index', $seat->seat_index);
        if ($seatPublic['pearls'] < 1) {
            throw new GameActionException('Not enough Pearls.');
        }
    }

    public function apply(Game $game, GameSeat $seat, array $input): array
    {
        $state = $game->state;

        $lordSlug = array_shift($state['board']['lord_deck']);
        $state['board']['court'][] = $lordSlug;

        foreach ($state['seats_public'] as &$sp) {
            if ($sp['seat_index'] === $seat->seat_index) {
                $sp['pearls'] -= 1;
            }
        }
        unset($sp);

        $game->state = $state;

        return [
            'type' => 'plot_at_court',
            'payload' => ['seat_index' => $seat->seat_index, 'lord_revealed' => $lordSlug],
        ];
    }
}