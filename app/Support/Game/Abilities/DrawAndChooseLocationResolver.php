<?php

namespace App\Support\Game\Abilities;
use App\Exceptions\GameActionException;
use App\Models\Game;

class DrawAndChooseLocationResolver implements TargetedAbilityResolver
{
    public function computePending(array &$state, string $sourceLordInstanceId, int $actorSeat, array $params): ?array
    {
        $drawCount = min($params['draw_count'], count($state['board']['location_deck']));
        if ($drawCount === 0) return null;

        $drawn = array_splice($state['board']['location_deck'], 0, $drawCount); // the actual reveal — a real mutation

        return ['ability_code' => 'draw_and_take_location', 'actor_seat' => $actorSeat, 'drawn' => $drawn];
    }

    public function resolve(array &$state, array $pendingPayload, array $input, Game $game): void
    {
        $chosen = $input['chosen_location_slug'] ?? null;
        if ($chosen === null || ! in_array($chosen, $pendingPayload['drawn'], true)) {
            throw new GameActionException('Invalid selection.');
        }

        foreach ($state['seats_public'] as &$sp) {
            if ($sp['seat_index'] === $pendingPayload['actor_seat']) $sp['controlled_locations'][] = $chosen;
        }
        unset($sp);

        $leftover = array_values(array_diff($pendingPayload['drawn'], [$chosen]));
        array_push($state['board']['available_locations'], ...$leftover);

        if ($chosen === 'black_chimney') {
            $state['pending'] = ['type' => 'location_swap_choice', 'payload' => ['actor_seat' => $pendingPayload['actor_seat']]];
        }
    }
}