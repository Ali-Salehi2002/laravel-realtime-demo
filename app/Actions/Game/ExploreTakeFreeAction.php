<?php

namespace App\Actions\Game;

use App\Actions\Game\Contracts\GameAction;
use App\Exceptions\GameActionException;
use App\Models\Game;
use App\Models\GameSeat;
use App\Support\Game\CardId;
use App\Support\Game\ExplorationEngine;

class ExploreTakeFreeAction implements GameAction
{
    public function authorize(Game $game, GameSeat $seat, array $input): void
    {
        if ($game->state['turn']['active_seat'] !== $seat->seat_index) throw new GameActionException('It is not your turn.');
        if ($game->state['pending'] !== null) throw new GameActionException('An Ally offer is still pending.');

        $track = $game->state['board']['exploration_track'];
        $last = $track[count($track) - 1] ?? null;

        if (! $last || $last['card']['type'] !== 'ally' || $last['status'] !== 'unsold') {
            throw new GameActionException('There is no unsold Ally to take.');
        }
    }

    public function apply(Game $game, GameSeat $seat, array $input): array
    {
        $state = $game->state;

        $lastIndex = count($state['board']['exploration_track']) - 1;
        array_splice($state['board']['exploration_track'], $lastIndex, 1);
        $card = $state['board']['exploration_track'][$lastIndex]['card'];
        $state['board']['exploration_track'][$lastIndex]['status'] = 'taken';

        $private = $seat->private_state;
        $private['hand'][] = CardId::tag($card);
        $seat->update(['private_state' => $private]);

        $bonusPearl = $state['turn']['forced_take'] ?? false;
        if ($bonusPearl) {
            foreach ($state['seats_public'] as &$sp) {
                if ($sp['seat_index'] === $seat->seat_index) $sp['pearls'] += 1;
            }
            unset($sp);
        }

        $game->state = $state;
        ExplorationEngine::sweepAndAdvanceTurn($game, $seat->seat_index);

        return ['type' => 'ally_taken', 'payload' => ['seat_index' => $seat->seat_index, 'card' => $card, 'bonus_pearl' => $bonusPearl]];
    }
}