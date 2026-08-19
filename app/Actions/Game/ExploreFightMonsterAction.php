<?php

namespace App\Actions\Game;

use App\Actions\Game\Contracts\GameAction;
use App\Exceptions\GameActionException;
use App\Models\Game;
use App\Models\GameSeat;
use App\Support\Game\Abilities\AbilityRegistry;
use App\Support\Game\ExplorationEngine;

class ExploreFightMonsterAction implements GameAction
{
    private const THREAT_REWARDS = [
        1 => ['keys' => 0, 'icons' => 1],
        2 => ['keys' => 0, 'icons' => 2],
        3 => ['keys' => 1, 'icons' => 0],
        4 => ['keys' => 1, 'icons' => 1],
        5 => ['keys' => 1, 'icons' => 2],
        6 => ['keys' => 2, 'icons' => 0],
    ];

    public function authorize(Game $game, GameSeat $seat, array $input): void
    {
        if ($game->state['turn']['active_seat'] !== $seat->seat_index) throw new GameActionException('It is not your turn.');

        $track = $game->state['board']['exploration_track'];
        $last = $track[count($track) - 1] ?? null;

        if (! $last || $last['card']['type'] !== 'monster' || ($last['status'] ?? null) === 'fought') {
            throw new GameActionException('There is no Monster to fight.');
        }
    }

    public function apply(Game $game, GameSeat $seat, array $input): array
    {
        $state = $game->state;
        $lastIndex = count($state['board']['exploration_track']) - 1;
        $bonusPearl = count($state['board']['exploration_track']) >= ExplorationEngine::TRACK_CAPACITY;
        $monsterCard = $state['board']['exploration_track'][$lastIndex]['card'];
        array_splice($state['board']['exploration_track'], $lastIndex, 1);
        $state['board']['exploration_discard'][] = $monsterCard;

        $position = $state['board']['threat_track_position'];

        // Trainer's armed effect — skipped entirely (and NOT consumed) if the fighter is
        // immune to Military-guild powers via Witch. Stays available for a future,
        // non-immune opponent's fight.
        $immune = AbilityRegistry::isImmuneToMilitary($state, $seat->seat_index);
        if (! $immune) {
            foreach ($state['armed_abilities'] as $i => $armed) {
                if ($armed['fires_on'] === 'opponent_fight_monster' && $armed['owner_seat'] !== $seat->seat_index) {
                    $position = max(1, $position + $armed['params']['space_offset']);
                    array_splice($state['armed_abilities'], $i, 1);
                    break;
                }
            }
        }

        $reward = self::THREAT_REWARDS[$position];
        foreach ($state['seats_public'] as &$sp) {
            if ($sp['seat_index'] === $seat->seat_index) {
                $sp['free_keys'] += $reward['keys'];
                if ($bonusPearl) $sp['pearls'] += 1;
            }
        }
        unset($sp);

        $state['board']['threat_track_position'] = 1;

        if ($reward['icons'] > 0) {
            $state['pending'] = [
                'type' => 'monster_reward_choice',
                'payload' => [
                    'icons' => $reward['icons'],
                    'keys' => $reward['keys'],
                    'actor_seat' => $seat->seat_index,
                ],
            ];
        }

        $game->state = $state;

        if ($reward['icons'] === 0) {
            ExplorationEngine::sweepAndAdvanceTurn($game, $seat->seat_index);
        }

        return ['type' => 'monster_fought', 'payload' => ['seat_index' => $seat->seat_index, 'reward_position' => $position, 'bonus_pearl' => $bonusPearl]];
    }
}
