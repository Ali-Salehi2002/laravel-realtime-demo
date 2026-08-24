<?php

namespace App\Http\Controllers;

use App\Actions\Game\ControlLocationAction;
use App\Actions\Game\ControlLocationDrawAction;
use App\Actions\Game\DonatePearlAction;
use App\Actions\Game\ExploreBuyAction;
use App\Actions\Game\ExploreContinueAction;
use App\Actions\Game\ExploreFightMonsterAction;
use App\Actions\Game\ExploreMonsterRewardChoiceAction;
use App\Actions\Game\ExplorePassAction;
use App\Actions\Game\ExploreTakeFreeAction;
use App\Actions\Game\OpportunistRefreshCourtAction;
use App\Actions\Game\OracleDiscardCouncilAction;
use App\Actions\Game\PlotAtCourtAction;
use App\Actions\Game\ProposeUndoAction;
use App\Actions\Game\RecruitLordAction;
use App\Actions\Game\RequestSupportAction;
use App\Actions\Game\ResolveAbilityTargetAction;
use App\Actions\Game\ResolveHandDiscardAction;
use App\Actions\Game\ResolveLocationSwapAction;
use App\Actions\Game\ResolveSeatDiscardAction;
use App\Actions\Game\ResolveUndoVoteAction;
use App\Actions\Game\SlaverDiscardForPearlsAction;
use App\Actions\Game\StartExploreAction;
use App\Events\GameStateUpdated;
use App\Events\SeatHandUpdated;
use App\Exceptions\GameActionException;
use App\Models\Game;
use App\Services\Game\UndoHistoryService;
use App\Support\Game\ExplorationEngine;
use App\Support\Game\PublicGameEventSerializer;
use App\Support\Game\PublicHandState;
use App\Support\Game\PublicStateSerializer;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

class GameActionController extends Controller
{
    public function __construct(private UndoHistoryService $undoHistory) {}

    private array $actions = [
        'plot_at_court' => PlotAtCourtAction::class,
        'donate_pearl' => DonatePearlAction::class,
        'explore' => StartExploreAction::class,
        'explore_buy' => ExploreBuyAction::class,
        'explore_pass' => ExplorePassAction::class,
        'explore_take_free' => ExploreTakeFreeAction::class,
        'explore_continue' => ExploreContinueAction::class,
        'explore_fight' => ExploreFightMonsterAction::class,
        'explore_monster_reward_choice' => ExploreMonsterRewardChoiceAction::class,
        'recruit_lord' => RecruitLordAction::class,
        'control_location' => ControlLocationAction::class,
        'control_location_draw' => ControlLocationDrawAction::class,
        'resolve_ability_target' => ResolveAbilityTargetAction::class,
        'request_support' => RequestSupportAction::class,
        'resolve_location_swap' => ResolveLocationSwapAction::class,
        'resolve_hand_discard' => ResolveHandDiscardAction::class,
        'resolve_seat_discard' => ResolveSeatDiscardAction::class,
        'opportunist_refresh_court' => OpportunistRefreshCourtAction::class,
        'oracle_discard_council' => OracleDiscardCouncilAction::class,
        'slaver_discard_for_pearls' => SlaverDiscardForPearlsAction::class,
        'propose_undo' => ProposeUndoAction::class,
        'resolve_undo_vote' => ResolveUndoVoteAction::class,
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
                    $this->undoHistory->push($game);
                }

                $event = $action->apply($game, $seat, $data['input'] ?? []);

                if (! $isMeta) {
                    $state = $game->state;
                    ExplorationEngine::ensureDeckNotEmpty($state);
                    $state['undo_steps_available'] = $this->undoHistory->count($game);
                    $game->state = $state;
                }

                $game->state = PublicHandState::forGame($game, $game->state);

                $game->event_seq += 1;
                $game->save();

                $game->events()->create([
                    'seq' => $game->event_seq,
                    'type' => $event['type'],
                    'payload' => $event['payload'],
                ]);

                event(new GameStateUpdated($roomCode, $game->state, $game->event_seq, $event, $game->status));

                $currentHand = $seat->fresh()->private_state['hand'] ?? [];

                if ($event['type'] === 'undo_performed') {
                    // We don't know which seat(s) the undone action touched — broadcast every hand to be safe.
                    foreach ($game->seats()->get() as $s) {
                        event(new SeatHandUpdated($roomCode, $s->seat_index, $s->private_state['hand'] ?? []));
                    }
                } else {
                    event(new SeatHandUpdated($roomCode, $seat->seat_index, $currentHand));
                }

                return response()->json([
                    'state' => PublicStateSerializer::forBroadcast($game->state),
                    'event_seq' => $game->event_seq,
                    'last_event' => PublicGameEventSerializer::serialize($event, $game->event_seq),
                    'status' => $game->status,
                    'hand' => $currentHand,
                ]);
            });
        } catch (GameActionException $e) {
            abort(422, $e->getMessage());
        }
    }
}
