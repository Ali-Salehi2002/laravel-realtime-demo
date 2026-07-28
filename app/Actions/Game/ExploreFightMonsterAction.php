<?php

namespace App\Actions\Game;

use App\Actions\Game\Contracts\GameAction;
use App\Exceptions\GameActionException;
use App\Models\Game;
use App\Models\GameSeat;
use App\Support\Game\ExplorationEngine;

class ExploreFightMonsterAction implements GameAction
{
    // PLACEHOLDER — real per-space rewards from your rulebook needed here, see note below.
    private const THREAT_REWARDS = [
        1 => ['pearls' => 1],
        2 => ['monster_token' => true],
        3 => ['keys' => 1],
        4 => ['pearls' => 1, 'monster_token' => true],
        5 => ['keys' => 1, 'monster_token' => true],
        6 => ['keys' => 2, 'monster_token' => true],
    ];

    public function authorize(Game $game, GameSeat $seat, array $input): void
    {
        if ($game->state['turn']['active_seat'] !== $seat->seat_index) throw new GameActionException('It is not your turn.');
        $last = end($game->state['board']['exploration_track']);
        if (! $last || $last['card']['type'] !== 'monster' || ($last['status'] ?? null) === 'fought') {
            throw new GameActionException('There is no Monster to fight.');
        }
    }

    public function apply(Game $game, GameSeat $seat, array $input): array
    {
        $state = $game->state;
        $lastIndex = count($state['board']['exploration_track']) - 1;
        $state['board']['exploration_track'][$lastIndex]['status'] = 'fought';
        $reward = self::THREAT_REWARDS[$state['board']['threat_track_position']];

        foreach ($state['seats_public'] as &$sp) {
            if ($sp['seat_index'] === $seat->seat_index) {
                $sp['pearls'] += $reward['pearls'] ?? 0;
                $sp['keys_held'] += $reward['keys'] ?? 0; // NOTE: 3+ Keys should force Control Location — not wired yet.
                if ($reward['monster_token'] ?? false) {
                    $token = array_shift($state['board']['monster_token_bag']);
                    $state['board']['monster_tokens_drawn'][$seat->seat_index][] = $token; // sealed
                    $sp['monster_tokens_held'] += 1;
                }
            }
        }
        unset($sp);

        $state['board']['threat_track_position'] = 1;
        ExplorationEngine::sweepAndAdvanceTurn($state, $game->player_count);
        $game->state = $state;

        return ['type' => 'monster_fought', 'payload' => ['seat_index' => $seat->seat_index]];
    }
}