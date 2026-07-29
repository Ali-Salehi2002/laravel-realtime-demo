<?php

namespace App\Actions\Game;

use App\Actions\Game\Contracts\GameAction;
use App\Exceptions\GameActionException;
use App\Models\Game;
use App\Models\GameSeat;
use App\Support\Game\Abilities\AbilityRegistry;
use App\Support\Game\TurnEngine;

class ControlLocationAction implements GameAction
{
    public function authorize(Game $game, GameSeat $seat, array $input): void
    {
        if ($game->state['turn']['active_seat'] !== $seat->seat_index) throw new GameActionException('It is not your turn.');
        if ($game->state['turn']['phase'] !== 'must_control_location') throw new GameActionException('You are not required to control a Location right now.');
        if (empty($game->state['board']['available_locations'])) throw new GameActionException('No Location is currently available.');

        $sp = collect($game->state['seats_public'])->firstWhere('seat_index', $seat->seat_index);
        $freeLords = collect($sp['recruited_lords'])->where('status', 'free');

        if ($freeLords->isNotEmpty()) {
            $lordInstanceId = $input['cover_lord_instance_id'] ?? null;
            if ($lordInstanceId === null || ! $freeLords->pluck('instance_id')->contains($lordInstanceId)) {
                throw new GameActionException('You must choose one of your free Lords to cover with this Location.');
            }
        }
        // No free Lords at all → falls through uncovered. Genuine edge case, see note below.
    }

    public function apply(Game $game, GameSeat $seat, array $input): array
    {
        $state = $game->state;
        $locationSlug = array_shift($state['board']['available_locations']);
        $coverLordId = $input['cover_lord_instance_id'] ?? null;

        foreach ($state['seats_public'] as &$sp) {
            if ($sp['seat_index'] === $seat->seat_index) {
                $sp['keys_held'] -= 3;
                $sp['controlled_locations'][] = $locationSlug;
                if ($coverLordId !== null) {
                    foreach ($sp['recruited_lords'] as &$rl) {
                        if ($rl['instance_id'] === $coverLordId) $rl['status'] = 'covered';
                    }
                    unset($rl);
                }
            }
        }
        unset($sp);

        if ($coverLordId !== null) {
            AbilityRegistry::voidArmedAbilities($state, $coverLordId); // covered = power stops, same as disabled
        }

        // app/Actions/Game/ControlLocationAction.php — replace the tail of apply(), after the cover-lord block
        if (count($state['board']['location_deck']) > 0) {
            $state['board']['available_locations'][] = array_shift($state['board']['location_deck']);
        }

        if ($locationSlug === 'black_chimney') {
            $state['pending'] = [
                'type' => 'location_swap_choice',
                'payload' => ['actor_seat' => $seat->seat_index],
            ];
            $game->state = $state;
            return ['type' => 'location_controlled', 'payload' => [
                'seat_index' => $seat->seat_index,
                'location_slug' => $locationSlug,
                'covered_lord_instance_id' => $coverLordId,
            ]];
            // turn intentionally stays put — ResolveLocationSwapAction finishes it
        }

        $game->state = $state;
        TurnEngine::endAction($game, $seat->seat_index);

        return ['type' => 'location_controlled', 'payload' => [
            'seat_index' => $seat->seat_index,
            'location_slug' => $locationSlug,
            'covered_lord_instance_id' => $coverLordId,
        ]];
    }
}