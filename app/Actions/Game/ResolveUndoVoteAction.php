<?php

namespace App\Actions\Game;

use App\Actions\Game\Contracts\GameAction;
use App\Exceptions\GameActionException;
use App\Models\Game;
use App\Models\GameSeat;
use App\Services\Game\UndoHistoryService;

class ResolveUndoVoteAction implements GameAction
{
    public function __construct(private UndoHistoryService $undoHistory) {}

    public function authorize(Game $game, GameSeat $seat, array $input): void
    {
        $req = $game->state['undo_request'] ?? null;
        if ($req === null) {
            throw new GameActionException('No undo vote is in progress.');
        }
        if (! array_key_exists($seat->seat_index, $req['votes'])) {
            throw new GameActionException('Invalid seat.');
        }
        if ($req['votes'][$seat->seat_index] !== null) {
            throw new GameActionException('You have already voted.');
        }
        if (! in_array($input['vote'] ?? null, ['yes', 'no'], true)) {
            throw new GameActionException('Invalid vote.');
        }
    }

    public function apply(Game $game, GameSeat $seat, array $input): array
    {
        $state = $game->state;
        $state['undo_request']['votes'][$seat->seat_index] = $input['vote'];

        if ($input['vote'] === 'no') {
            $state['undo_request'] = null;
            $game->state = $state;

            return ['type' => 'undo_rejected', 'payload' => ['seat_index' => $seat->seat_index]];
        }

        $allYes = collect($state['undo_request']['votes'])->every(fn ($v) => $v === 'yes');

        if (! $allYes) {
            $game->state = $state;

            return ['type' => 'undo_vote_cast', 'payload' => ['seat_index' => $seat->seat_index]];
        }

        // Unanimous — perform the restore.
        $snapshot = $this->undoHistory->pop($game);
        if ($snapshot === null) {
            throw new GameActionException('There is nothing to undo.');
        }
        $restoredState = $snapshot['state'];
        $restoredState['undo_request'] = null;
        $restoredState['undo_steps_available'] = $this->undoHistory->count($game);

        $game->state = $restoredState;
        $game->status = $snapshot['status'];
        $game->event_seq = $snapshot['event_seq'];
        $game->events()->where('seq', '>', $snapshot['event_seq'])->delete();
        foreach ($snapshot['seats'] as $seatIndex => $privateState) {
            $game->seats()->where('seat_index', $seatIndex)->first()?->update(['private_state' => $privateState]);
        }

        return [
            'type' => 'undo_performed',
            'payload' => [
                'seat_index' => $seat->seat_index,
                'steps_remaining' => $restoredState['undo_steps_available'],
            ],
        ];
    }
}
