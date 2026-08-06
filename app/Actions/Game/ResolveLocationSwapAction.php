<?php

namespace App\Actions\Game;

use App\Actions\Game\Contracts\GameAction;
use App\Exceptions\GameActionException;
use App\Models\Game;
use App\Models\GameSeat;
use App\Support\Game\LocationControl;
use App\Support\Game\TurnEngine;

class ResolveLocationSwapAction implements GameAction
{
    public function authorize(Game $game, GameSeat $seat, array $input): void
    {
        $pending = $game->state['pending'] ?? null;
        if (! $pending || $pending['type'] !== 'location_swap_choice') {
            throw new GameActionException('No location swap is pending.');
        }
        if ($pending['payload']['actor_seat'] !== $seat->seat_index) {
            throw new GameActionException('This choice is not yours to make.');
        }
    }

    public function apply(Game $game, GameSeat $seat, array $input): array
    {
        $state = $game->state;
        $replacement = LocationControl::resolveSelectedSlug($state, 'black_chimney');

        foreach ($state['seats_public'] as &$sp) {
            if ($sp['seat_index'] === $seat->seat_index) {
                $idx = array_search('black_chimney', $sp['controlled_locations'], true);
                if ($idx !== false) {
                    array_splice($sp['controlled_locations'], $idx, 1);
                    $sp['controlled_locations'][] = $replacement;
                }
            }
        }
        unset($sp);

        $state['pending'] = null;
        $game->state = $state;
        TurnEngine::endAction($game, $seat->seat_index);

        return ['type' => 'location_swap_resolved', 'payload' => ['seat_index' => $seat->seat_index, 'swapped' => true]];
    }
}
