<?php

namespace Database\Seeders;

use App\Models\Lord;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class LordSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $rows = json_decode(file_get_contents(database_path('seeders/data/lords.json')), true);
        foreach ($rows as $row) {
            Lord::create([
                'slug' => $row['id'],
                'name_fa' => $row['name_fa'],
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
