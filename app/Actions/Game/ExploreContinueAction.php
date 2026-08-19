<?php

namespace App\Actions\Game;

use App\Actions\Game\Contracts\GameAction;
use App\Exceptions\GameActionException;
use App\Models\Game;
use App\Models\GameSeat;
use App\Support\Game\ExplorationEngine;

class ExploreContinueAction implements GameAction
{
    public function authorize(Game $game, GameSeat $seat, array $input): void
    {
        if ($game->state['turn']['active_seat'] !== $seat->seat_index) throw new GameActionException('It is not your turn.');
        if ($game->state['pending'] !== null) throw new GameActionException('An Ally offer is still pending.');
        if ($game->state['turn']['forced_take'] ?? false) throw new GameActionException('Track is full — you must take this Ally.');

        $track = $game->state['board']['exploration_track'];
        $last = $track[count($track) - 1] ?? null;
        $monsterAtFinalThreatPosition = ($last['card']['type'] ?? null) === 'monster'
            && ($game->state['board']['threat_track_position'] ?? 1) >= ExplorationEngine::FINAL_THREAT_POSITION;

        if (($game->state['turn']['forced_fight'] ?? false) || $monsterAtFinalThreatPosition) {
            throw new GameActionException('You must fight this Monster.');
        }
        if (count($game->state['board']['exploration_deck']) === 0 && empty($game->state['board']['exploration_discard'])) {
            throw new GameActionException('The exploration deck is empty.');
        }
    }

    public function apply(Game $game, GameSeat $seat, array $input): array
    {
        $state = $game->state;
        $lastIndex = count($state['board']['exploration_track']) - 1;
        $last = $state['board']['exploration_track'][$lastIndex];

        if ($last['card']['type'] === 'ally') {
            $state['board']['exploration_track'][$lastIndex]['status'] = 'unsold';
        } else {
            $state['board']['threat_track_position'] = min(
                ExplorationEngine::FINAL_THREAT_POSITION,
                $state['board']['threat_track_position'] + 1,
            );
        }

        ExplorationEngine::revealNextCard($state, $seat->seat_index, $game->player_count);
        $game->state = $state;

        return ['type' => 'explore_continued', 'payload' => ['seat_index' => $seat->seat_index]];
    }
}
