<?php

namespace App\Support\Game\Abilities;
use App\Exceptions\GameActionException;
use App\Models\Game;
use App\Support\Game\CardId;

class ApprenticeTakeCouncilResolver implements TargetedAbilityResolver
{
    private const RACES = ['octopus', 'crab', 'seahorse', 'jellyfish', 'nautilus'];

    public function computePending(array &$state, string $sourceLordInstanceId, int $actorSeat, array $params): ?array
    {
        $eligible = collect(self::RACES)->filter(fn ($race) => count($state['board']['council'][$race] ?? []) > 0)->values()->all();
        return empty($eligible) ? null : ['ability_code' => 'take_council_stack_to_hand', 'actor_seat' => $actorSeat, 'eligible_races' => $eligible];
    }

    public function resolve(array &$state, array $pendingPayload, array $input, Game $game): void
    {
        $race = $input['race'] ?? null;
        if ($race === null) return; // actor may decline
        if (! in_array($race, $pendingPayload['eligible_races'], true)) throw new GameActionException('Invalid race.');

        $cards = $state['board']['council'][$race];
        $state['board']['council'][$race] = [];

        $seat = $game->seats()->where('seat_index', $pendingPayload['actor_seat'])->first();
        $private = $seat->private_state;
        foreach ($cards as $card) $private['hand'][] = CardId::tag($card);
        $seat->update(['private_state' => $private]);
    }
}