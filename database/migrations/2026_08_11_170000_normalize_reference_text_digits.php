<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const LATIN_DIGITS = [
        '۰' => '0', '۱' => '1', '۲' => '2', '۳' => '3', '۴' => '4',
        '۵' => '5', '۶' => '6', '۷' => '7', '۸' => '8', '۹' => '9',
    ];

    public function up(): void
    {
        if (Schema::hasTable('locations')) {
            DB::table('locations')
                ->select(['id', 'description_fa'])
                ->orderBy('id')
                ->chunkById(100, function ($locations): void {
                    foreach ($locations as $location) {
                        DB::table('locations')
                            ->where('id', $location->id)
                            ->update([
                                'description_fa' => $this->normalize($location->description_fa),
                            ]);
                    }
                });
        }

        if (Schema::hasTable('lords')) {
            DB::table('lords')
                ->select(['id', 'ability'])
                ->orderBy('id')
                ->chunkById(100, function ($lords): void {
                    foreach ($lords as $lord) {
                        $ability = is_string($lord->ability)
                            ? json_decode($lord->ability, true)
                            : $lord->ability;

                        if (! is_array($ability)) {
                            continue;
                        }

                        DB::table('lords')
                            ->where('id', $lord->id)
                            ->update([
                                'ability' => json_encode(
                                    $this->normalize($ability),
                                    JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES,
                                ),
                            ]);
                    }
                });
        }
    }

    public function down(): void
    {
        // Digit normalization is a presentation-only data cleanup and is not reversed.
    }

    private function normalize(mixed $value): mixed
    {
        if (is_string($value)) {
            return strtr($value, self::LATIN_DIGITS);
        }

        if (is_array($value)) {
            return array_map(fn (mixed $item): mixed => $this->normalize($item), $value);
        }

        return $value;
    }
};
