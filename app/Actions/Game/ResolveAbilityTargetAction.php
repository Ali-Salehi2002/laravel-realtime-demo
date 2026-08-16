<?php

namespace App\Actions\Game;

use App\Actions\Game\Contracts\GameAction;
use App\Exceptions\GameActionException;
use App\Models\Game;
use App\Models\GameSeat;
use App\Support\Game\Abilities\TargetedAbilityRegistry;
use App\Support\Game\TurnEngine;

class ResolveAbilityTargetAction implements GameAction
{
    public function authorize(Game $game, GameSeat $seat, array $input): void
    {
        $pending = $game->state['pending'] ?? null;
        if (! $pending || $pending['type'] !== 'ability_target_choice') throw new GameActionException('No ability target choice is pending.');
        if ($pending['payload']['actor_seat'] !== $seat->seat_index) throw new GameActionException('This choice is not yours to make.');
    }

    public function apply(Game $game, GameSeat $seat, array $input): array
    {
        $state = $game->state;
        $payload = $state['pending']['payload'];
        $state['pending'] = null;
        TargetedAbilityRegistry::resolve($payload['ability_code'])->resolve($state, $payload, $input, $game);

        $game->state = $state;
        if ($state['pending'] === null) {
            TurnEngine::endAction($game, $seat->seat_index);
        }

        return ['type' => 'ability_target_resolved', 'payload' => ['seat_index' => $seat->seat_index, 'ability_code' => $payload['ability_code']]];
    }
}
