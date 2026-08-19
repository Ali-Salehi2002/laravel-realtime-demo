<?php

namespace App\Support\Game\Abilities;

use App\Exceptions\GameActionException;
use App\Models\Game;
use App\Support\Game\LocationControl;

class DrawAndChooseLocationResolver implements TargetedAbilityResolver
{
    public function computePending(array &$state, string $sourceLordInstanceId, int $actorSeat, array $params): ?array
    {
        $drawSource = 'deck';
        $drawCount = min($params['draw_count'], count($state['board']['location_deck']));

        if ($drawCount > 0) {
            $drawn = array_splice($state['board']['location_deck'], 0, $drawCount);
        } else {
            $drawSource = 'revealed';
            $eligibleRevealed = array_values(array_filter(
                $state['board']['available_locations'] ?? [],
                fn ($slug): bool => is_string($slug) && $slug !== 'black_chimney',
            ));
            $drawCount = min($params['draw_count'], count($eligibleRevealed));

            if ($drawCount > 0) {
                shuffle($eligibleRevealed);
                $drawn = array_slice($eligibleRevealed, 0, $drawCount);
            }
        }

        if ($drawCount === 0) {
            return null;
        }

        $pending = [
            'ability_code' => 'draw_and_take_location',
            'actor_seat' => $actorSeat,
            'source_lord_instance_id' => $sourceLordInstanceId,
            'drawn' => $drawn,
            'draw_source' => $drawSource,
        ];

        if (count($drawn) === 1) {
            $pending['auto_resolve_input'] = ['chosen_location_slug' => $drawn[0]];
        }

        return $pending;
    }

    public function resolve(array &$state, array $pendingPayload, array $input, Game $game): void
    {
        $chosen = $input['chosen_location_slug'] ?? null;
        if ($chosen === null || ! in_array($chosen, $pendingPayload['drawn'], true)) {
            throw new GameActionException('Invalid selection.');
        }

        $drawSource = $pendingPayload['draw_source'] ?? 'deck';
        $chosenRevealedIndex = null;
        if ($drawSource === 'revealed') {
            $chosenRevealedIndex = array_search($chosen, $state['board']['available_locations'], true);
            if ($chosenRevealedIndex === false) {
                throw new GameActionException('Selected revealed Location is no longer available.');
            }
        }

        $controlledSlug = LocationControl::resolveSelectedSlug($state, $chosen);
        LocationControl::addToSeat($state, $pendingPayload['actor_seat'], $controlledSlug);
        if (isset($pendingPayload['source_lord_instance_id'])) {
            LocationControl::coverLords(
                $state,
                $pendingPayload['actor_seat'],
                [$pendingPayload['source_lord_instance_id']],
                $controlledSlug,
            );
        }

        if ($drawSource === 'revealed') {
            array_splice($state['board']['available_locations'], $chosenRevealedIndex, 1);
        } else {
            $leftover = array_values(array_diff($pendingPayload['drawn'], [$chosen]));
            array_push($state['board']['available_locations'], ...$leftover);
        }
    }
}
