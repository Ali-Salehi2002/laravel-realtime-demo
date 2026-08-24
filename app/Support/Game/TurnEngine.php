<?php

namespace App\Support\Game;

use App\Models\Game;
use App\Support\Game\Abilities\AbilityRegistry;
use App\Support\Game\Abilities\PassiveModifiers;

class TurnEngine
{
    public static function endAction(Game $game, int $actingSeat): string
    {
        $state = $game->state;

        // Responding to another player's action is not a turn. Keep this invariant
        // here, at the only gateway that consumes final turns and advances play.
        if (($state['turn']['active_seat'] ?? null) !== $actingSeat) {
            throw new \LogicException('Only the active seat can end a turn.');
        }

        $seatPublic = collect($state['seats_public'])->firstWhere('seat_index', $actingSeat);

        $total = KeyLedger::totalAvailable($seatPublic);
        if ($total >= 3) {
            $state['turn']['phase'] = 'must_control_location';
            $state['turn']['location_draw_used'] = false;
            $state['turn']['location_choice_mode'] = 'revealed';
            $state['turn']['location_choice_slugs'] = array_values($state['board']['available_locations'] ?? []);
            $game->state = $state;

            return 'must_control_location';
        }

        $commanderActive = PassiveModifiers::anyOtherSeatHasFreeLord($state, $actingSeat, 'commander');
        if ($commanderActive && ! AbilityRegistry::isImmuneToMilitary($state, $actingSeat)) {
            $seat = $game->seats()->where('seat_index', $actingSeat)->first();
            $handCount = count($seat->private_state['hand'] ?? []);
            if ($handCount > 6) {
                $state['pending'] = [
                    'type' => 'hand_discard_choice',
                    'payload' => ['actor_seat' => $actingSeat, 'discard_count' => $handCount - 6],
                ];
                $game->state = $state;

                return 'must_discard';
            }
        }

        if (EndGameEngine::consumeFinalTurnIfNeeded($state, $actingSeat)) {
            $game->state = $state;
            ScoringEngine::finalize($game);

            return 'finished';
        }

        self::advanceTurn($state, $game->player_count);
        $game->state = $state;

        return 'continues';
    }

    public static function advanceTurn(array &$state, int $playerCount): void
    {
        $nextFinalSeat = $state['end_game']['remaining_final_turns'][0] ?? null;
        $nextSeat = $state['turn']['extra_turn_for_seat']
            ?? ($nextFinalSeat !== null ? (int) $nextFinalSeat : null)
            ?? TurnOrder::nextSeat($state, $state['turn']['active_seat'], $playerCount);

        $state['turn'] = [
            'active_seat' => $nextSeat,
            'phase' => 'plot_at_court',
            'purchases_this_turn' => [],
            'current_price' => 1,
            'activated_this_turn' => [],
        ];

        if (PassiveModifiers::hasFreeLord($state, $nextSeat, 'proprietor')) {
            foreach ($state['seats_public'] as &$sp) {
                if ($sp['seat_index'] === $nextSeat) {
                    $sp['pearls'] += 1;
                }
            }
            unset($sp);
        }
    }
}
