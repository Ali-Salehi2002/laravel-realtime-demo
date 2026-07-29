<?php

namespace App\Actions\Game;

use App\Actions\Game\Contracts\GameAction;
use App\Exceptions\GameActionException;
use App\Models\Game;
use App\Models\GameSeat;
use App\Support\Game\ExplorationEngine;

class ExploreMonsterRewardChoiceAction implements GameAction
{
    public function authorize(Game $game, GameSeat $seat, array $input): void
    {
        $pending = $game->state['pending'] ?? null;
        if (! $pending || $pending['type'] !== 'monster_reward_choice') throw new GameActionException('No monster reward is pending.');
        if ($pending['payload']['actor_seat'] !== $seat->seat_index) throw new GameActionException('This choice is not yours to make.');
        $n = $input['num_tokens'] ?? null;
        if (! is_int($n) || $n < 0 || $n > $pending['payload']['icons']) throw new GameActionException('Invalid token/pearl split.');
    }

    public function apply(Game $game, GameSeat $seat, array $input): array
    {
        $state = $game->state;
        $icons = $state['pending']['payload']['icons'];
        $numTokens = $input['num_tokens'];
        $numPearls = $icons - $numTokens;

        foreach ($state['seats_public'] as &$sp) {
            if ($sp['seat_index'] === $seat->seat_index) {
                $sp['pearls'] += $numPearls;
                for ($i = 0; $i < $numTokens; $i++) {
                    $token = array_shift($state['board']['monster_token_bag']);
                    $state['board']['monster_tokens_drawn'][$seat->seat_index][] = $token; // sealed
                    $sp['monster_tokens_held'] += 1;
                }
            }
        }
        unset($sp);

        $state['pending'] = null;
        ExplorationEngine::sweepAndAdvanceTurn($state, $seat->seat_index, $game->player_count);
        $game->state = $state;

        return ['type' => 'monster_reward_chosen', 'payload' => ['seat_index' => $seat->seat_index, 'pearls' => $numPearls, 'tokens' => $numTokens]];
    }
}