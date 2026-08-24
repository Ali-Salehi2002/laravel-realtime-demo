<?php

namespace App\Actions\Game;

use App\Actions\Game\Contracts\GameAction;
use App\Exceptions\GameActionException;
use App\Models\Game;
use App\Models\GameSeat;

class DonatePearlAction implements GameAction
{
    private const TURN_MARKER = 'pearl_donation';

    public function authorize(Game $game, GameSeat $seat, array $input): void
    {
        if (! ($game->state['settings']['enable_pearl_donations'] ?? false)) {
            throw new GameActionException('Pearl donations are disabled for this game.');
        }
        if ($game->status !== 'active') {
            throw new GameActionException('Game is not active.');
        }
        if (($game->state['turn']['active_seat'] ?? null) !== $seat->seat_index) {
            throw new GameActionException('It is not your turn.');
        }
        if (($game->state['turn']['phase'] ?? null) !== 'plot_at_court' || ($game->state['pending'] ?? null) !== null) {
            throw new GameActionException('Pearls can only be donated before your main action.');
        }
        if (in_array(self::TURN_MARKER, $game->state['turn']['activated_this_turn'] ?? [], true)) {
            throw new GameActionException('You have already donated a Pearl this turn.');
        }

        $targetSeat = $input['target_seat'] ?? null;
        if (! is_int($targetSeat) || $targetSeat === $seat->seat_index) {
            throw new GameActionException('Choose another player.');
        }

        $seats = collect($game->state['seats_public'] ?? []);
        if (! $seats->contains('seat_index', $targetSeat)) {
            throw new GameActionException('That player is not in this game.');
        }

        $donor = $seats->firstWhere('seat_index', $seat->seat_index);
        if (($donor['pearls'] ?? 0) < 1) {
            throw new GameActionException('You do not have a Pearl to donate.');
        }
    }

    public function apply(Game $game, GameSeat $seat, array $input): array
    {
        $state = $game->state;
        $targetSeat = $input['target_seat'];

        foreach ($state['seats_public'] as &$seatPublic) {
            if ($seatPublic['seat_index'] === $seat->seat_index) {
                $seatPublic['pearls'] -= 1;
            } elseif ($seatPublic['seat_index'] === $targetSeat) {
                $seatPublic['pearls'] += 1;
            }
        }
        unset($seatPublic);

        $state['turn']['activated_this_turn'] ??= [];
        $state['turn']['activated_this_turn'][] = self::TURN_MARKER;
        $game->state = $state;

        return [
            'type' => 'pearl_donated',
            'payload' => [
                'seat_index' => $seat->seat_index,
                'target_seat' => $targetSeat,
                'amount' => 1,
            ],
        ];
    }
}
