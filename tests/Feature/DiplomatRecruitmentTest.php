<?php

namespace Tests\Feature;

use App\Actions\Game\RecruitLordAction;
use App\Exceptions\GameActionException;
use App\Models\Game;
use App\Models\GameSeat;
use App\Models\Lord;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class DiplomatRecruitmentTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function diplomat_waives_the_mandatory_race_when_enough_distinct_other_races_are_paid(): void
    {
        [$game, $seat] = $this->recruitmentContext([
            $this->card('seahorse-card', 'seahorse', 2),
            $this->card('jellyfish-card', 'jellyfish', 3),
            $this->card('octopus-card', 'octopus', 4),
        ]);

        (new RecruitLordAction)->authorize($game, $seat, [
            'lord_slug' => 'crab-lord',
            'ally_card_ids' => ['seahorse-card', 'jellyfish-card', 'octopus-card'],
        ]);

        $this->assertTrue(true);
    }

    #[Test]
    public function diplomat_does_not_count_as_an_extra_distinct_race(): void
    {
        [$game, $seat] = $this->recruitmentContext([
            $this->card('seahorse-low', 'seahorse', 2),
            $this->card('seahorse-high', 'seahorse', 4),
            $this->card('jellyfish-card', 'jellyfish', 3),
        ]);

        $this->expectException(GameActionException::class);
        $this->expectExceptionMessage('Not enough different races represented.');

        (new RecruitLordAction)->authorize($game, $seat, [
            'lord_slug' => 'crab-lord',
            'ally_card_ids' => ['seahorse-low', 'seahorse-high', 'jellyfish-card'],
        ]);
    }

    #[Test]
    public function a_lord_cannot_be_paid_with_more_distinct_races_than_required(): void
    {
        [$game, $seat] = $this->recruitmentContext([
            $this->card('crab-card', 'crab', 2),
            $this->card('seahorse-card', 'seahorse', 2),
            $this->card('jellyfish-card', 'jellyfish', 2),
            $this->card('octopus-card', 'octopus', 2),
        ]);

        $this->expectException(GameActionException::class);
        $this->expectExceptionMessage('Too many different races represented.');

        (new RecruitLordAction)->authorize($game, $seat, [
            'lord_slug' => 'crab-lord',
            'ally_card_ids' => ['crab-card', 'seahorse-card', 'jellyfish-card', 'octopus-card'],
        ]);
    }

    private function recruitmentContext(array $hand): array
    {
        Lord::query()->updateOrCreate(['slug' => 'crab-lord'], [
            'name_fa' => 'لرد خرچنگ',
            'guild' => 'military',
            'race_fa' => 'خرچنگ',
            'required_race_count' => 3,
            'mandatory_race' => 'crab',
            'min_total_value' => 8,
            'influence_points' => 5,
            'key_count' => 0,
            'ability' => [],
        ]);

        $game = new Game([
            'status' => 'active',
            'player_count' => 2,
            'state' => [
                'board' => ['court' => ['crab-lord']],
                'turn' => ['active_seat' => 0, 'phase' => 'plot_at_court'],
                'seats_public' => [[
                    'seat_index' => 0,
                    'pearls' => 0,
                    'recruited_lords' => [[
                        'instance_id' => 'diplomat-instance',
                        'lord_slug' => 'diplomat',
                        'status' => 'free',
                    ]],
                ]],
                'armed_abilities' => [],
            ],
        ]);

        $seat = new GameSeat([
            'seat_index' => 0,
            'private_state' => ['hand' => $hand],
        ]);

        return [$game, $seat];
    }

    private function card(string $id, string $race, int $value): array
    {
        return ['id' => $id, 'type' => 'ally', 'race' => $race, 'value' => $value];
    }
}
