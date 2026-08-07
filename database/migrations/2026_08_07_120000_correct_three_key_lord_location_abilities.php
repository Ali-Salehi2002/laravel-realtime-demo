<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $this->updateAbility(
            'ascetic',
            'یک منطقه را از دستهٔ مناطق بردارید و رو کنید. سپس با استفاده از همین کارت، کنترل آن را به دست بگیرید.',
            'draw_and_take_location',
            'location_draw_choice',
            ['draw_count' => 1],
        );
        $this->updateAbility(
            'sage',
            'دو منطقه را از دستهٔ مناطق بردارید و رو کنید. سپس یکی از آن‌ها را انتخاب کرده و با استفاده از همین کارت، کنترل آن را به دست بگیرید.',
            'draw_and_take_location',
            'location_draw_choice',
            ['draw_count' => 2],
        );
        $this->updateAbility(
            'elder',
            'سه منطقه را از دستهٔ مناطق بردارید و رو کنید. سپس یکی از آن‌ها را انتخاب کرده و با استفاده از همین کارت، کنترل آن را به دست بگیرید.',
            'draw_and_take_location',
            'location_draw_choice',
            ['draw_count' => 3],
        );
    }

    public function down(): void
    {
        $this->updateAbility(
            'ascetic',
            'یکی از تایل‌های مناطق را بردارید و با استفاده از همین کارت، کنترل آن را به دست بگیرید.',
            'take_location_free',
            'none',
            [],
        );
        $this->updateAbility(
            'sage',
            'دو تایل از مناطق را بردارید و رو کنید. سپس یکی از آن‌ها را انتخاب کرده و با استفاده از همین کارت، کنترل آن را به دست بگیرید.',
            'draw_and_take_location',
            'location_draw_choice',
            ['draw_count' => 2],
        );
        $this->updateAbility(
            'elder',
            'سه تایل از مناطق را بردارید و رو کنید. سپس یکی از آن‌ها را انتخاب کرده و با استفاده از همین کارت، کنترل آن را به دست بگیرید.',
            'draw_and_take_location',
            'location_draw_choice',
            ['draw_count' => 3],
        );
    }

    private function updateAbility(
        string $slug,
        string $text,
        string $abilityCode,
        string $target,
        array $params,
    ): void {
        DB::table('lords')->where('slug', $slug)->update([
            'ability' => json_encode([
                'one_time_use' => true,
                'text_fa' => $text,
                'ability_code' => $abilityCode,
                'trigger' => 'on_recruit',
                'target' => $target,
                'params' => $params,
                'flag_review' => false,
                'resolution' => 'immediate',
                'fires_on' => null,
            ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
        ]);
    }
};
