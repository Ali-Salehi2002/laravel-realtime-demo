<?php

namespace Tests\Unit;

use App\Support\Game\Abilities\AssassinDisableResolver;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class AssassinTargetEligibilityTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function assassin_can_only_target_free_lords_that_provide_keys(): void
    {
        $state = [
            'seats_public' => [
                [
                    'seat_index' => 0,
                    'recruited_lords' => [
                        ['instance_id' => 'assassin-source', 'lord_slug' => 'assassin', 'status' => 'free'],
                    ],
                ],
                [
                    'seat_index' => 1,
                    'recruited_lords' => [
                        ['instance_id' => 'free-key', 'lord_slug' => 'guardian', 'status' => 'free'],
                        ['instance_id' => 'free-no-key', 'lord_slug' => 'peddler', 'status' => 'free'],
                        ['instance_id' => 'covered-key', 'lord_slug' => 'oracle', 'status' => 'covered'],
                        ['instance_id' => 'disabled-key', 'lord_slug' => 'commander', 'status' => 'disabled'],
                    ],
                ],
                [
                    'seat_index' => 2,
                    'recruited_lords' => [
                        ['instance_id' => 'another-free-no-key', 'lord_slug' => 'corruptor', 'status' => 'free'],
                    ],
                ],
            ],
        ];

        $pending = (new AssassinDisableResolver)->computePending($state, 'assassin-source', 0, []);

        $this->assertSame([
            [
                'opponent_seat' => 1,
                'eligible_lord_instance_ids' => ['free-key'],
            ],
        ], $pending['needed']);
    }

    #[Test]
    public function assassin_has_no_target_when_opponents_only_have_zero_key_lords(): void
    {
        $state = [
            'seats_public' => [
                [
                    'seat_index' => 0,
                    'recruited_lords' => [
                        ['instance_id' => 'assassin-source', 'lord_slug' => 'assassin', 'status' => 'free'],
                    ],
                ],
                [
                    'seat_index' => 1,
                    'recruited_lords' => [
                        ['instance_id' => 'free-no-key', 'lord_slug' => 'peddler', 'status' => 'free'],
                    ],
                ],
            ],
        ];

        $pending = (new AssassinDisableResolver)->computePending($state, 'assassin-source', 0, []);

        $this->assertNull($pending);
    }
}
