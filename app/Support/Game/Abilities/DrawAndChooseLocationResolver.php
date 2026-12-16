<?php

namespace App\Support\Game\Abilities;

use App\Exceptions\GameActionException;
use App\Models\Game;
use App\Support\Game\LocationControl;

class DrawAndChooseLocationResolver implements TargetedAbilityResolver
{
    public function computePending(array &$state, string $sourceLordInstanceId, int $actorSeat, array $params): ?array
    {
        $drawCount = $params['draw_count'];
        $drawnFromDeck = array_splice($state['board']['location_deck'], 0, $drawCount);

        // Black Chimney needs a face-down tile for its immediate replacement.
        if ($state['board']['location_deck'] === [] && in_array('black_chimney', $drawnFromDeck, true)) {
            $state['board']['location_deck'][] = 'black_chimney';
            $drawnFromDeck = array_values(array_diff($drawnFromDeck, ['black_chimney']));
        }

        $revealedChoices = [];
        $remainingChoices = $drawCount - count($drawnFromDeck);
        if ($remainingChoices > 0) {
            $eligibleRevealed = array_values(array_filter(
                $state['board']['available_locations'] ?? [],
                fn ($slug): bool => is_string($slug) && $slug !== 'black_chimney',
            ));
            shuffle($eligibleRevealed);
            $revealedChoices = array_slice($eligibleRevealed, 0, $remainingChoices);
        }

        $drawn = [...$drawnFromDeck, ...$revealedChoices];
        if ($drawn === []) {
            return null;
        }

        $pending = [
            'ability_code' => 'draw_and_take_location',
            'actor_seat' => $actorSeat,
            'source_lord_instance_id' => $sourceLordInstanceId,
            'drawn' => $drawn,
            'drawn_from_deck' => $drawnFromDeck,
            'draw_source' => match (true) {
                $drawnFromDeck === [] => 'revealed',
                $revealedChoices === [] => 'deck',
                default => 'mixed',
            },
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

        $drawnFromDeck = $pendingPayload['drawn_from_deck']
            ?? (($pendingPayload['draw_source'] ?? 'deck') === 'revealed' ? [] : $pendingPayload['drawn']);
        $chosenRevealedIndex = null;
        if (! in_array($chosen, $drawnFromDeck, true)) {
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

        if ($chosenRevealedIndex !== null) {
            array_splice($state['board']['available_locations'], $chosenRevealedIndex, 1);
        }

        $leftover = array_diff($drawnFromDeck, [$chosen]);
        array_push($state['board']['available_locations'], ...$leftover);
    }
}
