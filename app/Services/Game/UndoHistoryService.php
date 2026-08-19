<?php

namespace App\Services\Game;

use App\Models\Game;

class UndoHistoryService
{
    public function hasSnapshots(Game $game): bool
    {
        return $game->undo_snapshot !== null || $game->undoSnapshots()->exists();
    }

    public function count(Game $game): int
    {
        return $game->undoSnapshots()->count() + ($game->undo_snapshot !== null ? 1 : 0);
    }

    public function push(Game $game): void
    {
        $this->migrateLegacySnapshot($game);

        $seats = $game->seats()
            ->get(['seat_index', 'private_state'])
            ->mapWithKeys(fn ($seat) => [$seat->seat_index => $seat->private_state])
            ->all();

        $game->undoSnapshots()->create([
            'state' => $game->state,
            'status' => $game->status,
            'event_seq' => $game->event_seq,
            'seats' => $seats,
        ]);
    }

    /**
     * Remove and return the newest snapshot, leaving every older step available.
     *
     * @return array{state: array, status: string, event_seq: int, seats: array}|null
     */
    public function pop(Game $game): ?array
    {
        $snapshot = $game->undoSnapshots()->orderByDesc('id')->first();

        if ($snapshot) {
            $payload = [
                'state' => $snapshot->state,
                'status' => $snapshot->status,
                'event_seq' => $snapshot->event_seq,
                'seats' => $snapshot->seats,
            ];
            $snapshot->delete();

            return $payload;
        }

        if ($game->undo_snapshot === null) {
            return null;
        }

        $payload = $game->undo_snapshot;
        $game->undo_snapshot = null;

        return $payload;
    }

    private function migrateLegacySnapshot(Game $game): void
    {
        if ($game->undo_snapshot === null) {
            return;
        }

        $legacy = $game->undo_snapshot;
        $game->undoSnapshots()->create([
            'state' => $legacy['state'],
            'status' => $legacy['status'],
            'event_seq' => $legacy['event_seq'],
            'seats' => $legacy['seats'],
        ]);
        $game->undo_snapshot = null;
    }
}
