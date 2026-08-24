<?php

namespace App\Actions\Game;

use App\Actions\Game\Contracts\GameAction;
use App\Exceptions\GameActionException;
use App\Models\Game;
use App\Models\GameSeat;
use App\Support\Game\Abilities\AbilityRegistry;
use App\Support\Game\Abilities\PassiveModifiers;
use App\Support\Game\CardId;
use App\Support\Game\ExplorationEngine;

class ExploreBuyAction implements GameAction
{
    public function authorize(Game $game, GameSeat $seat, array $input): void
    {
        $pending = $game->state['pending'] ?? null;
        if (! $pending || $pending['type'] !== 'ally_buy_offer') throw new GameActionException('No Ally is currently being offered.');
        if ($pending['payload']['current_seat'] !== $seat->seat_index) throw new GameActionException('It is not your turn to respond.');

        $seatPublic = collect($game->state['seats_public'])->firstWhere('seat_index', $seat->seat_index);
        if ($seatPublic['pearls'] < $pending['payload']['price']) throw new GameActionException('Not enough Pearls.');
    }

    public function apply(Game $game, GameSeat $seat, array $input): array
    {
        $state = $game->state;
        $pending = $state['pending'];
        $price = $pending['payload']['price'];
        $cardIndex = $pending['payload']['card_index'];
        $activeSeat = $state['turn']['active_seat'];
        $card = $state['board']['exploration_track'][$cardIndex]['card'];

        foreach ($state['seats_public'] as &$sp) {
            if ($sp['seat_index'] === $seat->seat_index) $sp['pearls'] -= $price;
            if ($sp['seat_index'] === $activeSeat) $sp['pearls'] += $price;
        }
        unset($sp);

        array_splice($state['board']['exploration_track'], $cardIndex, 1);

        $private = $seat->private_state;
        $private['hand'][] = CardId::tag($card);
        $seat->update(['private_state' => $private]);

        $state['turn']['purchases_this_turn'][] = $seat->seat_index;
        $state['turn']['current_price'] += 1;
        $state['pending'] = null;

        $handCount = count($private['hand']);
        $commanderActive = PassiveModifiers::anyOtherSeatHasFreeLord($state, $seat->seat_index, 'commander');
        if ($commanderActive && ! AbilityRegistry::isImmuneToMilitary($state, $seat->seat_index) && $handCount > 6) {
            $state['pending'] = [
                'type' => 'multi_seat_discard',
                'payload' => [
                    'ability_code' => 'opponents_hand_limit_immediate',
                    'actor_seat' => $activeSeat,
                    'queue' => [[
                        'seat_index' => $seat->seat_index,
                        'discard_count' => $handCount - 6,
                    ]],
                    'resume_exploration_after_discard' => true,
                ],
            ];
        } else {
            ExplorationEngine::revealNextCard($state, $activeSeat, $game->player_count);
        }
        $game->state = $state;

        return ['type' => 'ally_bought', 'payload' => ['buyer_seat' => $seat->seat_index, 'price' => $price, 'card' => $card]];
    }
}
