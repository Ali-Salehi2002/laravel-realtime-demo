<?php

namespace Database\Seeders;

use App\Models\Lord;
use Illuminate\Database\Seeder;

class LordSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $rows = json_decode(
            file_get_contents(database_path('seeders/data/lords.json')),
            true,
            flags: JSON_THROW_ON_ERROR,
        );

        foreach ($rows as $row) {
            Lord::updateOrCreate(['slug' => $row['id']], [
                'name_fa' => $row['name_fa'],
                'image_path' => $row['image_path'],
                'guild' => $row['guild'],
                'race_fa' => $row['race_fa'],
                'required_race_count' => $row['cost']['required_race_count'],
                'mandatory_race' => $row['cost']['mandatory_race'],
                'min_total_value' => $row['cost']['min_total_value'],
                'influence_points' => $row['influence_points'],
                'key_count' => $row['key_count'],
                'ability' => $row['ability'],
            ]);
        }
    }
}
