<?php

namespace Tests\Feature;

use App\Actions\Game\DonatePearlAction;
use App\Exceptions\GameActionException;
use App\Models\Game;
use App\Models\GameSeat;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class PearlDonationTest extends TestCase
{
    use RefreshDatabase;

    public function test_enabled_donation_transfers_exactly_one_pearl_and_is_limited_to_once_per_turn(): void
    {
        [$game, $donor] = $this->game(enableDonations: true, donorPearls: 2, recipientPearls: 1);

        $response = $this->postJson(route('rooms.actions', ['roomCode' => $game->room_code]), [
            'seat_index' => $donor->seat_index,
            'rejoin_token' => 'donor-token',
            'action' => 'donate_pearl',
            'input' => ['target_seat' => 1],
        ]);

        $response
            ->assertOk()
            ->assertJsonPath('state.seats_public.0.pearls', 1)
            ->assertJsonPath('state.seats_public.1.pearls', 2)
            ->assertJsonPath('last_event.type', 'pearl_donated')
            ->assertJsonPath('last_event.actor_seat', 0)
            ->assertJsonPath('last_event.details.target_seat', 1)
            ->assertJsonPath('last_event.details.amount', 1)
            ->assertJsonPath('state.turn.activated_this_turn.0', 'pearl_donation');

        $this->assertDatabaseHas('game_events', [
            'game_id' => $game->id,
            'type' => 'pearl_donated',
        ]);

        $this->postJson(route('rooms.actions', ['roomCode' => $game->room_code]), [
            'seat_index' => $donor->seat_index,
            'rejoin_token' => 'donor-token',
            'action' => 'donate_pearl',
            'input' => ['target_seat' => 1],
        ])
            ->assertStatus(422)
            ->assertJsonPath('message', 'You have already donated a Pearl this turn.');

        $game->refresh();
        $this->assertSame(1, $game->state['seats_public'][0]['pearls']);
        $this->assertSame(2, $game->state['seats_public'][1]['pearls']);
        $this->assertSame(1, $game->events()->where('type', 'pearl_donated')->count());
    }

    public function test_donation_is_rejected_when_the_room_option_is_disabled(): void
    {
        [$game, $donor] = $this->game(enableDonations: false);

        $this->assertDonationFails(
            $game,
            $donor,
            ['target_seat' => 1],
            'Pearl donations are disabled for this game.',
        );
    }

    public function test_donor_must_choose_another_player_in_the_game(): void
    {
        [$game, $donor] = $this->game(enableDonations: true);

        $this->assertDonationFails($game, $donor, ['target_seat' => 0], 'Choose another player.');
        $this->assertDonationFails($game, $donor, ['target_seat' => 99], 'That player is not in this game.');
    }

    public function test_player_without_a_pearl_cannot_donate(): void
    {
        [$game, $donor] = $this->game(enableDonations: true, donorPearls: 0);

        $this->assertDonationFails(
            $game,
            $donor,
            ['target_seat' => 1],
            'You do not have a Pearl to donate.',
        );
    }

    private function assertDonationFails(Game $game, GameSeat $donor, array $input, string $message): void
    {
        try {
            (new DonatePearlAction)->authorize($game, $donor, $input);
            $this->fail('The invalid donation was authorized.');
        } catch (GameActionException $exception) {
            $this->assertSame($message, $exception->getMessage());
        }
    }

    private function game(
        bool $enableDonations,
        int $donorPearls = 2,
        int $recipientPearls = 1,
    ): array {
        $game = Game::query()->create([
            'room_code' => 'GIFT01',
            'status' => 'active',
            'player_count' => 2,
            'event_seq' => 0,
            'state' => [
                'settings' => ['enable_pearl_donations' => $enableDonations],
                'board' => [
                    'exploration_deck' => [],
                    'exploration_discard' => [],
                ],
                'turn' => [
                    'active_seat' => 0,
                    'phase' => 'plot_at_court',
                    'activated_this_turn' => [],
                ],
                'armed_abilities' => [],
                'pending' => null,
                'seats_public' => [
                    $this->publicSeat(0, $donorPearls),
                    $this->publicSeat(1, $recipientPearls),
                ],
            ],
        ]);

        $donor = $game->seats()->create([
            'seat_index' => 0,
            'display_name' => 'Donor',
            'rejoin_token_hash' => Hash::make('donor-token'),
            'private_state' => ['hand' => []],
        ]);
        $game->seats()->create([
            'seat_index' => 1,
            'display_name' => 'Recipient',
            'private_state' => ['hand' => []],
        ]);

        return [$game, $donor];
    }

    private function publicSeat(int $seatIndex, int $pearls): array
    {
        return [
            'seat_index' => $seatIndex,
            'pearls' => $pearls,
            'free_keys' => 0,
            'hand' => [],
            'affiliated_allies' => [],
            'recruited_lords' => [],
            'controlled_locations' => [],
            'monster_tokens_held' => 0,
        ];
    }
}
