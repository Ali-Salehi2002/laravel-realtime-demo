<?php

namespace App\Http\Controllers;

use App\Exceptions\GameActionException;
use App\Models\Game;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

class GameActionController extends Controller
{
    private array $actions = [
        'plot_at_court' => \App\Actions\Game\PlotAtCourtAction::class,
        'explore' => \App\Actions\Game\StartExploreAction::class,
        'explore_buy' => \App\Actions\Game\ExploreBuyAction::class,
        'explore_pass' => \App\Actions\Game\ExplorePassAction::class,
        'explore_take_free' => \App\Actions\Game\ExploreTakeFreeAction::class,
        'explore_continue' => \App\Actions\Game\ExploreContinueAction::class,
        'explore_fight' => \App\Actions\Game\ExploreFightMonsterAction::class,
        'explore_monster_reward_choice' => \App\Actions\Game\ExploreMonsterRewardChoiceAction::class,
        'recruit_lord' => \App\Actions\Game\RecruitLordAction::class,
        'control_location' => \App\Actions\Game\ControlLocationAction::class,
        'control_location_draw' => \App\Actions\Game\ControlLocationDrawAction::class,
        'resolve_ability_target' => \App\Actions\Game\ResolveAbilityTargetAction::class,
        'request_support' => \App\Actions\Game\RequestSupportAction::class,
        'resolve_location_swap' => \App\Actions\Game\ResolveLocationSwapAction::class,
        'resolve_hand_discard' => \App\Actions\Game\ResolveHandDiscardAction::class,
        'resolve_seat_discard' => \App\Actions\Game\ResolveSeatDiscardAction::class,
        'opportunist_refresh_court' => \App\Actions\Game\OpportunistRefreshCourtAction::class,
        'oracle_discard_council' => \App\Actions\Game\OracleDiscardCouncilAction::class,
        'slaver_discard_for_pearls' => \App\Actions\Game\SlaverDiscardForPearlsAction::class,
        'propose_undo' => \App\Actions\Game\ProposeUndoAction::class,
        'resolve_undo_vote' => \App\Actions\Game\ResolveUndoVoteAction::class,
    ];

    private const META_ACTIONS = ['propose_undo', 'resolve_undo_vote'];

    public function handle(Request $request, string $roomCode)
    {
        $data = $request->validate([
            'seat_index' => ['required', 'integer'],
            'rejoin_token' => ['required', 'string'],
            'action' => ['required', 'string'],
            'input' => ['array'],
        ]);

        if (! isset($this->actions[$data['action']])) {
            abort(422, 'Unknown action.');
        }

        try {
            return DB::transaction(function () use ($data, $roomCode) {
                $game = Game::where('room_code', $roomCode)->lockForUpdate()->firstOrFail();

                $seat = $game->seats()->where('seat_index', $data['seat_index'])->firstOrFail();
                if (! $seat->rejoin_token_hash || ! Hash::check($data['rejoin_token'], $seat->rejoin_token_hash)) {
                    abort(403, 'Invalid seat token.');
                }

                $isMeta = in_array($data['action'], self::META_ACTIONS, true);
                if (! $isMeta && ($game->state['undo_request'] ?? null) !== null) {
                    abort(422, 'یک درخواست بازگشت در حال رأی‌گیری است — منتظر بمانید.');
                }

                $action = app($this->actions[$data['action']]);
                $action->authorize($game, $seat, $data['input'] ?? []);

                if (! $isMeta) {
                    $seatsSnapshot = [];
                    foreach ($game->seats()->get() as $s) {
                        $seatsSnapshot[$s->seat_index] = $s->private_state;
                    }
                    $game->undo_snapshot = [
                        'state' => $game->state,
                        'status' => $game->status,
                        'event_seq' => $game->event_seq,
                        'seats' => $seatsSnapshot,
                    ];
                }

                $event = $action->apply($game, $seat, $data['input'] ?? []);

                $game->event_seq += 1;
                $game->save();

                $game->events()->create([
                    'seq' => $game->event_seq,
                    'type' => $event['type'],
                    'payload' => $event['payload'],
                ]);

                event(new \App\Events\GameStateUpdated($roomCode, $game->state, $game->event_seq, $event, $game->status));

                if ($event['type'] === 'undo_performed') {
                    // We don't know which seat(s) the undone action touched — broadcast every hand to be safe.
                    foreach ($game->seats()->get() as $s) {
                        event(new \App\Events\SeatHandUpdated($roomCode, $s->seat_index, $s->private_state['hand'] ?? []));
                    }
                } else {
                    event(new \App\Events\SeatHandUpdated($roomCode, $seat->seat_index, $seat->fresh()->private_state['hand'] ?? []));
                }

                return response()->json(['state' => $game->state, 'event_seq' => $game->event_seq]);
            });
        } catch (GameActionException $e) {
            abort(422, $e->getMessage());
        }
    }
}