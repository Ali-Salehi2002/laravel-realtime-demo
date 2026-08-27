<?php

namespace Tests\Feature;

use App\Events\ChatMessageSent;
use App\Events\VoiceSignalSent;
use App\Models\Game;
use App\Models\GameChatMessage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class RoomCommunicationTest extends TestCase
{
    use RefreshDatabase;

    private Game $game;

    private string $aliceToken = 'alice-seat-token';

    private string $bobToken = 'bob-seat-token';

    protected function setUp(): void
    {
        parent::setUp();

        $this->game = Game::query()->create([
            'room_code' => 'CHAT01',
            'status' => 'active',
            'player_count' => 2,
            'event_seq' => 0,
            'state' => [],
        ]);

        $this->game->seats()->create([
            'seat_index' => 0,
            'display_name' => 'Alice',
            'logo' => 'octopus',
            'rejoin_token_hash' => Hash::make($this->aliceToken),
            'connection_status' => 'connected',
            'private_state' => [],
        ]);

        $this->game->seats()->create([
            'seat_index' => 1,
            'display_name' => 'Bob',
            'logo' => 'crab',
            'rejoin_token_hash' => Hash::make($this->bobToken),
            'connection_status' => 'connected',
            'private_state' => [],
        ]);
    }

    public function test_chat_history_returns_the_latest_messages_oldest_first(): void
    {
        $firstTimestamp = Carbon::now()->subMinutes(78);

        foreach (range(1, 78) as $number) {
            $this->persistMessage(
                message: sprintf('message-%02d', $number),
                createdAt: $firstTimestamp->copy()->addMinutes($number),
            );
        }

        $response = $this->getJson(route('rooms.chat.index', [
            'roomCode' => $this->game->room_code,
        ]));

        $response
            ->assertOk()
            ->assertJsonCount(75, 'messages')
            ->assertJsonPath('messages.0.message', 'message-04')
            ->assertJsonPath('messages.74.message', 'message-78');

        $this->assertSame(
            range(4, 78),
            collect($response->json('messages'))
                ->pluck('message')
                ->map(fn (string $message): int => (int) substr($message, -2))
                ->all(),
        );
    }

    public function test_a_valid_seat_can_send_a_chat_message_with_server_derived_identity(): void
    {
        Event::fake([ChatMessageSent::class]);

        $response = $this->postJson(route('rooms.chat.store', [
            'roomCode' => $this->game->room_code,
        ]), [
            'seat_index' => 0,
            'rejoin_token' => $this->aliceToken,
            'message' => 'Ready to explore?',
            'display_name' => 'Spoofed name',
            'logo' => 'jellyfish',
        ]);

        $response
            ->assertCreated()
            ->assertJsonPath('message.seat_index', 0)
            ->assertJsonPath('message.display_name', 'Alice')
            ->assertJsonPath('message.logo', 'octopus')
            ->assertJsonPath('message.message', 'Ready to explore?');

        $this->assertDatabaseHas('game_chat_messages', [
            'game_id' => $this->game->id,
            'seat_index' => 0,
            'display_name' => 'Alice',
            'logo' => 'octopus',
            'message' => 'Ready to explore?',
        ]);

        Event::assertDispatched(ChatMessageSent::class, function (ChatMessageSent $event): bool {
            return $event->roomCode === $this->game->room_code
                && $event->message->game_id === $this->game->id
                && $event->message->seat_index === 0
                && $event->message->display_name === 'Alice'
                && $event->message->message === 'Ready to explore?';
        });
    }

    public function test_chat_rejects_an_invalid_seat_token(): void
    {
        Event::fake([ChatMessageSent::class]);

        $this->postJson(route('rooms.chat.store', [
            'roomCode' => $this->game->room_code,
        ]), [
            'seat_index' => 0,
            'rejoin_token' => 'not-the-token',
            'message' => 'This must not be stored.',
        ])->assertForbidden();

        $this->assertDatabaseCount('game_chat_messages', 0);
        Event::assertNotDispatched(ChatMessageSent::class);
    }

    public function test_chat_rejects_a_blank_message(): void
    {
        Event::fake([ChatMessageSent::class]);

        $this->postJson(route('rooms.chat.store', [
            'roomCode' => $this->game->room_code,
        ]), [
            'seat_index' => 0,
            'rejoin_token' => $this->aliceToken,
            'message' => '   ',
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('message');

        $this->assertDatabaseCount('game_chat_messages', 0);
        Event::assertNotDispatched(ChatMessageSent::class);
    }

    public function test_a_valid_voice_signal_is_dispatched_to_the_requested_seat(): void
    {
        Event::fake([VoiceSignalSent::class]);

        $this->postJson(route('rooms.voice.signal', [
            'roomCode' => $this->game->room_code,
        ]), [
            'seat_index' => 0,
            'rejoin_token' => $this->aliceToken,
            'target_seat_index' => 1,
            'type' => 'offer',
            'payload' => ['sdp' => 'test-session-description'],
        ])->assertStatus(202);

        Event::assertDispatched(VoiceSignalSent::class, function (VoiceSignalSent $event): bool {
            return $event->roomCode === $this->game->room_code
                && $event->targetSeatIndex === 1
                && $event->fromSeatIndex === 0
                && $event->type === 'offer'
                && $event->payload === ['sdp' => 'test-session-description'];
        });
    }

    public function test_five_player_voice_mesh_can_route_every_offer_and_answer(): void
    {
        Event::fake([VoiceSignalSent::class]);
        $tokens = $this->createFivePlayerVoiceRoom();
        $expectedLinks = 0;

        for ($offerer = 0; $offerer < 5; $offerer++) {
            for ($answerer = $offerer + 1; $answerer < 5; $answerer++) {
                $expectedLinks++;

                $this->postJson(route('rooms.voice.signal', [
                    'roomCode' => $this->game->room_code,
                ]), [
                    'seat_index' => $offerer,
                    'rejoin_token' => $tokens[$offerer],
                    'target_seat_index' => $answerer,
                    'type' => 'offer',
                    'payload' => ['sdp' => "offer-{$offerer}-{$answerer}"],
                ])->assertAccepted();

                $this->postJson(route('rooms.voice.signal', [
                    'roomCode' => $this->game->room_code,
                ]), [
                    'seat_index' => $answerer,
                    'rejoin_token' => $tokens[$answerer],
                    'target_seat_index' => $offerer,
                    'type' => 'answer',
                    'payload' => ['sdp' => "answer-{$answerer}-{$offerer}"],
                ])->assertAccepted();

                Event::assertDispatched(VoiceSignalSent::class, function (VoiceSignalSent $event) use ($offerer, $answerer): bool {
                    return $event->fromSeatIndex === $offerer
                        && $event->targetSeatIndex === $answerer
                        && $event->type === 'offer';
                });
                Event::assertDispatched(VoiceSignalSent::class, function (VoiceSignalSent $event) use ($offerer, $answerer): bool {
                    return $event->fromSeatIndex === $answerer
                        && $event->targetSeatIndex === $offerer
                        && $event->type === 'answer';
                });
            }
        }

        $this->assertSame(10, $expectedLinks);
        Event::assertDispatchedTimes(VoiceSignalSent::class, $expectedLinks * 2);
    }

    public function test_all_five_players_receive_distinct_voice_presence_identities(): void
    {
        $tokens = $this->createFivePlayerVoiceRoom();

        foreach ($tokens as $seatIndex => $token) {
            $response = $this->withHeaders([
                'X-Room-Code' => $this->game->room_code,
                'X-Seat-Index' => (string) $seatIndex,
                'X-Rejoin-Token' => $token,
            ])->postJson('/broadcasting/auth', [
                'socket_id' => "1234.{$seatIndex}",
                'channel_name' => 'presence-games.CHAT01.voice',
            ]);

            $response
                ->assertOk()
                ->assertJsonStructure(['auth', 'channel_data']);

            $channelData = json_decode($response->json('channel_data'), true, flags: JSON_THROW_ON_ERROR);
            $this->assertSame($seatIndex, $channelData['user_info']['seat_index']);
            $this->assertSame("Player {$seatIndex}", $channelData['user_info']['display_name']);
        }
    }

    public function test_room_presence_exposes_the_authenticated_seat_identity(): void
    {
        $response = $this->withHeaders([
            'X-Room-Code' => $this->game->room_code,
            'X-Seat-Index' => '0',
            'X-Rejoin-Token' => $this->aliceToken,
        ])->postJson('/broadcasting/auth', [
            'socket_id' => '1234.5678',
            'channel_name' => 'presence-games.CHAT01.presence',
        ]);

        $response
            ->assertOk()
            ->assertJsonStructure(['auth', 'channel_data']);

        $channelData = json_decode($response->json('channel_data'), true, flags: JSON_THROW_ON_ERROR);
        $this->assertSame(0, $channelData['user_info']['seat_index']);
        $this->assertSame('Alice', $channelData['user_info']['display_name']);
        $this->assertSame('octopus', $channelData['user_info']['logo']);
    }

    public function test_room_presence_rejects_a_seat_from_another_room(): void
    {
        $this->withHeaders([
            'X-Room-Code' => $this->game->room_code,
            'X-Seat-Index' => '0',
            'X-Rejoin-Token' => $this->aliceToken,
        ])->postJson('/broadcasting/auth', [
            'socket_id' => '1234.5678',
            'channel_name' => 'presence-games.OTHER01.presence',
        ])->assertForbidden();
    }

    public function test_voice_signaling_rejects_an_invalid_target(): void
    {
        Event::fake([VoiceSignalSent::class]);

        $otherGame = Game::query()->create([
            'room_code' => 'OTHER01',
            'status' => 'active',
            'player_count' => 3,
            'event_seq' => 0,
            'state' => [],
        ]);
        $otherGame->seats()->create([
            'seat_index' => 2,
            'display_name' => 'Carol',
            'logo' => 'seahorse',
            'rejoin_token_hash' => Hash::make('carol-seat-token'),
            'connection_status' => 'connected',
            'private_state' => [],
        ]);

        $this->postJson(route('rooms.voice.signal', [
            'roomCode' => $this->game->room_code,
        ]), [
            'seat_index' => 0,
            'rejoin_token' => $this->aliceToken,
            'target_seat_index' => 2,
            'type' => 'offer',
            'payload' => ['sdp' => 'test-session-description'],
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('target_seat_index');

        Event::assertNotDispatched(VoiceSignalSent::class);
    }

    public function test_voice_signaling_rejects_an_invalid_seat_token(): void
    {
        Event::fake([VoiceSignalSent::class]);

        $this->postJson(route('rooms.voice.signal', [
            'roomCode' => $this->game->room_code,
        ]), [
            'seat_index' => 0,
            'rejoin_token' => 'not-the-token',
            'target_seat_index' => 1,
            'type' => 'ice',
            'payload' => ['candidate' => 'test-candidate'],
        ])->assertForbidden();

        Event::assertNotDispatched(VoiceSignalSent::class);
    }

    public function test_an_authenticated_seat_can_load_runtime_turn_configuration(): void
    {
        config(['services.webrtc.ice_servers' => json_encode([
            ['urls' => 'stun:stun.example.com:3478'],
            [
                'urls' => ['turn:turn.example.com:3478?transport=udp', 'turns:turn.example.com:5349'],
                'username' => 'abyss-player',
                'credential' => 'turn-secret',
            ],
        ])]);

        $this->postJson(route('rooms.voice.config', [
            'roomCode' => $this->game->room_code,
        ]), [
            'seat_index' => 0,
            'rejoin_token' => $this->aliceToken,
        ])
            ->assertOk()
            ->assertHeader('Cache-Control', 'no-store, private')
            ->assertJsonPath('iceServers.0.urls', 'stun:stun.example.com:3478')
            ->assertJsonPath('iceServers.1.username', 'abyss-player')
            ->assertJsonPath('iceServers.1.credential', 'turn-secret')
            ->assertJsonPath('iceServers.1.urls.1', 'turns:turn.example.com:5349');
    }

    public function test_voice_configuration_rejects_an_invalid_seat_token(): void
    {
        $this->postJson(route('rooms.voice.config', [
            'roomCode' => $this->game->room_code,
        ]), [
            'seat_index' => 0,
            'rejoin_token' => 'not-the-token',
        ])->assertForbidden();
    }

    public function test_private_seat_channel_accepts_its_valid_seat_headers(): void
    {
        $this->withHeaders([
            'X-Room-Code' => $this->game->room_code,
            'X-Seat-Index' => '0',
            'X-Rejoin-Token' => $this->aliceToken,
        ])->postJson('/broadcasting/auth', [
            'socket_id' => '1234.5678',
            'channel_name' => 'private-games.CHAT01.seat.0',
        ])
            ->assertOk()
            ->assertJsonStructure(['auth']);
    }

    public function test_private_seat_channel_rejects_an_invalid_seat_token(): void
    {
        $this->withHeaders([
            'X-Room-Code' => $this->game->room_code,
            'X-Seat-Index' => '0',
            'X-Rejoin-Token' => 'not-the-token',
        ])->postJson('/broadcasting/auth', [
            'socket_id' => '1234.5678',
            'channel_name' => 'private-games.CHAT01.seat.0',
        ])->assertForbidden();
    }

    private function persistMessage(string $message, Carbon $createdAt): GameChatMessage
    {
        $chatMessage = new GameChatMessage;
        $chatMessage->game_id = $this->game->id;
        $chatMessage->seat_index = 0;
        $chatMessage->display_name = 'Alice';
        $chatMessage->logo = 'octopus';
        $chatMessage->message = $message;
        $chatMessage->created_at = $createdAt;
        $chatMessage->updated_at = $createdAt;
        $chatMessage->save();

        return $chatMessage;
    }

    /** @return array<int, string> */
    private function createFivePlayerVoiceRoom(): array
    {
        $tokens = [
            0 => $this->aliceToken,
            1 => $this->bobToken,
        ];

        $this->game->seats()->where('seat_index', 0)->update(['display_name' => 'Player 0']);
        $this->game->seats()->where('seat_index', 1)->update(['display_name' => 'Player 1']);

        foreach (range(2, 4) as $seatIndex) {
            $token = "player-{$seatIndex}-seat-token";
            $tokens[$seatIndex] = $token;
            $this->game->seats()->create([
                'seat_index' => $seatIndex,
                'display_name' => "Player {$seatIndex}",
                'logo' => 'seahorse',
                'rejoin_token_hash' => Hash::make($token),
                'connection_status' => 'connected',
                'private_state' => [],
            ]);
        }

        $this->game->update(['player_count' => 5]);

        return $tokens;
    }
}
