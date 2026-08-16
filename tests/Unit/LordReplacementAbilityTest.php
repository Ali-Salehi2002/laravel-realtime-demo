<?php

namespace Tests\Unit;

use App\Models\Game;
use App\Support\Game\Abilities\SchemerReplaceResolver;
use App\Support\Game\Abilities\TraitorReplaceResolver;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class LordReplacementAbilityTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function schemer_can_replace_a_lord_killed_by_the_assassin_but_not_a_covered_lord(): void
    {
        $state = $this->state();
        $resolver = new SchemerReplaceResolver;

        $pending = $resolver->computePending($state, 'source-lord', 0, []);

        $this->assertSame(['free-lord', 'disabled-lord'], $pending['eligible_lord_instance_ids']);

        $resolver->resolve($state, $pending, ['lord_instance_id' => 'disabled-lord'], new Game);

        $remainingIds = collect($state['seats_public'][0]['recruited_lords'])->pluck('instance_id');
        $this->assertFalse($remainingIds->contains('disabled-lord'));
        $this->assertTrue($remainingIds->contains('covered-lord'));
        $this->assertTrue(collect($state['seats_public'][0]['recruited_lords'])->contains(
            fn (array $lord) => $lord['lord_slug'] === 'deck-replacement' && $lord['status'] === 'free',
        ));
    }

    #[Test]
    public function traitor_can_replace_a_lord_killed_by_the_assassin_but_not_a_covered_lord(): void
    {
        $state = $this->state();
        $resolver = new TraitorReplaceResolver;

        $pending = $resolver->computePending($state, 'source-lord', 0, []);

        $this->assertSame(['free-lord', 'disabled-lord'], $pending['eligible_own_lord_instance_ids']);

        $resolver->resolve($state, $pending, [
            'own_lord_instance_id' => 'disabled-lord',
            'court_lord_slug' => 'court-replacement',
        ], new Game);

        $remainingIds = collect($state['seats_public'][0]['recruited_lords'])->pluck('instance_id');
        $this->assertFalse($remainingIds->contains('disabled-lord'));
        $this->assertTrue($remainingIds->contains('covered-lord'));
        $this->assertTrue(collect($state['seats_public'][0]['recruited_lords'])->contains(
            fn (array $lord) => $lord['lord_slug'] === 'court-replacement' && $lord['status'] === 'free',
        ));
    }

    private function state(): array
    {
        return [
            'board' => [
                'court' => ['court-replacement', 'court-two', 'court-three', 'court-four'],
                'lord_deck' => ['deck-replacement'],
            ],
            'seats_public' => [[
                'seat_index' => 0,
                'recruited_lords' => [
                    ['instance_id' => 'source-lord', 'lord_slug' => 'ability-source', 'status' => 'free'],
                    ['instance_id' => 'free-lord', 'lord_slug' => 'free-target', 'status' => 'free'],
                    ['instance_id' => 'disabled-lord', 'lord_slug' => 'assassin-target', 'status' => 'disabled'],
                    [
                        'instance_id' => 'covered-lord',
                        'lord_slug' => 'location-key',
                        'status' => 'covered',
                        'covered_by_location_slug' => 'controlled-location',
                    ],
                ],
            ]],
            'armed_abilities' => [],
        ];
    }
}
